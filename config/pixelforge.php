<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Provider connection
    |--------------------------------------------------------------------------
    |
    | One API key per environment. Each key owns its own webhook URL, signing
    | secret and usage report, so these three values must belong together.
    |
    */

    'base_url' => env('PIXELFORGE_BASE_URL', 'https://pixelforge.promptedit.dev/v1'),

    'api_key' => env('PIXELFORGE_API_KEY'),

    'webhook_secret' => env('PIXELFORGE_WEBHOOK_SECRET'),

    'webhook_tolerance_seconds' => (int) env('PIXELFORGE_WEBHOOK_TOLERANCE_SECONDS', 300),

    /*
    |--------------------------------------------------------------------------
    | Billing
    |--------------------------------------------------------------------------
    |
    | Prices are the provider cost plus this markup, in basis points. One
    | nanodollar is the smallest unit the provider reports, so every cost we
    | record is exact and the markup is a single ceiling operation.
    |
    */

    'markup_basis_points' => (int) env('PIXELFORGE_MARKUP_BASIS_POINTS', 2500),

    'pricing_cache_seconds' => (int) env('PIXELFORGE_PRICING_CACHE_SECONDS', 300),

    'max_in_flight' => (int) env('PIXELFORGE_MAX_IN_FLIGHT', 3),

    'poll_on_page_load' => (bool) env('PIXELFORGE_POLL_ON_PAGE_LOAD', true),

    /*
    |--------------------------------------------------------------------------
    | Rates (fallback)
    |--------------------------------------------------------------------------
    |
    | USD per 1,000,000 tokens. GET /v1/pricing is authoritative and is cached;
    | these values keep quoting alive when the pricing endpoint is unreachable.
    | Billing never reads them — it uses the rates frozen on the generation.
    |
    */

    'rates' => [
        'input_text_tokens' => '5.00',
        'input_image_tokens' => '10.00',
        'output_tokens' => '40.00',
        'reasoning_tokens' => '12.50',
    ],

    /*
    |--------------------------------------------------------------------------
    | Token rules
    |--------------------------------------------------------------------------
    |
    | Output tokens are deterministic per size and quality. Reasoning tokens
    | are only known at completion, bounded per quality. Text tokens are
    | estimated at four characters per token and vary by 15% either way.
    |
    */

    'tokens' => [
        'characters_per_text_token' => 4,
        'text_token_variance_basis_points' => 1500,
        'per_reference_image' => 765,
        'max_reference_images' => 4,

        'output' => [
            'low' => ['1024x1024' => 280, '1536x1024' => 420, '1024x1536' => 420],
            'medium' => ['1024x1024' => 1100, '1536x1024' => 1650, '1024x1536' => 1650],
            'high' => ['1024x1024' => 4300, '1536x1024' => 6450, '1024x1536' => 6450],
        ],

        'reasoning' => [
            'low' => ['min' => 0, 'max' => 500],
            'medium' => ['min' => 200, 'max' => 2000],
            'high' => ['min' => 1000, 'max' => 8000],
        ],
    ],

    'sizes' => ['1024x1024', '1536x1024', '1024x1536'],

    'qualities' => ['low', 'medium', 'high'],

];
