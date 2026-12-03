<?php

declare(strict_types=1);

namespace App\Services\Pixelforge\Data;

use App\Services\Pricing\Rates;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapInputName(SnakeCaseMapper::class)]
class RatesData extends Data
{
    public function __construct(
        public string $inputTextTokens,
        public string $inputImageTokens,
        public string $outputTokens,
        public string $reasoningTokens,
    ) {
        //
    }

    public function toRates(): Rates
    {
        return Rates::fromProvider($this->toProviderArray());
    }

    /**
     * @return array<string, string>
     */
    public function toProviderArray(): array
    {
        return [
            'input_text_tokens' => $this->inputTextTokens,
            'input_image_tokens' => $this->inputImageTokens,
            'output_tokens' => $this->outputTokens,
            'reasoning_tokens' => $this->reasoningTokens,
        ];
    }
}
