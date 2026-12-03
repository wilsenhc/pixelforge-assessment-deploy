<?php

declare(strict_types=1);

namespace App\Services\Pixelforge\Exceptions;

use Exception;
use Saloon\Http\Response;
use Throwable;

/**
 * Every non-2xx Pixelforge response, and every transport failure, becomes this
 * exception. Callers switch on the provider code instead of inspecting HTTP
 * status codes in each action.
 */
final class PixelforgeException extends Exception
{
    /**
     * @param  array<string, array<int, string>>  $errors
     */
    public function __construct(
        string $message,
        public readonly ?string $providerCode = null,
        public readonly ?string $providerType = null,
        public readonly ?string $param = null,
        public readonly array $errors = [],
        public readonly ?int $retryAfterSeconds = null,
        public readonly ?int $httpStatus = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    public static function fromResponse(Response $response, ?Throwable $previous = null): self
    {
        /** @var array<string, mixed> $error */
        $error = (array) ($response->json('error') ?? []);

        $retryAfter = $response->header('Retry-After');
        $retryAfterSeconds = is_numeric($retryAfter) ? (int) $retryAfter : null;

        /** @var array<string, array<int, string>> $errors */
        $errors = is_array($error['errors'] ?? null) ? $error['errors'] : [];

        return new self(
            message: (string) ($error['message'] ?? "Pixelforge responded with HTTP {$response->status()}."),
            providerCode: isset($error['code']) ? (string) $error['code'] : null,
            providerType: isset($error['type']) ? (string) $error['type'] : null,
            param: isset($error['param']) ? (string) $error['param'] : null,
            errors: $errors,
            retryAfterSeconds: $retryAfterSeconds,
            httpStatus: $response->status(),
            previous: $previous,
        );
    }

    public static function transport(Throwable $previous): self
    {
        return new self(
            message: 'Could not reach Pixelforge: '.$previous->getMessage(),
            previous: $previous,
        );
    }

    public function isCode(string ...$codes): bool
    {
        return $this->providerCode !== null && in_array($this->providerCode, $codes, true);
    }

    /**
     * Transient failures are worth retrying later; the rest are terminal for
     * this generation.
     */
    public function isTransient(): bool
    {
        if ($this->providerCode === null && $this->httpStatus === null) {
            return true; // transport failure
        }

        return match ($this->providerCode) {
            'concurrency_limit_exceeded', 'rate_limit_exceeded', 'overloaded' => true,
            'daily_limit_exceeded', 'content_policy_violation', 'validation_failed',
            'invalid_api_key', 'idempotency_key_reused', 'not_found' => false,
            default => $this->httpStatus !== null
                && ($this->httpStatus === 429 || $this->httpStatus >= 500),
        };
    }

    public function retryAfterSeconds(int $default): int
    {
        return $this->retryAfterSeconds ?? $default;
    }
}
