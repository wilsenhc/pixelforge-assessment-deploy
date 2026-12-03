<?php

declare(strict_types=1);

use App\Enums\GenerationStatus;
use App\Models\CreditTransaction;
use App\Models\Generation;
use App\Models\User;
use App\Models\WebhookEvent;
use App\Services\Credit\CreditLedger;
use App\Support\Usd;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

beforeEach(function (): void {
    config(['pixelforge.webhook_secret' => 'whsec_test']);
    Cache::flush();
});

function pixelforgeSignedHeaders(string $body, string $eventId, string $type, ?int $timestamp = null, ?string $secret = null, int $attempt = 1): array
{
    $timestamp ??= time();
    $secret ??= 'whsec_test';
    $signature = hash_hmac('sha256', $timestamp.'.'.$body, $secret);

    return [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_PIXELFORGE_EVENT_ID' => $eventId,
        'HTTP_PIXELFORGE_EVENT_TYPE' => $type,
        'HTTP_PIXELFORGE_DELIVERY_ATTEMPT' => (string) $attempt,
        'HTTP_PIXELFORGE_SIGNATURE' => "t={$timestamp},v1={$signature}",
    ];
}

function pixelforgeEventPayload(string $type, array $object, ?string $eventId = null): array
{
    return [
        'id' => $eventId ?? 'evt_'.Str::random(20),
        'object' => 'event',
        'type' => $type,
        'created_at' => now()->toIso8601ZuluString(),
        'data' => ['object' => $object],
    ];
}

function pixelforgeWebhookObject(Generation $generation, string $status, array $overrides = []): array
{
    return pixelforgeGenerationBody(array_merge([
        'id' => $generation->provider_id,
        'status' => $status,
        'prompt' => $generation->prompt,
        'size' => $generation->size,
        'quality' => $generation->quality,
        'metadata' => [
            'app_generation_id' => $generation->id,
            'user_id' => (string) $generation->user_id,
        ],
    ], $overrides));
}

function pixelforgeCompletedUsage(): array
{
    return [
        'input_text_tokens' => 250,
        'input_image_tokens' => 0,
        'output_tokens' => 1100,
        'reasoning_tokens' => 1100,
        'total_tokens' => 2450,
    ];
}

function pixelforgeFundedUser(string $amount = '10.00'): User
{
    $user = User::factory()->create();
    app(CreditLedger::class)->purchase($user, Usd::fromDecimal($amount));

    return $user->refresh();
}

it('applies a succeeded event and charges the exact frozen-rate price once', function (): void {
    $user = pixelforgeFundedUser();

    $generation = Generation::factory()->forUser($user)->create([
        'status' => GenerationStatus::Queued,
        'provider_id' => 'gen_abc',
    ]);

    app(CreditLedger::class)->hold($user, $generation);

    $object = pixelforgeWebhookObject($generation, 'succeeded', [
        'usage' => pixelforgeCompletedUsage(),
        'image_url' => 'https://images.pixelforge.test/abc.png',
        'image_url_expires_at' => now()->addDay()->toIso8601ZuluString(),
        'completed_at' => now()->toIso8601ZuluString(),
    ]);

    $payload = pixelforgeEventPayload('generation.succeeded', $object);
    $body = json_encode($payload, JSON_THROW_ON_ERROR);

    $this->call('POST', '/webhooks/pixelforge', [], [], [], pixelforgeSignedHeaders($body, $payload['id'], $payload['type']), $body)
        ->assertOk()
        ->assertJson(['received' => true, 'result' => 'succeeded']);

    $generation->refresh();

    expect($generation->status)->toBe(GenerationStatus::Succeeded)
        ->and($generation->provider_cost_usd)->toBe('0.059000000')
        ->and($generation->price_usd)->toBe('0.073750000')
        ->and($generation->charged_at)->not->toBeNull()
        ->and($generation->image_url)->toBe('https://images.pixelforge.test/abc.png')
        ->and(CreditTransaction::query()->where('generation_id', $generation->id)->where('type', 'charge')->count())->toBe(1)
        ->and(CreditTransaction::query()->where('generation_id', $generation->id)->where('type', 'hold_release')->count())->toBe(1)
        ->and($user->fresh()->availableBalance()->decimal())->toBe(Usd::fromDecimal('10.00')->minus(Usd::fromDecimal('0.073750000'))->decimal());
});

it('treats a duplicate delivery as a no-op', function (): void {
    $user = pixelforgeFundedUser();
    $generation = Generation::factory()->forUser($user)->create([
        'status' => GenerationStatus::Queued,
        'provider_id' => 'gen_abc',
    ]);

    app(CreditLedger::class)->hold($user, $generation);

    $payload = pixelforgeEventPayload('generation.succeeded', pixelforgeWebhookObject($generation, 'succeeded', [
        'usage' => pixelforgeCompletedUsage(),
        'completed_at' => now()->toIso8601ZuluString(),
    ]), 'evt_same');

    $body = json_encode($payload, JSON_THROW_ON_ERROR);
    $headers = pixelforgeSignedHeaders($body, $payload['id'], $payload['type']);

    $this->call('POST', '/webhooks/pixelforge', [], [], [], $headers, $body)->assertOk();
    $this->call('POST', '/webhooks/pixelforge', [], [], [], $headers, $body)
        ->assertOk()
        ->assertJson(['duplicate' => true]);

    expect(WebhookEvent::query()->count())->toBe(1)
        ->and(CreditTransaction::query()->where('generation_id', $generation->id)->where('type', 'charge')->count())->toBe(1)
        ->and($generation->fresh()->price_usd)->toBe('0.073750000');
});

it('rejects a bad signature before touching anything', function (): void {
    $payload = pixelforgeEventPayload('generation.succeeded', ['id' => 'gen_abc', 'status' => 'succeeded']);
    $body = json_encode($payload, JSON_THROW_ON_ERROR);

    $headers = pixelforgeSignedHeaders($body, $payload['id'], $payload['type'], secret: 'wrong_secret');

    $this->call('POST', '/webhooks/pixelforge', [], [], [], $headers, $body)
        ->assertUnauthorized();

    expect(WebhookEvent::query()->count())->toBe(0);
});

it('rejects a stale signature timestamp', function (): void {
    $payload = pixelforgeEventPayload('generation.succeeded', ['id' => 'gen_abc', 'status' => 'succeeded']);
    $body = json_encode($payload, JSON_THROW_ON_ERROR);

    $headers = pixelforgeSignedHeaders($body, $payload['id'], $payload['type'], timestamp: time() - 3600);

    $this->call('POST', '/webhooks/pixelforge', [], [], [], $headers, $body)
        ->assertUnauthorized();

    expect(WebhookEvent::query()->count())->toBe(0);
});

it('never regresses a terminal generation', function (): void {
    $user = pixelforgeFundedUser();
    $generation = Generation::factory()->forUser($user)->create([
        'status' => GenerationStatus::Queued,
        'provider_id' => 'gen_abc',
    ]);

    app(CreditLedger::class)->hold($user, $generation);

    $succeeded = pixelforgeEventPayload('generation.succeeded', pixelforgeWebhookObject($generation, 'succeeded', [
        'usage' => pixelforgeCompletedUsage(),
        'completed_at' => now()->toIso8601ZuluString(),
    ]));

    $succeededBody = json_encode($succeeded, JSON_THROW_ON_ERROR);
    $this->call('POST', '/webhooks/pixelforge', [], [], [], pixelforgeSignedHeaders($succeededBody, $succeeded['id'], $succeeded['type']), $succeededBody)
        ->assertOk();

    $processing = pixelforgeEventPayload('generation.processing', pixelforgeWebhookObject($generation, 'processing'));
    $processingBody = json_encode($processing, JSON_THROW_ON_ERROR);

    $this->call('POST', '/webhooks/pixelforge', [], [], [], pixelforgeSignedHeaders($processingBody, $processing['id'], $processing['type']), $processingBody)
        ->assertOk()
        ->assertJson(['result' => 'stale']);

    $failed = pixelforgeEventPayload('generation.failed', pixelforgeWebhookObject($generation, 'failed', [
        'error' => ['code' => 'generation_failed', 'message' => 'late failure'],
    ]));
    $failedBody = json_encode($failed, JSON_THROW_ON_ERROR);

    $this->call('POST', '/webhooks/pixelforge', [], [], [], pixelforgeSignedHeaders($failedBody, $failed['id'], $failed['type']), $failedBody)
        ->assertOk()
        ->assertJson(['result' => 'stale']);

    expect($generation->fresh()->status)->toBe(GenerationStatus::Succeeded)
        ->and(CreditTransaction::query()->where('generation_id', $generation->id)->where('type', 'charge')->count())->toBe(1);
});

it('releases the hold and charges nothing when a generation fails', function (): void {
    $user = pixelforgeFundedUser();
    $generation = Generation::factory()->forUser($user)->create([
        'status' => GenerationStatus::Processing,
        'provider_id' => 'gen_abc',
        'started_at' => now()->subSeconds(10),
    ]);

    app(CreditLedger::class)->hold($user, $generation);

    $payload = pixelforgeEventPayload('generation.failed', pixelforgeWebhookObject($generation, 'failed', [
        'error' => ['code' => 'generation_failed', 'message' => 'The model could not produce an image.'],
        'completed_at' => now()->toIso8601ZuluString(),
    ]));

    $body = json_encode($payload, JSON_THROW_ON_ERROR);

    $this->call('POST', '/webhooks/pixelforge', [], [], [], pixelforgeSignedHeaders($body, $payload['id'], $payload['type']), $body)
        ->assertOk()
        ->assertJson(['result' => 'failed']);

    $generation->refresh();

    expect($generation->status)->toBe(GenerationStatus::Failed)
        ->and($generation->error_code)->toBe('generation_failed')
        ->and($generation->price_usd)->toBeNull()
        ->and($user->fresh()->availableBalance()->decimal())->toBe('10.000000000')
        ->and(CreditTransaction::query()->where('generation_id', $generation->id)->where('type', 'charge')->count())->toBe(0);
});

it('applies an event that arrives before the create response', function (): void {
    $user = pixelforgeFundedUser();
    $generation = Generation::factory()->forUser($user)->create([
        'status' => GenerationStatus::Waiting,
        'provider_id' => null,
    ]);

    app(CreditLedger::class)->hold($user, $generation);

    $payload = pixelforgeEventPayload('generation.succeeded', pixelforgeWebhookObject($generation, 'succeeded', [
        'id' => 'gen_early',
        'usage' => pixelforgeCompletedUsage(),
        'completed_at' => now()->toIso8601ZuluString(),
    ]));

    $body = json_encode($payload, JSON_THROW_ON_ERROR);

    $this->call('POST', '/webhooks/pixelforge', [], [], [], pixelforgeSignedHeaders($body, $payload['id'], $payload['type']), $body)
        ->assertOk()
        ->assertJson(['result' => 'succeeded']);

    $generation->refresh();

    expect($generation->provider_id)->toBe('gen_early')
        ->and($generation->status)->toBe(GenerationStatus::Succeeded)
        ->and($generation->price_usd)->toBe('0.073750000')
        ->and($user->fresh()->availableBalance()->decimal())
        ->toBe(Usd::fromDecimal('10.00')->minus(Usd::fromDecimal('0.073750000'))->decimal());
});

it('stores an event for an unknown generation as unlinked', function (): void {
    $payload = pixelforgeEventPayload('generation.succeeded', [
        'id' => 'gen_orphan',
        'object' => 'generation',
        'status' => 'succeeded',
        'prompt' => 'orphan',
        'size' => '1024x1024',
        'quality' => 'medium',
        'reference_images' => [],
        'metadata' => ['app_generation_id' => (string) Str::uuid()],
        'usage' => pixelforgeCompletedUsage(),
        'rates' => ['input_text_tokens' => '5.00', 'input_image_tokens' => '10.00', 'output_tokens' => '40.00', 'reasoning_tokens' => '12.50'],
        'completed_at' => now()->toIso8601ZuluString(),
    ]);

    $body = json_encode($payload, JSON_THROW_ON_ERROR);

    $this->call('POST', '/webhooks/pixelforge', [], [], [], pixelforgeSignedHeaders($body, $payload['id'], $payload['type']), $body)
        ->assertOk()
        ->assertJson(['result' => 'unlinked']);

    expect(WebhookEvent::sole()->apply_result)->toBe('unlinked')
        ->and(WebhookEvent::sole()->generation_id)->toBeNull();
});

it('acknowledges a ping without touching a generation', function (): void {
    $payload = pixelforgeEventPayload('ping', []);
    $body = json_encode($payload, JSON_THROW_ON_ERROR);

    $this->call('POST', '/webhooks/pixelforge', [], [], [], pixelforgeSignedHeaders($body, $payload['id'], $payload['type']), $body)
        ->assertOk()
        ->assertJson(['result' => 'ping']);

    expect(WebhookEvent::sole()->apply_result)->toBe('ping')
        ->and(Generation::query()->count())->toBe(0);
});

it('rolls back the event row when applying it fails', function (): void {
    $user = pixelforgeFundedUser();
    $generation = Generation::factory()->forUser($user)->create([
        'status' => GenerationStatus::Queued,
        'provider_id' => 'gen_abc',
    ]);

    $payload = pixelforgeEventPayload('generation.succeeded', pixelforgeWebhookObject($generation, 'succeeded', [
        'usage' => 'not-a-usage-object',
        'completed_at' => now()->toIso8601ZuluString(),
    ]));

    $body = json_encode($payload, JSON_THROW_ON_ERROR);

    $this->call('POST', '/webhooks/pixelforge', [], [], [], pixelforgeSignedHeaders($body, $payload['id'], $payload['type']), $body)
        ->assertStatus(500);

    expect(WebhookEvent::query()->count())->toBe(0)
        ->and($generation->fresh()->status)->toBe(GenerationStatus::Queued);
});
