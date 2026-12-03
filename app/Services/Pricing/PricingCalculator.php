<?php

declare(strict_types=1);

namespace App\Services\Pricing;

use App\Models\Generation;
use App\Support\Usd;
use InvalidArgumentException;

/**
 * Turns a prompt, size, quality and reference list into a cost range.
 *
 * Output and image tokens are exact at submit time. Text tokens vary by 15%
 * around a four-characters-per-token estimate, and reasoning tokens are only
 * known at completion, so both contribute a bounded range.
 */
final class PricingCalculator
{
    /**
     * @param  array<string, mixed>  $tokenRules
     */
    public function __construct(
        private readonly Rates $rates,
        private array $tokenRules,
        private readonly int $markupBasisPoints,
    ) {
        //
    }

    public static function fromConfig(?Rates $rates = null): self
    {
        /** @var array<string, mixed> $rules */
        $rules = config('pixelforge.tokens');

        return new self(
            rates: $rates ?? Rates::fallback(),
            tokenRules: $rules,
            markupBasisPoints: (int) config('pixelforge.markup_basis_points'),
        );
    }

    public function rates(): Rates
    {
        return $this->rates;
    }

    public function priceFor(Usd $cost): Usd
    {
        return $cost->withMarkup($this->markupBasisPoints);
    }

    /**
     * @param  array<int, string>  $referenceImages
     */
    public function quote(
        string $prompt,
        string $size,
        string $quality,
        array $referenceImages = [],
    ): Quote {
        $textTokens = $this->textTokenBounds($prompt);

        $imageTokens = count($referenceImages) * (int) $this->tokenRules['per_reference_image'];

        $outputTokens = $this->outputTokens($size, $quality);
        $reasoning = $this->reasoningBounds($quality);

        $perToken = $this->rates->perTokenNanodollars();

        $costMin = Usd::fromNanodollars(
            $textTokens['min'] * $perToken['input_text_tokens']
            + $imageTokens * $perToken['input_image_tokens']
            + $outputTokens * $perToken['output_tokens']
            + $reasoning['min'] * $perToken['reasoning_tokens'],
        );

        $costEstimate = Usd::fromNanodollars(
            $textTokens['estimate'] * $perToken['input_text_tokens']
            + $imageTokens * $perToken['input_image_tokens']
            + $outputTokens * $perToken['output_tokens']
            + $reasoning['estimate'] * $perToken['reasoning_tokens'],
        );

        $costMax = Usd::fromNanodollars(
            $textTokens['max'] * $perToken['input_text_tokens']
            + $imageTokens * $perToken['input_image_tokens']
            + $outputTokens * $perToken['output_tokens']
            + $reasoning['max'] * $perToken['reasoning_tokens'],
        );

        return new Quote(
            textTokensMin: $textTokens['min'],
            textTokensEstimate: $textTokens['estimate'],
            textTokensMax: $textTokens['max'],
            imageTokens: $imageTokens,
            outputTokens: $outputTokens,
            reasoningTokensMin: $reasoning['min'],
            reasoningTokensEstimate: $reasoning['estimate'],
            reasoningTokensMax: $reasoning['max'],
            costMin: $costMin,
            costEstimate: $costEstimate,
            costMax: $costMax,
            priceMin: $this->priceFor($costMin),
            priceEstimate: $this->priceFor($costEstimate),
            priceMax: $this->priceFor($costMax),
            markupBasisPoints: $this->markupBasisPoints,
        );
    }

    /**
     * What the provider actually charged us, using the rates frozen on the
     * generation at creation time.
     *
     * @param  array<string, int>|null  $usage
     * @param  array<string, string>|null  $rates
     */
    public function actualCost(?array $usage, ?array $rates): ?Usd
    {
        if ($usage === null || $rates === null) {
            return null;
        }

        return Rates::fromProvider($rates)->costFor($usage);
    }

    /**
     * @return array{min: int, estimate: int, max: int}
     */
    private function textTokenBounds(string $prompt): array
    {
        $characters = mb_strlen($prompt, 'UTF-8');
        $perToken = max(1, (int) $this->tokenRules['characters_per_text_token']);

        $estimate = intdiv($characters + $perToken - 1, $perToken);

        if ($estimate === 0) {
            return ['min' => 0, 'estimate' => 0, 'max' => 0];
        }

        $variance = (int) $this->tokenRules['text_token_variance_basis_points'];
        $down = 10_000 - $variance;
        $up = 10_000 + $variance;

        return [
            'min' => intdiv($estimate * $down, 10_000),
            'estimate' => $estimate,
            'max' => intdiv($estimate * $up + 9_999, 10_000),
        ];
    }

    private function outputTokens(string $size, string $quality): int
    {
        /** @var array<string, array<string, int>> $table */
        $table = $this->tokenRules['output'];

        $tokens = $table[$quality][$size] ?? null;

        if ($tokens === null) {
            throw new InvalidArgumentException("No output token count for {$quality} at {$size}.");
        }

        return $tokens;
    }

    /**
     * @return array{min: int, estimate: int, max: int}
     */
    private function reasoningBounds(string $quality): array
    {
        /** @var array<string, array{min: int, max: int}> $bands */
        $bands = $this->tokenRules['reasoning'];

        $band = $bands[$quality] ?? null;

        if ($band === null) {
            throw new InvalidArgumentException("No reasoning band for {$quality} quality.");
        }

        return [
            'min' => $band['min'],
            'estimate' => intdiv($band['min'] + $band['max'], 2),
            'max' => $band['max'],
        ];
    }
}
