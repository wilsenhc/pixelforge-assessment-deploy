<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $provider_event_id
 * @property string $type
 * @property string|null $generation_id
 * @property string|null $provider_generation_id
 * @property array<string, mixed> $payload
 * @property int|null $delivery_attempt
 * @property string|null $apply_result
 * @property Carbon $received_at
 * @property Carbon|null $applied_at
 *
 * @mixin IdeHelperWebhookEvent
 */
#[Guarded(['id'])]
#[WithoutTimestamps]
class WebhookEvent extends Model
{
    /**
     * @return array<string, string>
     */
    #[\Override]
    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'received_at' => 'immutable_datetime',
            'applied_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Generation, $this> */
    public function generation(): BelongsTo
    {
        return $this->belongsTo(Generation::class);
    }
}
