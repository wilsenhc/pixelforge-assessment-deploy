<?php

declare(strict_types=1);

use App\Enums\GenerationStatus;
use App\Jobs\SubmitGenerationJob;
use App\Models\CreditTransaction;
use App\Models\Generation;
use App\Models\User;
use App\Models\WebhookEvent;
use App\Services\Credit\CreditLedger;
use App\Services\Pixelforge\Requests\GetGenerationRequest;
use App\Support\Usd;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Saloon\Http\Faking\MockResponse;
use Saloon\Laravel\Facades\Saloon;

beforeEach(function (): void {
    Cache::flush();
});

function pollUser(string $amount = '10.00'): User
{
    $user = User::factory()->create();
    app(CreditLedger::class)->purchase($user, Usd::fromDecimal($amount));

    return $user->refresh();
}

function pollableGeneration(User $user, array $overrides = []): Generation
{
    return Generation::factory()->forUser($user)->create(array_merge([
        'status' => GenerationStatus::Queued,
        'provider_id' => 'gen_poll_'.Str::random(8),
        'submitted_at' => now()->subMinute(),
    ], $overrides));
}

it('completes a stale generation and charges it exactly once', function (): void {
    $user = pollUser();
    $generation = pollableGeneration($user);
    app(CreditLedger::class)->hold($user, $generation);

    $mock = Saloon::fake([
        GetGenerationRequest::class => MockResponse::make(pixelforgeGenerationBody([
            'id' => $generation->provider_id,
            'status' => 'succeeded',
            'metadata' => ['app_generation_id' => $generation->id],
            'usage' => [
                'input_text_tokens' => 250,
                'input_image_tokens' => 0,
                'output_tokens' => 1100,
                'reasoning_tokens' => 1100,
                'total_tokens' => 2450,
            ],
            'image_url' => 'https://images.pixelforge.test/poll.png',
            'image_url_expires_at' => now()->addDay()->toIso8601ZuluString(),
            'completed_at' => now()->toIso8601ZuluString(),
        ])),
    ]);

    $this->artisan('pixelforge:poll')->assertSuccessful();

    $generation->refresh();

    expect($generation->status)->toBe(GenerationStatus::Succeeded)
        ->and($generation->price_usd)->toBe('0.073750000')
        ->and($user->fresh()->availableBalance()->decimal())->toBe('9.926250000');

    $this->artisan('pixelforge:poll')->assertSuccessful();

    expect(CreditTransaction::query()->where('generation_id', $generation->id)->where('type', 'charge')->count())->toBe(1);

    $mock->assertSentCount(1);
});

it('does not poll a generation submitted less than thirty seconds ago', function (): void {
    $user = pollUser();
    $generation = pollableGeneration($user, ['submitted_at' => now()->subSeconds(5)]);

    $mock = Saloon::fake([]);

    $this->artisan('pixelforge:poll')->assertSuccessful();

    $mock->assertNothingSent();
    expect($generation->fresh()->status)->toBe(GenerationStatus::Queued);
});

it('fails a generation the provider no longer knows and releases its hold', function (): void {
    $user = pollUser();
    $generation = pollableGeneration($user);
    app(CreditLedger::class)->hold($user, $generation);

    Saloon::fake([
        GetGenerationRequest::class => MockResponse::make([
            'error' => ['type' => 'invalid_request_error', 'code' => 'not_found', 'message' => 'Unknown generation.'],
        ], 404),
    ]);

    $this->artisan('pixelforge:poll')->assertSuccessful();

    $generation->refresh();

    expect($generation->status)->toBe(GenerationStatus::Failed)
        ->and($generation->error_code)->toBe('not_found')
        ->and($user->fresh()->availableBalance()->decimal())->toBe('10.000000000');
});

it('re-dispatches a generation stuck before acceptance', function (): void {
    Queue::fake();

    $user = pollUser();
    $generation = Generation::factory()->forUser($user)->create([
        'status' => GenerationStatus::Waiting,
        'provider_id' => null,
        'created_at' => now()->subMinutes(3),
    ]);

    $this->artisan('pixelforge:reap')->assertSuccessful();

    Queue::assertPushed(SubmitGenerationJob::class);
    expect($generation->fresh()->status)->toBe(GenerationStatus::Waiting);
});

it('fails and releases a generation that was never accepted after an hour', function (): void {
    $user = pollUser();
    $generation = Generation::factory()->forUser($user)->create([
        'status' => GenerationStatus::Waiting,
        'provider_id' => null,
        'created_at' => now()->subHours(2),
    ]);
    app(CreditLedger::class)->hold($user, $generation);

    $this->artisan('pixelforge:reap')->assertSuccessful();

    $generation->refresh();

    expect($generation->status)->toBe(GenerationStatus::Failed)
        ->and($generation->error_code)->toBe('submit_expired')
        ->and($user->fresh()->availableBalance()->decimal())->toBe('10.000000000');
});

it('applies a previously unlinked event once its generation exists', function (): void {
    $user = pollUser();
    $generation = pollableGeneration($user, ['submitted_at' => now()->subSeconds(5)]);
    app(CreditLedger::class)->hold($user, $generation);

    WebhookEvent::create([
        'provider_event_id' => 'evt_unlinked',
        'type' => 'generation.succeeded',
        'provider_generation_id' => $generation->provider_id,
        'payload' => [
            'id' => 'evt_unlinked',
            'type' => 'generation.succeeded',
            'data' => ['object' => [
                'id' => $generation->provider_id,
                'object' => 'generation',
                'status' => 'succeeded',
                'prompt' => $generation->prompt,
                'size' => $generation->size,
                'quality' => $generation->quality,
                'reference_images' => [],
                'metadata' => ['app_generation_id' => $generation->id],
                'usage' => [
                    'input_text_tokens' => 250,
                    'input_image_tokens' => 0,
                    'output_tokens' => 1100,
                    'reasoning_tokens' => 1100,
                    'total_tokens' => 2450,
                ],
                'rates' => [
                    'input_text_tokens' => '5.00',
                    'input_image_tokens' => '10.00',
                    'output_tokens' => '40.00',
                    'reasoning_tokens' => '12.50',
                ],
                'completed_at' => now()->toIso8601ZuluString(),
            ]],
        ],
        'apply_result' => 'unlinked',
        'received_at' => now()->subMinutes(5),
    ]);

    Saloon::fake([]);

    $this->artisan('pixelforge:poll')->assertSuccessful();

    $generation->refresh();

    expect($generation->status)->toBe(GenerationStatus::Succeeded)
        ->and($generation->price_usd)->toBe('0.073750000')
        ->and(WebhookEvent::sole()->apply_result)->toBe('succeeded')
        ->and(WebhookEvent::sole()->generation_id)->toBe($generation->id);
});
