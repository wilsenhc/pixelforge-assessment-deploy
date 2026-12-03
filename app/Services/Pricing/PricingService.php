<?php

declare(strict_types=1);

namespace App\Services\Pricing;

use App\Services\Pixelforge\Data\PricingData;
use App\Services\Pixelforge\PixelforgeConnector;
use App\Services\Pixelforge\Requests\GetPricingRequest;
use Throwable;

/**
 * Supplies a PricingCalculator whose rates come from the provider's pricing
 * endpoint (cached) and fall back to configuration when it is unavailable.
 */
final readonly class PricingService
{
    public function __construct(private PixelforgeConnector $connector)
    {
        //
    }

    public function calculator(): PricingCalculator
    {
        return new PricingCalculator(
            rates: $this->rates(),
            tokenRules: config('pixelforge.tokens'),
            markupBasisPoints: (int) config('pixelforge.markup_basis_points'),
        );
    }

    public function rates(): Rates
    {
        try {
            /** @var PricingData $pricing */
            $pricing = $this->connector->send(new GetPricingRequest)->dto();

            return $pricing->toRates();
        } catch (Throwable) {
            return Rates::fallback();
        }
    }
}
