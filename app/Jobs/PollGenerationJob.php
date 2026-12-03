<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\Generations\MarkGenerationFailed;
use App\Actions\Generations\PollGeneration;
use App\Models\Generation;
use App\Services\Pixelforge\Exceptions\PixelforgeException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * A page-load refresh. Failures are logged and ignored: the poller will try
 * again, and the page should never break because the provider is slow.
 */
#[Tries(1)]
final class PollGenerationJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $generationId)
    {
        //
    }

    public function handle(PollGeneration $poll): void
    {
        $generation = Generation::query()->find($this->generationId);

        if ($generation === null) {
            return;
        }

        try {
            $poll->handle($generation);
        } catch (PixelforgeException $exception) {
            if ($exception->isCode('not_found')) {
                app(MarkGenerationFailed::class)->handle(
                    $generation,
                    'not_found',
                    'Pixelforge no longer knows this generation. Nothing was charged.',
                );

                return;
            }

            Log::warning('Page-load poll failed', [
                'generation_id' => $generation->id,
                'provider_code' => $exception->providerCode,
            ]);
        } catch (Throwable $exception) {
            Log::warning('Page-load poll failed', [
                'generation_id' => $generation->id,
                'message' => $exception->getMessage(),
            ]);
        }
    }
}
