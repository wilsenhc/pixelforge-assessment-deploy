<?php

declare(strict_types=1);

use App\Services\Pricing\PricingCalculator;
use App\Services\Pricing\Rates;

function calculator(): PricingCalculator
{
    return PricingCalculator::fromConfig();
}

it('computes the documented example exactly', function (): void {
    $quote = calculator()->quote(str_repeat('a', 1000), '1024x1024', 'medium');

    expect($quote->textTokensEstimate)->toBe(250)
        ->and($quote->textTokensMin)->toBe(212)
        ->and($quote->textTokensMax)->toBe(288)
        ->and($quote->outputTokens)->toBe(1100)
        ->and($quote->reasoningTokensMin)->toBe(200)
        ->and($quote->reasoningTokensEstimate)->toBe(1100)
        ->and($quote->reasoningTokensMax)->toBe(2000)
        ->and($quote->imageTokens)->toBe(0)
        ->and($quote->costMin->decimal())->toBe('0.047560000')
        ->and($quote->costEstimate->decimal())->toBe('0.059000000')
        ->and($quote->costMax->decimal())->toBe('0.070440000')
        ->and($quote->priceMin->decimal())->toBe('0.059450000')
        ->and($quote->priceEstimate->decimal())->toBe('0.073750000')
        ->and($quote->priceMax->decimal())->toBe('0.088050000');
});

it('uses the published output tokens for every size and quality', function (string $quality, string $size, int $expected): void {
    $quote = calculator()->quote('a prompt', $size, $quality);

    expect($quote->outputTokens)->toBe($expected);
})->with([
    ['low', '1024x1024', 280],
    ['low', '1536x1024', 420],
    ['low', '1024x1536', 420],
    ['medium', '1024x1024', 1100],
    ['medium', '1536x1024', 1650],
    ['medium', '1024x1536', 1650],
    ['high', '1024x1024', 4300],
    ['high', '1536x1024', 6450],
    ['high', '1024x1536', 6450],
]);

it('bills 765 image tokens per reference image', function (): void {
    $without = calculator()->quote('a prompt', '1024x1024', 'medium');
    $four = calculator()->quote('a prompt', '1024x1024', 'medium', [
        'https://example.test/a.png',
        'https://example.test/b.png',
        'https://example.test/c.png',
        'https://example.test/d.png',
    ]);

    expect($four->imageTokens)->toBe(765 * 4)
        ->and($four->costEstimate->minus($without->costEstimate)->decimal())->toBe('0.030600000');
});

it('bounds text tokens by fifteen percent either side of the estimate', function (int $characters, int $estimate, int $min, int $max): void {
    $quote = calculator()->quote(str_repeat('a', $characters), '1024x1024', 'medium');

    expect($quote->textTokensEstimate)->toBe($estimate)
        ->and($quote->textTokensMin)->toBe($min)
        ->and($quote->textTokensMax)->toBe($max);
})->with([
    [1, 1, 0, 2],
    [4, 1, 0, 2],
    [5, 2, 1, 3],
    [1000, 250, 212, 288],
    [4000, 1000, 850, 1150],
]);

it('counts the prompt in unicode characters', function (): void {
    $quote = calculator()->quote(str_repeat('é', 8), '1024x1024', 'low');

    expect($quote->textTokensEstimate)->toBe(2);
});

it('computes actual cost from the generation frozen rates', function (): void {
    $calculator = calculator();

    $usage = [
        'input_text_tokens' => 250,
        'input_image_tokens' => 1530,
        'output_tokens' => 1100,
        'reasoning_tokens' => 3184,
        'total_tokens' => 6064,
    ];

    $cost = $calculator->actualCost($usage, Rates::fallback()->toArray());

    expect($cost)->not->toBeNull()
        ->and($cost?->decimal())->toBe('0.100350000')
        ->and($calculator->actualCost(null, Rates::fallback()->toArray()))->toBeNull();
});

it('serialises a quote with every value the client needs', function (): void {
    $quote = calculator()->quote('a prompt', '1024x1024', 'medium');
    $array = $quote->toArray();

    expect($array['price'])->toHaveKeys(['min', 'estimate', 'max'])
        ->and($array['tokens'])->toHaveKeys(['text', 'images', 'output', 'reasoning', 'total_estimate'])
        ->and($array['display']['price_estimate'])->toBeString()
        ->and($array['markup_basis_points'])->toBe(2500);
});
