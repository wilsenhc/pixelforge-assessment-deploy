<?php

declare(strict_types=1);

namespace App\Services\Pixelforge\Requests;

use App\Services\Pixelforge\Data\GenerationData;
use Saloon\Contracts\Body\HasBody;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Http\Response;
use Saloon\Traits\Body\HasJsonBody;

class CreateGenerationRequest extends Request implements HasBody
{
    use HasJsonBody;

    protected Method $method = Method::POST;

    /**
     * @param  array<int, string>  $referenceImages
     * @param  array<string, string>  $metadata
     */
    public function __construct(
        private readonly string $idempotencyKey,
        private readonly string $prompt,
        private readonly string $size,
        private readonly string $quality,
        private readonly array $referenceImages,
        private readonly array $metadata,
    ) {
        //
    }

    #[\Override]
    public function resolveEndpoint(): string
    {
        return '/generations';
    }

    /**
     * @return array<string, string>
     */
    #[\Override]
    protected function defaultHeaders(): array
    {
        return [
            'Idempotency-Key' => $this->idempotencyKey,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaultBody(): array
    {
        return [
            'prompt' => $this->prompt,
            'size' => $this->size,
            'quality' => $this->quality,
            'reference_images' => array_values($this->referenceImages),
            'metadata' => $this->metadata,
        ];
    }

    #[\Override]
    public function createDtoFromResponse(Response $response): GenerationData
    {
        /** @var array<string, mixed> $payload */
        $payload = $response->json();

        return GenerationData::from($payload);
    }
}
