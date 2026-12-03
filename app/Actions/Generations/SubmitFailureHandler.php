<?php

declare(strict_types=1);

namespace App\Actions\Generations;

use App\Models\Generation;
use App\Models\User;
use App\Services\Pixelforge\Exceptions\PixelforgeException;
use Illuminate\Support\Facades\Log;

/**
 * Decides whether a provider failure is worth retrying and, when it is not,
 * records the terminal failure and the user-facing reason.
 */
final readonly class SubmitFailureHandler
{
    private const int MAX_TRANSIENT_ATTEMPTS = 3;

    public function __construct(private MarkGenerationFailed $fail)
    {
        //
    }

    /**
     * @return int|null Seconds to wait before retrying, or null when the
     *                  generation was failed terminally.
     */
    public function handle(Generation $generation, PixelforgeException $exception, int $attempt): ?int
    {
        if ($exception->isCode('concurrency_limit_exceeded', 'rate_limit_exceeded')) {
            return $exception->retryAfterSeconds(15);
        }

        if ($exception->isTransient() && $attempt < self::MAX_TRANSIENT_ATTEMPTS) {
            return $exception->retryAfterSeconds(5);
        }

        $code = $exception->providerCode
            ?? ($exception->httpStatus !== null ? 'http_'.$exception->httpStatus : 'transport_error');

        if ($exception->isCode('idempotency_key_reused')) {
            Log::critical('Pixelforge idempotency key reused', [
                'generation_id' => $generation->id,
                'provider_message' => $exception->getMessage(),
            ]);
        }

        $this->fail->handle($generation, $code, self::messageFor($exception));

        return null;
    }

    public static function messageFor(PixelforgeException $exception): string
    {
        return match ($exception->providerCode) {
            'content_policy_violation' => 'Pixelforge rejected this prompt. Nothing was charged.',
            'daily_limit_exceeded' => 'The daily generation limit has been reached. Try again after 00:00 UTC. Nothing was charged.',
            'validation_failed' => $exception->getMessage(),
            'idempotency_key_reused' => 'This generation could not be created safely. Nothing was charged.',
            'invalid_api_key' => 'Pixelforge rejected the API key. Check PIXELFORGE_API_KEY. Nothing was charged.',
            default => $exception->getMessage(),
        };
    }
}
