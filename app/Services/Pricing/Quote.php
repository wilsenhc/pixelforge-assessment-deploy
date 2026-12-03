<?php

declare(strict_types=1);

namespace App\Services\Pricing;

use App\Support\Usd;

/**
 * A pre-submission quote. Text and reasoning tokens are not knowable until the
 * generation completes, so every quote is a range in both provider cost and
 * user price. The maximum price is what we hold and what we gate on.
 */
final readonly class Quote
{
    public function __construct(
        public int $textTokensMin,
        public int $textTokensEstimate,
        public int $textTokensMax,
        public int $imageTokens,
        public int $outputTokens,
        public int $reasoningTokensMin,
        public int $reasoningTokensEstimate,
        public int $reasoningTokensMax,
        public Usd $costMin,
        public Usd $costEstimate,
        public Usd $costMax,
        public Usd $priceMin,
        public Usd $priceEstimate,
        public Usd $priceMax,
        public int $markupBasisPoints,
    ) {
        //
    }

    public function totalTokensEstimate(): int
    {
        return $this->textTokensEstimate
            + $this->imageTokens
            + $this->outputTokens
            + $this->reasoningTokensEstimate;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'tokens' => [
                'text' => [
                    'min' => $this->textTokensMin,
                    'estimate' => $this->textTokensEstimate,
                    'max' => $this->textTokensMax,
                ],
                'images' => $this->imageTokens,
                'output' => $this->outputTokens,
                'reasoning' => [
                    'min' => $this->reasoningTokensMin,
                    'estimate' => $this->reasoningTokensEstimate,
                    'max' => $this->reasoningTokensMax,
                ],
                'total_estimate' => $this->totalTokensEstimate(),
            ],
            'cost' => [
                'min' => $this->costMin->decimal(),
                'estimate' => $this->costEstimate->decimal(),
                'max' => $this->costMax->decimal(),
            ],
            'price' => [
                'min' => $this->priceMin->decimal(),
                'estimate' => $this->priceEstimate->decimal(),
                'max' => $this->priceMax->decimal(),
            ],
            // "price" is what the user pays; these display strings keep the
            // client from re-implementing rounding.
            'display' => [
                'price_estimate' => $this->priceEstimate->format(),
                'price_min' => $this->priceMin->format(),
                'price_max' => $this->priceMax->format(),
                'cost_estimate' => $this->costEstimate->format(),
            ],
            'markup_basis_points' => $this->markupBasisPoints,
        ];
    }
}
