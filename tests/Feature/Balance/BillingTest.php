<?php

declare(strict_types=1);

use App\Models\CreditTransaction;
use App\Models\User;
use App\Services\Credit\CreditLedger;
use App\Support\Usd;
use Inertia\Testing\AssertableInertia as Assert;

function billingUser(string $amount = '5.00'): User
{
    $user = User::factory()->create();

    app(CreditLedger::class)->purchase($user, Usd::fromDecimal($amount));

    return $user->refresh();
}

it('shows the balance and ledger', function (): void {
    $user = billingUser('5.00');

    $this->actingAs($user)
        ->get('/billing')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Billing')
            ->where('balance.available', '5.000000000')
            ->has('transactions', 1));
});

it('adds credits through a demo purchase', function (): void {
    $user = billingUser('5.00');

    $this->actingAs($user)
        ->post('/billing/purchase', ['amount' => '10.00'])
        ->assertRedirect();

    expect($user->fresh()->availableBalance()->decimal())->toBe('15.000000000')
        ->and(CreditTransaction::query()->where('type', 'purchase')->count())->toBe(2);
});

it('rejects invalid purchase amounts', function (mixed $amount): void {
    $user = billingUser('5.00');

    $this->actingAs($user)
        ->post('/billing/purchase', ['amount' => $amount])
        ->assertSessionHasErrors('amount');

    expect($user->fresh()->availableBalance()->decimal())->toBe('5.000000000');
})->with([
    'zero' => [0],
    'negative' => [-5],
    'over the cap' => [1000.01],
    'too many decimals' => ['1.234'],
    'not a number' => ['lots'],
]);

it('requires authentication for billing', function (): void {
    $this->get('/billing')->assertRedirect(route('login'));
});
