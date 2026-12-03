<?php

declare(strict_types=1);

namespace App\Services\Pricing;

use App\Support\Usd;

/**
 * The provider's published rates, as USD per 1,000,000 tokens.
 *
 * A generation carries its own frozen rates, so billing always constructs a
 * Rates instance from the generation rather than from the pricing cache.
 */
final readonly class Rates
{
    public function __construct(
        public string $textPerMillion,
        public string $imagePerMillion,
        public string $outputPerMillion,
        public string $reasoningPerMillion,
    ) {
        //
    }

    /**
     * @param  array<string, string>  $rates
     */
    public static function fromProvider(array $rates): self
    {
        return new self(
            textPerMillion: (string) $rates['input_text_tokens'],
            imagePerMillion: (string) $rates['input_image_tokens'],
            outputPerMillion: (string) $rates['output_tokens'],
            reasoningPerMillion: (string) $rates['reasoning_tokens'],
        );
    }

    public static function fallback(): self
    {
        /** @var array<string, string> $rates */
        $rates = config('pixelforge.rates');

        return self::fromProvider($rates);
    }

    /**
     * Nanodollars per single token, keyed by the provider's usage fields.
     *
     * @return array<string, int>
     */
    public function perTokenNanodollars(): array
    {
        return [
            'input_text_tokens' => Usd::ratePerToken($this->textPerMillion),
            'input_image_tokens' => Usd::ratePerToken($this->imagePerMillion),
            'output_tokens' => Usd::ratePerToken($this->outputPerMillion),
            'reasoning_tokens' => Usd::ratePerToken($this->reasoningPerMillion),
        ];
    }

    /**
     * The exact provider cost for a completed generation's usage.
     *
     * @param  array<string, int>  $usage
     */
    public function costFor(array $usage): Usd
    {
        $total = 0;

        foreach ($this->perTokenNanodollars() as $field => $rate) {
            $total += ((int) ($usage[$field] ?? 0)) * $rate;
        }

        return Usd::fromNanodollars($total);
    }

    /**
     * @return array<string, string>
     */
    public function toArray(): array
    {
        return [
            'input_text_tokens' => $this->textPerMillion,
            'input_image_tokens' => $this->imagePerMillion,
            'output_tokens' => $this->outputPerMillion,
            'reasoning_tokens' => $this->reasoningPerMillion,
        ];
    }
}
