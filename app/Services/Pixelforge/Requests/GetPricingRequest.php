<?php

declare(strict_types=1);

namespace App\Services\Pixelforge\Requests;

use App\Services\Pixelforge\Data\PricingData;
use Illuminate\Support\Facades\Cache;
use Saloon\CachePlugin\Contracts\Cacheable;
use Saloon\CachePlugin\Contracts\Driver;
use Saloon\CachePlugin\Drivers\LaravelCacheDriver;
use Saloon\CachePlugin\Traits\HasCaching;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Http\Response;

class GetPricingRequest extends Request implements Cacheable
{
    use HasCaching;

    protected Method $method = Method::GET;

    #[\Override]
    public function resolveEndpoint(): string
    {
        return '/pricing';
    }

    #[\Override]
    public function resolveCacheDriver(): Driver
    {
        return new LaravelCacheDriver(Cache::store());
    }

    #[\Override]
    public function cacheExpiryInSeconds(): int
    {
        return (int) config('pixelforge.pricing_cache_seconds');
    }

    #[\Override]
    public function createDtoFromResponse(Response $response): PricingData
    {
        /** @var array<string, mixed> $payload */
        $payload = $response->json();

        return PricingData::from($payload);
    }
}
