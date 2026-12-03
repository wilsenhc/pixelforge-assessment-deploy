<?php

declare(strict_types=1);

use App\Support\Usd;

it('parses provider decimal strings exactly', function (): void {
    expect(Usd::fromDecimal('0.073750000')->nanodollars)->toBe(73_750_000)
        ->and(Usd::fromDecimal('5.00')->nanodollars)->toBe(5_000_000_000)
        ->and(Usd::fromDecimal('12.5')->nanodollars)->toBe(12_500_000_000)
        ->and(Usd::fromDecimal('-0.000000001')->nanodollars)->toBe(-1)
        ->and(Usd::fromDecimal('0')->nanodollars)->toBe(0)
        ->and(Usd::fromDecimal(null)->nanodollars)->toBe(0);
});

it('round-trips through the exact nine decimal string', function (string $value): void {
    expect(Usd::fromDecimal($value)->decimal())->toBe($value);
})->with([
    '0.000000000',
    '0.000000001',
    '0.073750000',
    '5.000000000',
    '1234.500000000',
    '-0.059450000',
]);

it('converts per-million rates into nanodollars per token', function (): void {
    expect(Usd::ratePerToken('5.00'))->toBe(5_000)
        ->and(Usd::ratePerToken('10.00'))->toBe(10_000)
        ->and(Usd::ratePerToken('40.00'))->toBe(40_000)
        ->and(Usd::ratePerToken('12.50'))->toBe(12_500);
});

it('applies the markup with a ceiling and never undershoots it', function (): void {
    expect(Usd::fromNanodollars(4)->withMarkup(2500)->nanodollars)->toBe(5)
        ->and(Usd::fromNanodollars(1)->withMarkup(2500)->nanodollars)->toBe(2)
        ->and(Usd::fromDecimal('0.059000000')->withMarkup(2500)->decimal())->toBe('0.073750000');

    foreach (range(1, 500) as $nanodollars) {
        $price = Usd::fromNanodollars($nanodollars)->withMarkup(2500);

        expect($price->nanodollars)->toBeGreaterThanOrEqual($nanodollars * 1.25)
            ->and($price->nanodollars)->toBeLessThan($nanodollars * 1.25 + 1);
    }
});

it('formats four decimals for scanning and nine for exact values', function (): void {
    $amount = Usd::fromDecimal('0.073750000');

    expect($amount->format())->toBe('$0.0738')
        ->and($amount->format(9))->toBe('$0.073750000')
        ->and(Usd::fromDecimal('1234.5')->format(2))->toBe('$1,234.50')
        ->and(Usd::fromDecimal('0.04756')->format())->toBe('$0.0476')
        ->and(Usd::zero()->format(2))->toBe('$0.00');
});

it('adds, subtracts and compares without floating point', function (): void {
    $a = Usd::fromDecimal('0.100000001');
    $b = Usd::fromDecimal('0.200000002');

    expect($a->plus($b)->decimal())->toBe('0.300000003')
        ->and($b->minus($a)->decimal())->toBe('0.100000001')
        ->and($a->isLessThan($b))->toBeTrue()
        ->and($b->isGreaterThanOrEqual($b))->toBeTrue()
        ->and($a->minus($b)->isNegative())->toBeTrue();
});
