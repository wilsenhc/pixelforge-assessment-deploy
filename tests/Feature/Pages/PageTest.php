<?php

declare(strict_types=1);

use App\Enums\GenerationStatus;
use App\Models\Generation;
use App\Models\User;
use App\Services\Credit\CreditLedger;
use App\Support\Usd;
use Inertia\Testing\AssertableInertia as Assert;

function pageUser(string $amount = '10.00'): User
{
    $user = User::factory()->create();
    app(CreditLedger::class)->purchase($user, Usd::fromDecimal($amount));

    return $user->refresh();
}

it('renders the generate page with the balance and options', function (): void {
    $this->actingAs(pageUser('7.50'))
        ->get('/generate')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Generate')
            ->where('balance.available_display', '$7.50')
            ->has('sizes', 3)
            ->has('qualities', 3)
            ->where('defaults.size', '1024x1024')
            ->where('maxReferenceImages', 4));
});

it('quotes the documented example over HTTP', function (): void {
    $this->actingAs(pageUser('10.00'))
        ->postJson('/generations/quote', [
            'prompt' => str_repeat('a', 1000),
            'size' => '1024x1024',
            'quality' => 'medium',
            'reference_images' => [],
        ])
        ->assertOk()
        ->assertJsonPath('quote.price.estimate', '0.073750000')
        ->assertJsonPath('quote.price.max', '0.088050000')
        ->assertJsonPath('balance.affordable', true)
        ->assertJsonPath('quote.markup_basis_points', 2500);
});

it('reports a quote as unaffordable when the balance is too low', function (): void {
    $this->actingAs(pageUser('0.01'))
        ->postJson('/generations/quote', [
            'prompt' => 'A lighthouse in a storm',
            'size' => '1536x1024',
            'quality' => 'high',
        ])
        ->assertOk()
        ->assertJsonPath('balance.affordable', false);
});

it('renders history with only the viewer generations and filters', function (): void {
    $viewer = pageUser();
    $other = pageUser();

    Generation::factory()->forUser($viewer)->count(2)->create();
    Generation::factory()->forUser($viewer)->failed()->create();
    Generation::factory()->forUser($other)->create();

    $this->actingAs($viewer)
        ->get('/generations')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('History')
            ->has('generations.data', 3)
            ->where('filters.status', 'all'));

    $this->actingAs($viewer)
        ->get('/generations?status=failed')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('generations.data', 1)
            ->where('generations.data.0.status', GenerationStatus::Failed->value)
            ->where('generations.data.0.can_retry', true));
});

it('renders the billing page', function (): void {
    $this->actingAs(pageUser('3.00'))
        ->get('/billing')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Billing')
            ->where('balance.available_display', '$3.00')
            ->has('transactions', 1));
});
