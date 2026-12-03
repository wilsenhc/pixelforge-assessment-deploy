<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Generations\ApplyGenerationEvent;
use App\Models\Generation;
use App\Models\WebhookEvent;
use App\Services\Generations\GenerationLocator;
use App\Services\Pixelforge\Data\GenerationData;
use App\Services\Pixelforge\WebhookSignature;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

class PixelforgeWebhookController extends Controller
{
    public function __invoke(
        Request $request,
        WebhookSignature $signature,
        ApplyGenerationEvent $apply,
        GenerationLocator $locator,
    ): JsonResponse {
        $rawBody = $request->getContent();

        if (! $signature->verify($rawBody, $request->header('Pixelforge-Signature'))) {
            return response()->json(['error' => 'invalid_signature'], 401);
        }

        $payload = json_decode($rawBody, true);

        if (! is_array($payload) || ! isset($payload['id'], $payload['type'])) {
            return response()->json(['error' => 'invalid_payload'], 400);
        }

        $eventId = (string) $payload['id'];
        $type = (string) $payload['type'];
        $object = $payload['data']['object'] ?? null;
        $providerGenerationId = is_array($object) && isset($object['id']) ? (string) $object['id'] : null;
        $deliveryAttempt = $request->header('Pixelforge-Delivery-Attempt');

        try {
            $result = DB::transaction(function () use ($eventId, $type, $object, $providerGenerationId, $deliveryAttempt, $payload, $apply, $locator): string {
                $event = WebhookEvent::create([
                    'provider_event_id' => $eventId,
                    'type' => $type,
                    'provider_generation_id' => $providerGenerationId,
                    'payload' => $payload,
                    'delivery_attempt' => is_numeric($deliveryAttempt) ? (int) $deliveryAttempt : null,
                    'received_at' => now(),
                ]);

                if ($type === 'ping') {
                    $event->forceFill(['apply_result' => 'ping', 'applied_at' => now()])->save();

                    return 'ping';
                }

                if (! is_array($object)) {
                    $event->forceFill(['apply_result' => 'ignored'])->save();

                    return 'ignored';
                }

                $generation = $locator->find($object);

                if (! $generation instanceof Generation) {
                    $event->forceFill(['apply_result' => 'unlinked'])->save();

                    return 'unlinked';
                }

                /** @var array<string, mixed> $object */
                $dto = GenerationData::from($object);
                $event->forceFill(['generation_id' => $generation->id])->save();

                $result = $apply->handle($generation, $dto);
                $event->forceFill(['apply_result' => $result, 'applied_at' => now()])->save();

                return $result;
            });
        } catch (UniqueConstraintViolationException) {
            // At-least-once delivery: the event id is the dedupe key.
            return response()->json(['received' => true, 'duplicate' => true]);
        } catch (Throwable $exception) {
            // Roll the event row back with the state change so the provider's
            // retry can apply it later.
            report($exception);

            return response()->json(['error' => 'processing_failed'], 500);
        }

        return response()->json(['received' => true, 'result' => $result]);
    }
}
