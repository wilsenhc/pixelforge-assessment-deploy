<?php

declare(strict_types=1);

namespace App\Services\Generations;

use App\Enums\GenerationStatus;
use App\Models\Generation;
use App\Support\Usd;

/**
 * The shape a generation takes when it crosses into the browser. One presenter
 * keeps the history, the live update and the retry response consistent.
 */
final class GenerationPresenter
{
    /**
     * @return array<string, mixed>
     */
    public function present(Generation $generation): array
    {
        $status = $generation->status;

        return [
            'id' => $generation->id,
            'prompt' => $generation->prompt,
            'size' => $generation->size,
            'quality' => $generation->quality,
            'reference_images' => $generation->reference_images,
            'status' => $status->value,
            'status_label' => $status->label(),
            'status_tone' => $this->tone($status),
            'attempt' => $generation->attempt,
            'retry_of' => $generation->retry_of,
            'quote' => [
                'min' => $generation->quote_min_price_usd,
                'estimate' => $generation->quote_price_usd,
                'max' => $generation->quote_max_price_usd,
                'estimate_display' => Usd::fromDecimal($generation->quote_price_usd)->format(),
            ],
            'price' => [
                'estimated' => $generation->quote_price_usd,
                'actual' => $generation->price_usd,
                'actual_display' => $generation->price()?->format(),
            ],
            'image_url' => $generation->hasExpiredImage() ? null : $generation->image_url,
            'image_expired' => $generation->hasExpiredImage(),
            'image_expires_at' => $generation->image_url_expires_at?->toIso8601String(),
            'error' => $generation->error_code === null ? null : [
                'code' => $generation->error_code,
                'message' => $generation->error_message,
            ],
            'can_retry' => $status === GenerationStatus::Failed,
            'created_at' => $generation->created_at?->toIso8601String(),
            'completed_at' => $generation->completed_at?->toIso8601String(),
        ];
    }

    private function tone(GenerationStatus $status): string
    {
        return match ($status) {
            GenerationStatus::Waiting, GenerationStatus::Queued => 'pending',
            GenerationStatus::Processing => 'active',
            GenerationStatus::Succeeded => 'success',
            GenerationStatus::Failed => 'danger',
        };
    }
}
