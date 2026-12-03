<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CreditTransactionType;
use App\Support\Usd;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property CreditTransactionType $type
 * @property numeric-string $amount_usd
 * @property numeric-string $balance_after_usd
 * @property string|null $generation_id
 * @property string|null $note
 * @property Carbon|null $created_at
 *
 * @mixin IdeHelperCreditTransaction
 */
#[Guarded(['id'])]
#[WithoutTimestamps]
class CreditTransaction extends Model
{
    /**
     * @return array<string, string>
     */
    #[\Override]
    protected function casts(): array
    {
        return [
            'type' => CreditTransactionType::class,
            'amount_usd' => 'decimal:9',
            'balance_after_usd' => 'decimal:9',
            'created_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Generation, $this> */
    public function generation(): BelongsTo
    {
        return $this->belongsTo(Generation::class);
    }

    public function amount(): Usd
    {
        return Usd::fromDecimal($this->amount_usd);
    }

    public function balanceAfter(): Usd
    {
        return Usd::fromDecimal($this->balance_after_usd);
    }
}
