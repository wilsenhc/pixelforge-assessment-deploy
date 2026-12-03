<?php

declare(strict_types=1);

use App\Enums\GenerationStatus;
use App\Jobs\SubmitGenerationJob;
use App\Models\CreditTransaction;
use App\Models\Generation;
use App\Models\User;
use App\Services\Credit\CreditLedger;
use App\Services\Pixelforge\Requests\CreateGenerationRequest;
use App\Support\Usd;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Saloon\Http\Faking\MockResponse;
use Saloon\Laravel\Facades\Saloon;

beforeEach(function (): void {
    Cache::flush();
});

function fundedUser(string $amount = '10.00'): User
{
    $user = User::factory()->create();

    app(CreditLedger::class)->purchase($user, Usd::fromDecimal($amount));

    return $user->refresh();
}

function generationPayload(array $overrides = []): array
{
    return array_merge([
        'prompt' => 'A lighthouse in a storm',
        'size' => '1024x1024',
        'quality' => 'medium',
        'reference_images' => [],
    ], $overrides);
}

it('rejects invalid input without creating or submitting anything', function (): void {
    $mock = Saloon::fake([
        CreateGenerationRequest::class => MockResponse::make(pixelforgeGenerationBody(), 202),
    ]);

    $user = fundedUser();

    $this->actingAs($user)
        ->post('/generations', [
            'prompt' => '',
            'size' => 'nope',
            'quality' => 'ultra',
            'reference_images' => ['not-a-url'],
        ])
        ->assertSessionHasErrors(['prompt', 'size', 'quality', 'reference_images.0']);

    expect(Generation::count())->toBe(0);
    $mock->assertNothingSent();
});

it('holds the upper bound and submits inline', function (): void {
    Saloon::fake([
        CreateGenerationRequest::class => MockResponse::make(pixelforgeGenerationBody([
            'metadata' => [],
        ]), 202),
    ]);

    $user = fundedUser();

    $this->actingAs($user)
        ->post('/generations', generationPayload())
        ->assertRedirect(route('generations.index'))
        ->assertSessionHasNoErrors();

    $generation = Generation::sole();

    expect($generation->status)->toBe(GenerationStatus::Queued)
        ->and($generation->provider_id)->toBe('gen_test123')
        ->and($generation->rates)->not->toBeNull()
        ->and($generation->submitted_at)->not->toBeNull()
        ->and($generation->held()->decimal())->toBe($generation->quote_max_price_usd)
        ->and($generation->quote_max_price_usd)->not->toBe('0.000000000');

    $hold = CreditTransaction::query()
        ->where('generation_id', $generation->id)
        ->where('type', 'hold')
        ->sole();

    expect($hold->amount()->decimal())->toBe($generation->quotedMaxPrice()->negate()->decimal())
        ->and($user->fresh()->availableBalance()->decimal())
        ->toBe(Usd::fromDecimal('10.00')->minus($generation->quotedMaxPrice())->decimal());
});

it('blocks a submission the balance cannot cover', function (): void {
    $mock = Saloon::fake([
        CreateGenerationRequest::class => MockResponse::make(pixelforgeGenerationBody(), 202),
    ]);

    $user = fundedUser('0.001');

    $this->actingAs($user)
        ->post('/generations', generationPayload())
        ->assertSessionHasErrors('prompt');

    expect(Generation::count())->toBe(0)
        ->and($user->fresh()->availableBalance()->decimal())->toBe('0.001000000');

    $mock->assertNothingSent();
});

it('keeps the generation waiting and retries when the provider is at capacity', function (): void {
    Queue::fake();

    Saloon::fake([
        CreateGenerationRequest::class => MockResponse::make([
            'error' => [
                'type' => 'rate_limit_error',
                'code' => 'concurrency_limit_exceeded',
                'message' => 'Too many concurrent generations.',
            ],
        ], 429, ['Retry-After' => '5']),
    ]);

    $user = fundedUser();

    $this->actingAs($user)
        ->post('/generations', generationPayload())
        ->assertRedirect(route('generations.index'));

    $generation = Generation::sole();

    expect($generation->status)->toBe(GenerationStatus::Waiting)
        ->and($generation->provider_id)->toBeNull()
        ->and($generation->held()->isZero())->toBeFalse();

    Queue::assertPushed(SubmitGenerationJob::class);
});

it('fails terminally and releases the hold when the prompt is rejected', function (): void {
    Saloon::fake([
        CreateGenerationRequest::class => MockResponse::make([
            'error' => [
                'type' => 'invalid_request_error',
                'code' => 'content_policy_violation',
                'message' => 'The prompt was blocked.',
            ],
        ], 400),
    ]);

    $user = fundedUser();

    $this->actingAs($user)->post('/generations', generationPayload());

    $generation = Generation::sole();

    expect($generation->status)->toBe(GenerationStatus::Failed)
        ->and($generation->error_code)->toBe('content_policy_violation')
        ->and($generation->error_message)->toContain('Nothing was charged')
        ->and($generation->price_usd)->toBeNull()
        ->and($user->fresh()->availableBalance()->decimal())->toBe('10.000000000')
        ->and(CreditTransaction::query()
            ->where('generation_id', $generation->id)
            ->where('type', 'hold_release')->count())->toBe(1);
});

it('fails terminally on the daily limit and does not retry', function (): void {
    Queue::fake();

    Saloon::fake([
        CreateGenerationRequest::class => MockResponse::make([
            'error' => [
                'type' => 'rate_limit_error',
                'code' => 'daily_limit_exceeded',
                'message' => 'Daily limit reached.',
            ],
        ], 429),
    ]);

    $user = fundedUser();

    $this->actingAs($user)->post('/generations', generationPayload());

    $generation = Generation::sole();

    expect($generation->status)->toBe(GenerationStatus::Failed)
        ->and($generation->error_code)->toBe('daily_limit_exceeded')
        ->and($user->fresh()->availableBalance()->decimal())->toBe('10.000000000');

    Queue::assertNotPushed(SubmitGenerationJob::class);
});

it('queues a retry when the provider is overloaded', function (): void {
    Queue::fake();

    Saloon::fake([
        CreateGenerationRequest::class => MockResponse::make([
            'error' => ['type' => 'api_error', 'code' => 'overloaded', 'message' => 'Overloaded.'],
        ], 503, ['Retry-After' => '2']),
    ]);

    $user = fundedUser();

    $this->actingAs($user)->post('/generations', generationPayload());

    expect(Generation::sole()->status)->toBe(GenerationStatus::Waiting);

    Queue::assertPushed(SubmitGenerationJob::class);
});

it('records a provider status of processing from the create response', function (): void {
    Saloon::fake([
        CreateGenerationRequest::class => MockResponse::make(pixelforgeGenerationBody([
            'status' => 'processing',
            'started_at' => '2026-11-04T14:03:12Z',
        ]), 202),
    ]);

    $user = fundedUser();

    $this->actingAs($user)->post('/generations', generationPayload());

    expect(Generation::sole()->status)->toBe(GenerationStatus::Processing);
});

it('retries a failed generation as a new linked attempt', function (): void {
    Saloon::fake([
        CreateGenerationRequest::class => MockResponse::make(pixelforgeGenerationBody([
            'id' => 'gen_retry',
        ]), 202),
    ]);

    $user = fundedUser();

    $original = Generation::factory()->failed()->forUser($user)->create([
        'prompt' => 'A lighthouse in a storm',
        'size' => '1024x1024',
        'quality' => 'medium',
        'reference_images' => [],
        'attempt' => 1,
    ]);

    $this->actingAs($user)
        ->post("/generations/{$original->id}/retry")
        ->assertRedirect(route('generations.index'));

    $retry = Generation::query()->whereKeyNot($original->id)->sole();

    expect($retry->retry_of)->toBe($original->id)
        ->and($retry->attempt)->toBe(2)
        ->and($retry->status)->toBe(GenerationStatus::Queued)
        ->and($retry->provider_id)->toBe('gen_retry')
        ->and($original->fresh()->status)->toBe(GenerationStatus::Failed);
});

it('does not let a user retry somebody else generation', function (): void {
    $owner = fundedUser();
    $other = fundedUser();

    $generation = Generation::factory()->failed()->forUser($owner)->create();

    $this->actingAs($other)
        ->post("/generations/{$generation->id}/retry")
        ->assertForbidden();
});

it('never lets the client tamper with the quoted price', function (): void {
    Saloon::fake([
        CreateGenerationRequest::class => MockResponse::make(pixelforgeGenerationBody(), 202),
    ]);

    $user = fundedUser();

    $this->actingAs($user)->post('/generations', generationPayload([
        'quote_max_price_usd' => '0.000000001',
        'held_usd' => '0.000000001',
    ]));

    $generation = Generation::sole();

    expect($generation->quote_max_price_usd)->not->toBe('0.000000001')
        ->and($generation->held()->decimal())->toBe($generation->quote_max_price_usd);
});

it('explains an invalid api key without charging anyone', function (): void {
    Saloon::fake([
        CreateGenerationRequest::class => MockResponse::make([
            'error' => ['type' => 'authentication_error', 'code' => 'invalid_api_key', 'message' => 'Invalid key.'],
        ], 401),
    ]);

    $user = fundedUser();

    $this->actingAs($user)->post('/generations', generationPayload());

    $generation = Generation::sole();

    expect($generation->status)->toBe(GenerationStatus::Failed)
        ->and($generation->error_message)->toContain('PIXELFORGE_API_KEY')
        ->and($user->fresh()->availableBalance()->decimal())->toBe('10.000000000');
});
