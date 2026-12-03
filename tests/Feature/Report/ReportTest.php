<?php

declare(strict_types=1);

use App\Enums\GenerationStatus;
use App\Models\Generation;
use App\Models\User;
use App\Services\Pixelforge\Requests\GetUsageRequest;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;
use Saloon\Http\Faking\MockResponse;
use Saloon\Laravel\Facades\Saloon;

function reportDay(string $date, string $providerCost, string $price): CarbonImmutable
{
    return CarbonImmutable::parse($date.' 23:30:00', 'UTC');
}

beforeEach(function (): void {
    $this->admin = User::factory()->admin()->create();
    $this->alice = User::factory()->create(['name' => 'Alice']);
    $this->bob = User::factory()->create(['name' => 'Bob']);

    Generation::factory()->forUser($this->alice)->create([
        'status' => GenerationStatus::Succeeded,
        'provider_cost_usd' => '0.059000000',
        'price_usd' => '0.073750000',
        'completed_at' => reportDay('2026-11-01', '0.059000000', '0.073750000'),
        'charged_at' => reportDay('2026-11-01', '0.059000000', '0.073750000'),
    ]);

    Generation::factory()->forUser($this->bob)->create([
        'status' => GenerationStatus::Succeeded,
        'provider_cost_usd' => '0.100000000',
        'price_usd' => '0.125000000',
        'completed_at' => reportDay('2026-11-02', '0.100000000', '0.125000000'),
        'charged_at' => reportDay('2026-11-02', '0.100000000', '0.125000000'),
    ]);
});

it('shows spend and profit per day and per user', function (): void {
    Saloon::fake([
        GetUsageRequest::class => MockResponse::make(pixelforgeUsageBody([
            'start_date' => '2026-11-01',
            'end_date' => '2026-11-02',
            'total' => [
                'generations' => 2,
                'input_text_tokens' => 0,
                'input_image_tokens' => 0,
                'output_tokens' => 0,
                'reasoning_tokens' => 0,
                'cost_usd' => '0.159000000',
            ],
        ])),
    ]);

    $this->actingAs($this->admin)
        ->get('/admin/report?start=2026-11-01&end=2026-11-02')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Report')
            ->where('report.summary.charged', '0.198750000')
            ->where('report.summary.provider_cost', '0.159000000')
            ->where('report.summary.profit', '0.039750000')
            ->has('report.days', 2)
            ->has('report.users', 2)
            ->where('report.days.0.date', '2026-11-01')
            ->where('report.users.0.user_name', 'Alice'));
});

it('reconciles our provider cost against the provider usage report', function (): void {
    Saloon::fake([
        GetUsageRequest::class => MockResponse::make(pixelforgeUsageBody([
            'start_date' => '2026-11-01',
            'end_date' => '2026-11-02',
            'data' => [
                [
                    'date' => '2026-11-01',
                    'generations' => 1,
                    'input_text_tokens' => 0,
                    'input_image_tokens' => 0,
                    'output_tokens' => 0,
                    'reasoning_tokens' => 0,
                    'cost_usd' => '0.059000000',
                ],
                [
                    'date' => '2026-11-02',
                    'generations' => 1,
                    'input_text_tokens' => 0,
                    'input_image_tokens' => 0,
                    'output_tokens' => 0,
                    'reasoning_tokens' => 0,
                    'cost_usd' => '0.100000000',
                ],
            ],
            'total' => [
                'generations' => 2,
                'input_text_tokens' => 0,
                'input_image_tokens' => 0,
                'output_tokens' => 0,
                'reasoning_tokens' => 0,
                'cost_usd' => '0.159000000',
            ],
        ])),
    ]);

    $this->actingAs($this->admin)
        ->get('/admin/report?start=2026-11-01&end=2026-11-02')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('report.reconciliation.ours', '0.159000000')
            ->where('report.reconciliation.provider', '0.159000000')
            ->where('report.reconciliation.delta', '0.000000000')
            ->where('report.reconciliation.balanced', true)
            ->has('report.reconciliation.days', 2));
});

it('shows the delta when the provider disagrees', function (): void {
    Saloon::fake([
        GetUsageRequest::class => MockResponse::make(pixelforgeUsageBody([
            'start_date' => '2026-11-01',
            'end_date' => '2026-11-02',
            'total' => [
                'generations' => 1,
                'input_text_tokens' => 0,
                'input_image_tokens' => 0,
                'output_tokens' => 0,
                'reasoning_tokens' => 0,
                'cost_usd' => '0.160000000',
            ],
        ])),
    ]);

    $this->actingAs($this->admin)
        ->get('/admin/report?start=2026-11-01&end=2026-11-02')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('report.reconciliation.delta', '-0.001000000')
            ->where('report.reconciliation.balanced', false));
});

it('renders a failure state when usage is unreachable', function (): void {
    Saloon::fake([
        GetUsageRequest::class => MockResponse::make([
            'error' => ['type' => 'api_error', 'code' => 'overloaded', 'message' => 'Overloaded.'],
        ], 503),
    ]);

    $this->actingAs($this->admin)
        ->get('/admin/report?start=2026-11-01&end=2026-11-02')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('report.reconciliation.error')
            ->where('report.reconciliation.balanced', false));
});

it('forbids non-admins and caps the date range', function (): void {
    $this->actingAs($this->alice)
        ->get('/admin/report')
        ->assertForbidden();

    $this->actingAs($this->admin)
        ->get('/admin/report?start=2020-01-01&end=2020-12-31')
        ->assertStatus(422);
});
