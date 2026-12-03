<?php

declare(strict_types=1);

namespace App\Services\Pixelforge\Requests;

use App\Services\Pixelforge\Data\GenerationData;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Http\Response;

class GetGenerationRequest extends Request
{
    protected Method $method = Method::GET;

    public function __construct(private readonly string $providerId)
    {
        //
    }

    #[\Override]
    public function resolveEndpoint(): string
    {
        return '/generations/'.rawurlencode($this->providerId);
    }

    #[\Override]
    public function createDtoFromResponse(Response $response): GenerationData
    {
        /** @var array<string, mixed> $payload */
        $payload = $response->json();

        return GenerationData::from($payload);
    }
}
