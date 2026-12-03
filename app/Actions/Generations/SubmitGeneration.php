<?php

declare(strict_types=1);

namespace App\Actions\Generations;

use App\Enums\GenerationStatus;
use App\Models\Generation;
use App\Services\Generations\SlotReservation;
use App\Services\Pixelforge\Data\GenerationData;
use App\Services\Pixelforge\Exceptions\PixelforgeException;
use App\Services\Pixelforge\PixelforgeConnector;
use App\Services\Pixelforge\Requests\CreateGenerationRequest;
use Illuminate\Support\Facades\DB;
use Saloon\Exceptions\Request\FatalRequestException;

/**
 * Submits a generation to Pixelforge. The same body serves the inline attempt
 * in the request and the queued retry, and it is idempotent because the
 * generation's UUID is the provider idempotency key.
 */
final readonly class SubmitGeneration
{
    public function __construct(
        private PixelforgeConnector $connector,
        private SlotReservation $slots,
    ) {
        //
    }

    /**
     * @return bool True when the provider accepted the generation; false when
     *              no slot was free and the caller should retry later.
     *
     * @throws PixelforgeException
     */
    public function handle(Generation $generation): bool
    {
        if ($generation->isTerminal() || $generation->provider_id !== null) {
            return true;
        }

        if (! $this->slots->reserve($generation)) {
            return false;
        }

        $generation->forceFill([
            'submit_attempts' => $generation->submit_attempts + 1,
        ])->save();

        try {
            $response = $this->connector->send(new CreateGenerationRequest(
                idempotencyKey: $generation->id,
                prompt: $generation->prompt,
                size: $generation->size,
                quality: $generation->quality,
                referenceImages: $generation->reference_images,
                metadata: [
                    'app_generation_id' => $generation->id,
                    'user_id' => (string) $generation->user_id,
                ],
            ));

            /** @var GenerationData $dto */
            $dto = $response->dto();
        } catch (FatalRequestException $exception) {
            throw PixelforgeException::transport($exception);
        } finally {
            $this->slots->release($generation);
        }

        $this->recordAccepted($generation, $dto);

        return true;
    }

    private function recordAccepted(Generation $generation, GenerationData $dto): void
    {
        DB::transaction(function () use ($generation, $dto): void {
            $locked = Generation::query()->whereKey($generation->getKey())->lockForUpdate()->firstOrFail();

            $incoming = $dto->status === 'processing'
                ? GenerationStatus::Processing
                : GenerationStatus::Queued;

            $values = [
                'provider_id' => $dto->id,
                'rates' => $dto->rates?->toProviderArray(),
                'submitted_at' => $locked->submitted_at ?? now(),
            ];

            // A webhook may have arrived before this response and already
            // advanced the row; never move it backwards.
            if (! $locked->isTerminal() && $locked->status->rank() < $incoming->rank()) {
                $values['status'] = $incoming;
            }

            $locked->forceFill($values)->save();
        });
    }
}
