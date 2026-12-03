<?php

declare(strict_types=1);

namespace App\Services\Pixelforge\Data;

use Carbon\CarbonImmutable;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapInputName(SnakeCaseMapper::class)]
class GenerationData extends Data
{
    /**
     * @param  array<int, string>  $referenceImages
     * @param  array<string, string>  $metadata
     */
    public function __construct(
        public string $id,
        public string $object,
        public string $status,
        public string $prompt,
        public string $size,
        public string $quality,
        public array $referenceImages = [],
        public array $metadata = [],
        public ?string $imageUrl = null,
        public ?CarbonImmutable $imageUrlExpiresAt = null,
        public ?UsageData $usage = null,
        public ?RatesData $rates = null,
        public ?ErrorData $error = null,
        public ?CarbonImmutable $createdAt = null,
        public ?CarbonImmutable $startedAt = null,
        public ?CarbonImmutable $completedAt = null,
    ) {
        //
    }
}
