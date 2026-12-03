<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Quotes are requested while the user types, so every field is optional and
 * unknown sizes or qualities fall back to the defaults.
 */
class QuoteRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $maxReferenceImages = (int) config('pixelforge.tokens.max_reference_images');

        return [
            'prompt' => ['nullable', 'string', 'max:4000'],
            'size' => ['sometimes', 'string', Rule::in(config('pixelforge.sizes'))],
            'quality' => ['sometimes', 'string', Rule::in(config('pixelforge.qualities'))],
            'reference_images' => ['array', "max:{$maxReferenceImages}"],
            'reference_images.*' => ['string', 'url:http,https', 'max:2048'],
        ];
    }
}
