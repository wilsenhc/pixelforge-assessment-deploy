<?php

declare(strict_types=1);

namespace App\Services\Pixelforge\Data;

use App\Services\Pricing\Rates;
use Spatie\LaravelData\Data;

class PricingData extends Data
{
    /**
     * @param  array<string, mixed>  $tokens
     */
    public function __construct(
        public string $object,
        public string $currency,
        public string $unit,
        public RatesData $rates,
        public array $tokens,
    ) {
        //
    }

    public function toRates(): Rates
    {
        return $this->rates->toRates();
    }

    /**
     * The token rules in the shape PricingCalculator expects.
     *
     * @return array<string, mixed>
     */
    public function toTokenRules(): array
    {
        $variance = (float) ($this->tokens['text_token_variance'] ?? 0.15);

        /** @var array<string, array<string, int>> $output */
        $output = $this->tokens['output'] ?? [];

        /** @var array<string, array{min: int, max: int}> $reasoning */
        $reasoning = $this->tokens['reasoning'] ?? [];

        return [
            'characters_per_text_token' => (int) ($this->tokens['characters_per_text_token'] ?? 4),
            'text_token_variance_basis_points' => (int) round($variance * 10_000),
            'per_reference_image' => (int) ($this->tokens['per_reference_image'] ?? 765),
            'max_reference_images' => (int) ($this->tokens['max_reference_images'] ?? 4),
            'output' => $output,
            'reasoning' => $reasoning,
        ];
    }
}
