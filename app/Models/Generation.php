<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\GenerationStatus;
use App\Support\Usd;
use Database\Factories\GenerationFactory;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\WithoutIncrementing;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property string $id
 * @property int $user_id
 * @property string|null $retry_of
 * @property int $attempt
 * @property string|null $provider_id
 * @property string $prompt
 * @property string $size
 * @property string $quality
 * @property array<int, string> $reference_images
 * @property GenerationStatus $status
 * @property array<string, int>|null $usage
 * @property array<string, string>|null $rates
 * @property numeric-string $quote_min_cost_usd
 * @property numeric-string $quote_cost_usd
 * @property numeric-string $quote_max_cost_usd
 * @property numeric-string $quote_min_price_usd
 * @property numeric-string $quote_price_usd
 * @property numeric-string $quote_max_price_usd
 * @property numeric-string $held_usd
 * @property numeric-string|null $provider_cost_usd
 * @property numeric-string|null $price_usd
 * @property string|null $image_url
 * @property Carbon|null $image_url_expires_at
 * @property string|null $error_code
 * @property string|null $error_message
 * @property Carbon|null $submit_reserved_at
 * @property int $submit_attempts
 * @property Carbon|null $submitted_at
 * @property Carbon|null $started_at
 * @property Carbon|null $completed_at
 * @property Carbon|null $charged_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User $user
 *
 * @mixin IdeHelperGeneration
 */
#[Guarded(['id'])]
#[WithoutIncrementing]
class Generation extends Model
{
    /** @use HasFactory<GenerationFactory> */
    use HasFactory;

    protected $keyType = 'string';

    /**
     * The database default is not portable: MySQL rejects defaults on JSON
     * columns, Postgres accepts them. Keep the default at the model level.
     *
     * @var array<string, string>
     */
    protected $attributes = [
        'reference_images' => '[]',
    ];

    #[\Override]
    protected static function booted(): void
    {
        static::creating(function (Generation $generation): void {
            $generation->id ??= (string) Str::uuid();
        });
    }

    /**
     * @return array<string, string>
     */
    #[\Override]
    protected function casts(): array
    {
        return [
            'status' => GenerationStatus::class,
            'reference_images' => 'array',
            'usage' => 'array',
            'rates' => 'array',
            'quote_min_cost_usd' => 'decimal:9',
            'quote_cost_usd' => 'decimal:9',
            'quote_max_cost_usd' => 'decimal:9',
            'quote_min_price_usd' => 'decimal:9',
            'quote_price_usd' => 'decimal:9',
            'quote_max_price_usd' => 'decimal:9',
            'held_usd' => 'decimal:9',
            'provider_cost_usd' => 'decimal:9',
            'price_usd' => 'decimal:9',
            'image_url_expires_at' => 'immutable_datetime',
            'submit_reserved_at' => 'immutable_datetime',
            'submitted_at' => 'immutable_datetime',
            'started_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
            'charged_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Generation, $this> */
    public function retryOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'retry_of');
    }

    /** @return HasMany<Generation, $this> */
    public function retries(): HasMany
    {
        return $this->hasMany(self::class, 'retry_of');
    }

    /** @return HasMany<CreditTransaction, $this> */
    public function creditTransactions(): HasMany
    {
        return $this->hasMany(CreditTransaction::class);
    }

    /**
     * @param  Builder<Generation>  $query
     */
    #[Scope]
    protected function nonTerminal(Builder $query): void
    {
        $query->whereIn('status', GenerationStatus::nonTerminalValues());
    }

    /**
     * Generations the provider is currently holding for us, or that we are
     * submitting right now.
     *
     * @param  Builder<Generation>  $query
     */
    #[Scope]
    protected function withProviderSlot(Builder $query): void
    {
        $query->where(function (Builder $query): void {
            $query->where(function (Builder $query): void {
                $query->whereNotNull('provider_id')
                    ->whereIn('status', [
                        GenerationStatus::Queued->value,
                        GenerationStatus::Processing->value,
                    ]);
            })->orWhere(function (Builder $query): void {
                $query->whereNotNull('submit_reserved_at')
                    ->where('submit_reserved_at', '>', now()->subSeconds(30));
            });
        });
    }

    public function isTerminal(): bool
    {
        return $this->status->isTerminal();
    }

    public function hasProviderSlot(): bool
    {
        return $this->provider_id !== null
            && in_array($this->status, [GenerationStatus::Queued, GenerationStatus::Processing], true);
    }

    public function quotedMaxPrice(): Usd
    {
        return Usd::fromDecimal($this->quote_max_price_usd);
    }

    public function held(): Usd
    {
        return Usd::fromDecimal($this->held_usd);
    }

    public function providerCost(): ?Usd
    {
        return $this->provider_cost_usd === null
            ? null
            : Usd::fromDecimal($this->provider_cost_usd);
    }

    public function price(): ?Usd
    {
        return $this->price_usd === null ? null : Usd::fromDecimal($this->price_usd);
    }

    public function hasExpiredImage(): bool
    {
        return $this->image_url !== null
            && $this->image_url_expires_at !== null
            && $this->image_url_expires_at->isPast();
    }
}
