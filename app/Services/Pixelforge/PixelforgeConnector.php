<?php

declare(strict_types=1);

namespace App\Services\Pixelforge;

use App\Services\Pixelforge\Exceptions\PixelforgeException;
use Illuminate\Support\Facades\Cache;
use Saloon\Http\Connector;
use Saloon\Http\Response;
use Saloon\RateLimitPlugin\Contracts\RateLimitStore;
use Saloon\RateLimitPlugin\Limit;
use Saloon\RateLimitPlugin\Stores\LaravelCacheStore;
use Saloon\RateLimitPlugin\Traits\HasRateLimits;
use Saloon\Traits\Plugins\AcceptsJson;
use Saloon\Traits\Plugins\AlwaysThrowOnErrors;
use Throwable;

class PixelforgeConnector extends Connector
{
    use AcceptsJson;
    use AlwaysThrowOnErrors;
    use HasRateLimits;

    public function __construct(private readonly ?string $apiKey = null)
    {
        // We map 429s ourselves: a concurrency 429 must not poison the
        // request budget, and a daily-limit 429 is terminal, not retryable.
        $this->detectTooManyAttempts = false;
    }

    #[\Override]
    public function resolveBaseUrl(): string
    {
        return rtrim((string) config('pixelforge.base_url'), '/');
    }

    /**
     * @return array<string, string>
     */
    #[\Override]
    protected function defaultHeaders(): array
    {
        $key = $this->apiKey ?? (string) config('pixelforge.api_key');

        return [
            'Authorization' => 'Bearer '.$key,
        ];
    }

    /**
     * The account allows 60 requests per minute across all generations.
     * Retroactive detection is off, so this is purely proactive.
     *
     * @return array<int, Limit>
     */
    #[\Override]
    protected function resolveLimits(): array
    {
        return [
            Limit::allow(60)->everyMinute(),
        ];
    }

    #[\Override]
    protected function resolveRateLimitStore(): RateLimitStore
    {
        return new LaravelCacheStore(Cache::store());
    }

    #[\Override]
    public function getRequestException(Response $response, ?Throwable $senderException): ?Throwable
    {
        return PixelforgeException::fromResponse($response, $senderException);
    }
}
