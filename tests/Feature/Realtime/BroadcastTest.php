<?php

declare(strict_types=1);

use App\Enums\GenerationStatus;
use App\Events\GenerationUpdated;
use App\Models\Generation;
use App\Models\User;
use App\Services\Credit\CreditLedger;
use App\Support\Usd;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;

beforeEach(function (): void {
    config(['pixelforge.webhook_secret' => 'whsec_test']);
    Cache::flush();
});

it('broadcasts on the private channel of the owner', function (): void {
    $user = User::factory()->create();
    $generation = Generation::factory()->forUser($user)->create();

    $event = new GenerationUpdated($generation);

    expect($event->broadcastOn()->name)->toBe('private-user.'.$user->id)
        ->and($event->broadcastAs())->toBe('generation.updated')
        ->and($event->broadcastWith())->toHaveKeys(['id', 'status', 'price', 'quote']);
});

it('dispatches the live update when a webhook advances a generation', function (): void {
    Event::fake([GenerationUpdated::class]);

    $user = User::factory()->create();
    app(CreditLedger::class)->purchase($user, Usd::fromDecimal('10.00'));

    $generation = Generation::factory()->forUser($user)->create([
        'status' => GenerationStatus::Queued,
        'provider_id' => 'gen_broadcast',
    ]);
    app(CreditLedger::class)->hold($user, $generation);

    $payload = [
        'id' => 'evt_'.Str::random(20),
        'object' => 'event',
        'type' => 'generation.processing',
        'created_at' => now()->toIso8601ZuluString(),
        'data' => ['object' => pixelforgeGenerationBody([
            'id' => 'gen_broadcast',
            'status' => 'processing',
            'metadata' => ['app_generation_id' => $generation->id],
            'started_at' => now()->toIso8601ZuluString(),
        ])],
    ];

    $body = json_encode($payload, JSON_THROW_ON_ERROR);
    $timestamp = time();
    $signature = hash_hmac('sha256', $timestamp.'.'.$body, 'whsec_test');

    $this->call('POST', '/webhooks/pixelforge', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_PIXELFORGE_SIGNATURE' => "t={$timestamp},v1={$signature}",
        'HTTP_PIXELFORGE_EVENT_TYPE' => $payload['type'],
    ], $body)->assertOk();

    Event::assertDispatched(GenerationUpdated::class);
});
