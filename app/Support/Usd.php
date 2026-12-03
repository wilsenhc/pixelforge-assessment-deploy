<?php

declare(strict_types=1);

namespace App\Support;

use InvalidArgumentException;
use Stringable;

/**
 * An exact USD amount held as a signed integer number of nanodollars.
 *
 * Pixelforge reports costs with nine decimal places, which is exactly the
 * nanodollar. Every monetary value in the application passes through this
 * class, so no float ever touches money.
 */
final readonly class Usd implements Stringable
{
    public const int NANO_PER_DOLLAR = 1_000_000_000;

    public const int SCALE = 9;

    public function __construct(public int $nanodollars)
    {
        //
    }

    public static function zero(): self
    {
        return new self(0);
    }

    public static function fromNanodollars(int $nanodollars): self
    {
        return new self($nanodollars);
    }

    /**
     * Parse a decimal string such as "0.073750000", "5.00" or "-12.5".
     *
     * Digits beyond nine decimal places are truncated; the provider never
     * sends more precision than that.
     */
    public static function fromDecimal(string|int|null $value): self
    {
        if ($value === null || $value === '') {
            return self::zero();
        }

        $string = trim((string) $value);
        $negative = str_starts_with($string, '-');
        $string = ltrim($string, '+-');

        [$whole, $fraction] = array_pad(explode('.', $string, 2), 2, '');

        $whole = preg_replace('/\D/', '', $whole) ?? '0';
        $fraction = preg_replace('/\D/', '', $fraction) ?? '';

        $nanodollars = (int) $whole * self::NANO_PER_DOLLAR
            + (int) str_pad(substr($fraction, 0, self::SCALE), self::SCALE, '0');

        return new self($negative ? -$nanodollars : $nanodollars);
    }

    /**
     * Convert a "USD per 1,000,000 tokens" rate into nanodollars per token.
     */
    public static function ratePerToken(string $perMillion): int
    {
        $rate = self::fromDecimal($perMillion);

        $numerator = $rate->nanodollars;
        $denominator = 1_000_000;

        $quotient = intdiv(abs($numerator), $denominator);
        $remainder = abs($numerator) % $denominator;

        return ($numerator < 0 ? -$quotient : $quotient) + ($remainder > 0 ? 1 : 0);
    }

    /**
     * @param  array<int, self>  $amounts
     */
    public static function sum(array $amounts): self
    {
        $total = 0;

        foreach ($amounts as $amount) {
            $total += $amount->nanodollars;
        }

        return new self($total);
    }

    public function plus(self $other): self
    {
        return new self($this->nanodollars + $other->nanodollars);
    }

    public function minus(self $other): self
    {
        return new self($this->nanodollars - $other->nanodollars);
    }

    public function multiply(int $factor): self
    {
        return new self($this->nanodollars * $factor);
    }

    public function negate(): self
    {
        return new self(-$this->nanodollars);
    }

    public function absolute(): self
    {
        return new self(abs($this->nanodollars));
    }

    /**
     * ceil($this * $numerator / $denominator), in integer nanodollars.
     */
    public function ceilMulDiv(int $numerator, int $denominator): self
    {
        if ($denominator <= 0) {
            throw new InvalidArgumentException('The divisor must be positive.');
        }

        $product = $this->nanodollars * $numerator;
        $quotient = intdiv($product, $denominator);

        if ($product % $denominator !== 0) {
            $quotient += $product > 0 ? 1 : 0;
        }

        return new self($quotient);
    }

    public function withMarkup(int $basisPoints): self
    {
        return $this->ceilMulDiv(10_000 + $basisPoints, 10_000);
    }

    public function isZero(): bool
    {
        return $this->nanodollars === 0;
    }

    public function isNegative(): bool
    {
        return $this->nanodollars < 0;
    }

    public function isLessThan(self $other): bool
    {
        return $this->nanodollars < $other->nanodollars;
    }

    public function isGreaterThan(self $other): bool
    {
        return $this->nanodollars > $other->nanodollars;
    }

    public function isGreaterThanOrEqual(self $other): bool
    {
        return $this->nanodollars >= $other->nanodollars;
    }

    public function equals(self $other): bool
    {
        return $this->nanodollars === $other->nanodollars;
    }

    /**
     * The exact decimal string, always with nine decimal places.
     */
    public function decimal(): string
    {
        $sign = $this->nanodollars < 0 ? '-' : '';
        $absolute = abs($this->nanodollars);

        return sprintf(
            '%s%d.%09d',
            $sign,
            intdiv($absolute, self::NANO_PER_DOLLAR),
            $absolute % self::NANO_PER_DOLLAR,
        );
    }

    /**
     * Round half-up for display. Defaults to four decimal places; pass nine
     * for the exact value.
     */
    public function format(int $decimals = 4): string
    {
        if ($decimals < 0 || $decimals > self::SCALE) {
            throw new InvalidArgumentException('Display precision must be between 0 and 9.');
        }

        $unit = 10 ** (self::SCALE - $decimals);
        $absolute = abs($this->nanodollars);
        $rounded = intdiv($absolute + intdiv($unit, 2), $unit);
        $factor = 10 ** $decimals;

        $whole = intdiv($rounded, $factor);
        $fraction = $rounded % $factor;

        $whole = preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', (string) $whole) ?? (string) $whole;

        return sprintf(
            '%s$%s%s',
            $this->nanodollars < 0 ? '-' : '',
            $whole,
            $decimals > 0 ? '.'.str_pad((string) $fraction, $decimals, '0', STR_PAD_LEFT) : '',
        );
    }

    #[\Override]
    public function __toString(): string
    {
        return $this->decimal();
    }
}
