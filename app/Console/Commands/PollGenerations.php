<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Generations\ApplyGenerationEvent;
use App\Actions\Generations\MarkGenerationFailed;
use App\Actions\Generations\PollGeneration;
use App\Models\Generation;
use App\Models\WebhookEvent;
use App\Services\Generations\GenerationLocator;
use App\Services\Pixelforge\Data\GenerationData;
use App\Services\Pixelforge\Exceptions\PixelforgeException;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

#[Description('Poll Pixelforge for generations that have not reached a terminal state.')]
#[Signature('pixelforge:poll')]
class PollGenerations extends Command
{
    public function handle(
        PollGeneration $poll,
        GenerationLocator $locator,
        ApplyGenerationEvent $apply,
    ): int {
        $generations = Generation::query()
            ->whereNotNull('provider_id')
            ->nonTerminal()
            ->where('submitted_at', '<=', now()->subSeconds(30))
            ->orderBy('submitted_at')
            ->limit(25)
            ->get();

        foreach ($generations as $generation) {
            try {
                $poll->handle($generation);
            } catch (PixelforgeException $exception) {
                if ($exception->isCode('not_found')) {
                    app(MarkGenerationFailed::class)->handle(
                        $generation,
                        'not_found',
                        'Pixelforge no longer knows this generation. Nothing was charged.',
                    );

                    continue;
                }

                Log::warning('Scheduled poll failed', [
                    'generation_id' => $generation->id,
                    'provider_code' => $exception->providerCode,
                ]);
            }
        }

        $this->replayUnlinked($locator, $apply);

        return self::SUCCESS;
    }

    private function replayUnlinked(GenerationLocator $locator, ApplyGenerationEvent $apply): void
    {
        WebhookEvent::query()
            ->where('apply_result', 'unlinked')
            ->where('received_at', '>=', now()->subDay())
            ->orderBy('id')
            ->limit(25)
            ->get()
            ->each(function (WebhookEvent $event) use ($locator, $apply): void {
                $object = $event->payload['data']['object'] ?? null;

                if (! is_array($object)) {
                    return;
                }

                $generation = $locator->find($object);

                if (! $generation instanceof Generation) {
                    return;
                }

                $dto = GenerationData::from($object);
                $result = $apply->handle($generation, $dto);

                $event->forceFill([
                    'generation_id' => $generation->id,
                    'apply_result' => $result,
                    'applied_at' => now(),
                ])->save();
            });
    }
}
