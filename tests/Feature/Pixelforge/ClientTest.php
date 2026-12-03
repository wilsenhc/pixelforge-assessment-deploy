<?php

declare(strict_types=1);

use App\Services\Pixelforge\Data\GenerationData;
use App\Services\Pixelforge\Data\PricingData;
use App\Services\Pixelforge\Data\UsageReportData;
use App\Services\Pixelforge\Exceptions\PixelforgeException;
use App\Services\Pixelforge\PixelforgeConnector;
use App\Services\Pixelforge\Requests\CreateGenerationRequest;
use App\Services\Pixelforge\Requests\GetGenerationRequest;
use App\Services\Pixelforge\Requests\GetPricingRequest;
use App\Services\Pixelforge\Requests\GetUsageRequest;
use Illuminate\Support\Facades\Cache;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\Request;
use Saloon\Laravel\Facades\Saloon;

beforeEach(function (): void {
    Cache::flush();
});

it('sends the create contract and maps the response to a DTO', function (): void {
    $mock = Saloon::fake([
        CreateGenerationRequest::class => MockResponse::make(pixelforgeGenerationBody(), 202),
    ]);

    $connector = new PixelforgeConnector('test-key');

    $response = $connector->send(new CreateGenerationRequest(
        idempotencyKey: 'generation-uuid',
        prompt: 'a cat',
        size: '1024x1024',
        quality: 'medium',
        referenceImages: ['https://example.test/ref.png'],
        metadata: ['app_generation_id' => 'generation-uuid', 'user_id' => '1'],
    ));

    /** @var GenerationData $dto */
    $dto = $response->dto();

    expect($dto)->toBeInstanceOf(GenerationData::class)
        ->and($dto->id)->toBe('gen_test123')
        ->and($dto->status)->toBe('queued')
        ->and($dto->rates?->inputTextTokens)->toBe('5.00');

    $pending = $mock->getLastPendingRequest();

    expect($pending)->not->toBeNull()
        ->and($pending?->getUrl())->toBe('https://pixelforge.promptedit.dev/v1/generations')
        ->and($pending?->headers()->get('Idempotency-Key'))->toBe('generation-uuid')
        ->and($pending?->headers()->get('Authorization'))->toBe('Bearer test-key')
        ->and($pending?->body()?->all())->toBe([
            'prompt' => 'a cat',
            'size' => '1024x1024',
            'quality' => 'medium',
            'reference_images' => ['https://example.test/ref.png'],
            'metadata' => ['app_generation_id' => 'generation-uuid', 'user_id' => '1'],
        ]);
});

it('maps every provider error field', function (): void {
    Saloon::fake([
        CreateGenerationRequest::class => MockResponse::make([
            'error' => [
                'type' => 'invalid_request_error',
                'code' => 'validation_failed',
                'message' => 'The size field is invalid.',
                'param' => 'size',
                'errors' => ['size' => ['The size field is invalid.']],
            ],
        ], 422),
    ]);

    $connector = new PixelforgeConnector('test-key');

    expect(fn () => $connector->send(new CreateGenerationRequest(
        idempotencyKey: 'x',
        prompt: 'a cat',
        size: 'nope',
        quality: 'medium',
        referenceImages: [],
        metadata: [],
    )))->toThrow(function (PixelforgeException $exception): void {
        expect($exception->providerCode)->toBe('validation_failed')
            ->and($exception->providerType)->toBe('invalid_request_error')
            ->and($exception->param)->toBe('size')
            ->and($exception->errors)->toBe(['size' => ['The size field is invalid.']])
            ->and($exception->httpStatus)->toBe(422)
            ->and($exception->isTransient())->toBeFalse();
    });
});

it('treats concurrency, rate and overload failures as transient', function (string $code, int $status, ?string $retryAfter, bool $transient): void {
    $headers = $retryAfter === null ? [] : ['Retry-After' => $retryAfter];

    Saloon::fake([
        CreateGenerationRequest::class => MockResponse::make([
            'error' => ['type' => 'rate_limit_error', 'code' => $code, 'message' => 'Slow down.'],
        ], $status, $headers),
    ]);

    $connector = new PixelforgeConnector('test-key');

    expect(fn () => $connector->send(new CreateGenerationRequest(
        idempotencyKey: 'x',
        prompt: 'a cat',
        size: '1024x1024',
        quality: 'medium',
        referenceImages: [],
        metadata: [],
    )))->toThrow(function (PixelforgeException $exception) use ($code, $retryAfter, $transient): void {
        expect($exception->providerCode)->toBe($code)
            ->and($exception->retryAfterSeconds)->toBe($retryAfter === null ? null : (int) $retryAfter)
            ->and($exception->isTransient())->toBe($transient);
    });
})->with([
    ['concurrency_limit_exceeded', 429, '5', true],
    ['rate_limit_exceeded', 429, '23', true],
    ['daily_limit_exceeded', 429, null, false],
    ['overloaded', 503, '2', true],
    ['content_policy_violation', 400, null, false],
    ['idempotency_key_reused', 409, null, false],
]);

it('fetches and caches pricing', function (): void {
    $mock = Saloon::fake([
        GetPricingRequest::class => MockResponse::make(pixelforgePricingBody()),
    ]);

    $connector = new PixelforgeConnector('test-key');

    /** @var PricingData $first */
    $first = $connector->send(new GetPricingRequest)->dto();
    /** @var PricingData $second */
    $second = $connector->send(new GetPricingRequest)->dto();

    expect($first->toRates()->textPerMillion)->toBe('5.00')
        ->and($first->toTokenRules()['text_token_variance_basis_points'])->toBe(1500)
        ->and($first->toTokenRules()['output']['high']['1024x1536'])->toBe(6450)
        ->and($second->object)->toBe('pricing');

    $mock->assertSentCount(1);
});

it('fetches a generation by provider id', function (): void {
    $mock = Saloon::fake([
        GetGenerationRequest::class => MockResponse::make(pixelforgeGenerationBody([
            'status' => 'succeeded',
            'usage' => [
                'input_text_tokens' => 250,
                'input_image_tokens' => 1530,
                'output_tokens' => 1100,
                'reasoning_tokens' => 3184,
                'total_tokens' => 6064,
            ],
            'image_url' => 'https://images.pixelforge.test/abc.png',
            'image_url_expires_at' => '2026-11-05T14:03:29Z',
            'completed_at' => '2026-11-04T14:03:29Z',
        ])),
    ]);

    /** @var GenerationData $dto */
    $dto = (new PixelforgeConnector('test-key'))->send(new GetGenerationRequest('gen_test123'))->dto();

    expect($dto->status)->toBe('succeeded')
        ->and($dto->usage?->totalTokens)->toBe(6064)
        ->and($dto->imageUrlExpiresAt?->toIso8601ZuluString())->toBe('2026-11-05T14:03:29Z');

    $mock->assertSent(fn (Request $request): bool => $request instanceof GetGenerationRequest);

    expect($mock->getLastPendingRequest()?->getUrl())
        ->toBe('https://pixelforge.promptedit.dev/v1/generations/gen_test123');
});

it('maps a 404 to a not-found exception', function (): void {
    Saloon::fake([
        GetGenerationRequest::class => MockResponse::make([
            'error' => ['type' => 'invalid_request_error', 'code' => 'not_found', 'message' => 'No such generation.'],
        ], 404),
    ]);

    expect(fn () => (new PixelforgeConnector('test-key'))->send(new GetGenerationRequest('gen_missing')))
        ->toThrow(fn (PixelforgeException $exception) => expect($exception->providerCode)->toBe('not_found'));
});

it('maps the usage report with per-day costs', function (): void {
    Saloon::fake([
        GetUsageRequest::class => MockResponse::make([
            'object' => 'usage',
            'start_date' => '2026-11-01',
            'end_date' => '2026-11-02',
            'data' => [[
                'date' => '2026-11-01',
                'generations' => 3,
                'input_text_tokens' => 41,
                'input_image_tokens' => 0,
                'output_tokens' => 3300,
                'reasoning_tokens' => 2950,
                'cost_usd' => '0.169080000',
            ]],
            'total' => [
                'generations' => 3,
                'input_text_tokens' => 41,
                'input_image_tokens' => 0,
                'output_tokens' => 3300,
                'reasoning_tokens' => 2950,
                'cost_usd' => '0.169080000',
            ],
        ]),
    ]);

    /** @var UsageReportData $report */
    $report = (new PixelforgeConnector('test-key'))->send(new GetUsageRequest('2026-11-01', '2026-11-02'))->dto();

    expect($report->days())->toHaveCount(1)
        ->and($report->days()[0]->cost()->decimal())->toBe('0.169080000')
        ->and($report->days()[0]->totalTokens())->toBe(6291)
        ->and($report->total->cost()->decimal())->toBe('0.169080000');
});
