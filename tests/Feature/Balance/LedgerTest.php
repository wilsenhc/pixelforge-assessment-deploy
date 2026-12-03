<?php

declare(strict_types=1);

use App\Exceptions\InsufficientCreditsException;
use App\Models\CreditTransaction;
use App\Models\Generation;
use App\Models\User;
use App\Services\Credit\CreditLedger;
use App\Support\Usd;

function ledgerUser(string $amount = '5.00'): User
{
    $user = User::factory()->create();

    app(CreditLedger::class)->purchase($user, Usd::fromDecimal($amount));

    return $user->refresh();
}

function ledgerGeneration(User $user, string $held = '1.000000000'): Generation
{
    return Generation::factory()->forUser($user)->create([
        'held_usd' => $held,
    ]);
}

it('records a purchase and its resulting balance', function (): void {
    $user = ledgerUser('5.00');

    $transaction = CreditTransaction::sole();

    expect($user->availableBalance()->decimal())->toBe('5.000000000')
        ->and($transaction->type->value)->toBe('purchase')
        ->and($transaction->balanceAfter()->decimal())->toBe('5.000000000');
});

it('holds, releases and charges without ever double recording', function (): void {
    $user = ledgerUser('5.00');
    $generation = ledgerGeneration($user, '1.000000000');
    $ledger = app(CreditLedger::class);

    expect($ledger->hold($user, $generation))->toBeTrue()
        ->and($ledger->hold($user, $generation))->toBeFalse()
        ->and($user->fresh()->availableBalance()->decimal())->toBe('4.000000000')
        ->and($ledger->release($user, $generation))->toBeTrue()
        ->and($ledger->release($user, $generation))->toBeFalse()
        ->and($user->fresh()->availableBalance()->decimal())->toBe('5.000000000')
        ->and($ledger->charge($user, $generation, Usd::fromDecimal('0.750000000')))->toBeTrue()
        ->and($ledger->charge($user, $generation, Usd::fromDecimal('0.750000000')))->toBeFalse()
        ->and($user->fresh()->availableBalance()->decimal())->toBe('4.250000000');

    $ledgerSum = $user->creditTransactions()->get()
        ->sum(fn (CreditTransaction $transaction): int => $transaction->amount()->nanodollars);

    expect($ledgerSum)->toBe($user->fresh()->availableBalance()->nanodollars);
});

it('refuses a hold the balance cannot cover and leaves no trace', function (): void {
    $user = ledgerUser('0.50');
    $generation = ledgerGeneration($user, '2.000000000');

    expect(fn () => app(CreditLedger::class)->hold($user, $generation))
        ->toThrow(InsufficientCreditsException::class)
        ->and($user->fresh()->availableBalance()->decimal())->toBe('0.500000000')
        ->and(CreditTransaction::query()->where('type', 'hold')->count())->toBe(0);
});

it('keeps the ledger sum equal to the balance over many operations', function (): void {
    $user = ledgerUser('10.00');
    $ledger = app(CreditLedger::class);

    for ($i = 0; $i < 20; $i++) {
        $generation = ledgerGeneration($user, '0.500000000');
        $ledger->hold($user, $generation);
        $ledger->release($user, $generation);
        $ledger->charge($user, $generation, Usd::fromDecimal('0.250000000'));
    }

    $ledgerSum = $user->creditTransactions()->get()
        ->sum(fn (CreditTransaction $transaction): int => $transaction->amount()->nanodollars);

    expect($ledgerSum)->toBe($user->fresh()->availableBalance()->nanodollars)
        ->and($user->fresh()->availableBalance()->decimal())->toBe('5.000000000');
});
