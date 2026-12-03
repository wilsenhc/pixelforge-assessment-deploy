<?php

declare(strict_types=1);

namespace App\Services\Credit;

use App\Enums\CreditTransactionType;
use App\Exceptions\InsufficientCreditsException;
use App\Models\CreditTransaction;
use App\Models\Generation;
use App\Models\User;
use App\Support\Usd;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * The only writer of a user's balance.
 *
 * A hold is a debit for the top of the quote range; it is released once when a
 * generation fails, or released and replaced by the exact charge when it
 * succeeds. Every mutation writes one ledger row in the same locked
 * transaction, so the ledger always sums to the stored balance.
 */
final class CreditLedger
{
    public function purchase(User $user, Usd $amount, ?string $note = null): CreditTransaction
    {
        if ($amount->isZero() || $amount->isNegative()) {
            throw new InvalidArgumentException('A purchase must be a positive amount.');
        }

        return $this->apply($user, CreditTransactionType::Purchase, $amount, null, $note, once: false)
            ?? throw new InvalidArgumentException('The purchase was not recorded.');
    }

    /**
     * Reserve the generation's upper bound. Returns false when a hold already
     * exists, which makes retries and duplicate callbacks harmless.
     */
    public function hold(User $user, Generation $generation): bool
    {
        return $this->apply(
            $user,
            CreditTransactionType::Hold,
            $generation->held()->negate(),
            $generation,
            'Reserved for generation',
            once: true,
        ) instanceof CreditTransaction;
    }

    public function release(User $user, Generation $generation): bool
    {
        if ($generation->held()->isZero()) {
            return false;
        }

        return $this->apply(
            $user,
            CreditTransactionType::HoldRelease,
            $generation->held(),
            $generation,
            'Reservation released',
            once: true,
        ) instanceof CreditTransaction;
    }

    public function charge(User $user, Generation $generation, Usd $price): bool
    {
        return $this->apply(
            $user,
            CreditTransactionType::Charge,
            $price->negate(),
            $generation,
            'Generation completed',
            once: true,
        ) instanceof CreditTransaction;
    }

    private function apply(
        User $user,
        CreditTransactionType $type,
        Usd $amount,
        ?Generation $generation,
        ?string $note,
        bool $once,
    ): ?CreditTransaction {
        try {
            return DB::transaction(function () use ($user, $type, $amount, $generation, $note): CreditTransaction {
                /** @var User $locked */
                $locked = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();

                $balance = $locked->availableBalance()->plus($amount);

                if ($balance->isNegative()) {
                    throw new InsufficientCreditsException($locked->availableBalance(), $amount->absolute());
                }

                $locked->forceFill(['credit_balance_usd' => $balance->decimal()])->save();

                return CreditTransaction::query()->create([
                    'user_id' => $locked->getKey(),
                    'type' => $type->value,
                    'amount_usd' => $amount->decimal(),
                    'balance_after_usd' => $balance->decimal(),
                    'generation_id' => $generation?->getKey(),
                    'note' => $note,
                    'created_at' => now(),
                ]);
            });
        } catch (UniqueConstraintViolationException $exception) {
            if (! $once) {
                throw $exception;
            }

            return null;
        }
    }
}
