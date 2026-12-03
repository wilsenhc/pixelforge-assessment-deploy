<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\QuoteRequest;
use App\Services\Pricing\PricingService;
use Illuminate\Http\JsonResponse;

class GenerationQuoteController extends Controller
{
    public function store(QuoteRequest $request, PricingService $pricing): JsonResponse
    {
        $data = $request->validated();

        $quote = $pricing->calculator()->quote(
            prompt: (string) ($data['prompt'] ?? ''),
            size: (string) ($data['size'] ?? '1024x1024'),
            quality: (string) ($data['quality'] ?? 'medium'),
            referenceImages: array_values($data['reference_images'] ?? []),
        );

        $available = $request->user()?->availableBalance();

        return response()->json([
            'quote' => $quote->toArray(),
            'balance' => [
                'available' => $available?->decimal(),
                'available_display' => $available?->format(),
                'affordable' => $available?->isGreaterThanOrEqual($quote->priceMax) ?? false,
            ],
        ]);
    }
}
