<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\Generations\MarkGenerationFailed;
use App\Actions\Generations\SubmitFailureHandler;
use App\Actions\Generations\SubmitGeneration;
use App\Models\Generation;
use App\Services\Pixelforge\Exceptions\PixelforgeException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Tries;
use Saloon\RateLimitPlugin\Helpers\ApiRateLimited;
use Throwable;

#[Tries(12)]
final class SubmitGenerationJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $generationId)
    {
        //
    }

    /**
     * @return array<int, object>
     */
    public function middleware(): array
    {
        // Releases the job when the 60/minute budget is exhausted instead of
        // sleeping a worker.
        return [new ApiRateLimited];
    }

    public function handle(SubmitGeneration $submit, SubmitFailureHandler $failures): void
    {
        $generation = Generation::query()->find($this->generationId);

        if ($generation === null || $generation->isTerminal() || $generation->provider_id !== null) {
            return;
        }

        try {
            if (! $submit->handle($generation)) {
                $this->release(15);
            }
        } catch (PixelforgeException $exception) {
            $delay = $failures->handle($generation, $exception, $this->attempts());

            if ($delay !== null) {
                $this->release($delay);
            }
        }
    }

    public function failed(?Throwable $exception): void
    {
        $generation = Generation::query()->find($this->generationId);

        if ($generation === null || $generation->isTerminal()) {
            return;
        }

        app(MarkGenerationFailed::class)->handle(
            $generation,
            'submit_exhausted',
            'The generation could not be submitted. Nothing was charged.',
        );
    }
}
