<?php

declare(strict_types=1);

namespace App\Services\Pixelforge;

/**
 * Verifies `Pixelforge-Signature: t=<unix>,v1=<hex>` over the raw request
 * body. The raw body matters: decoding and re-encoding it would change the
 * bytes the provider signed.
 */
final class WebhookSignature
{
    public function verify(string $rawBody, ?string $header): bool
    {
        $secret = (string) config('pixelforge.webhook_secret');

        if ($secret === '' || $header === null || $header === '') {
            return false;
        }

        $timestamp = null;
        $signature = null;

        foreach (explode(',', $header) as $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, null);

            if ($key === 't' && $value !== null && ctype_digit($value)) {
                $timestamp = (int) $value;
            }

            if ($key === 'v1' && $value !== null) {
                $signature = strtolower($value);
            }
        }

        if ($timestamp === null || $signature === null) {
            return false;
        }

        $tolerance = (int) config('pixelforge.webhook_tolerance_seconds');

        if (abs(time() - $timestamp) > $tolerance) {
            return false;
        }

        $expected = hash_hmac('sha256', $timestamp.'.'.$rawBody, $secret);

        return hash_equals($expected, $signature);
    }
}
