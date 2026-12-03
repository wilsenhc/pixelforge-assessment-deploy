<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Services\Pixelforge\Data\UsageReportData;
use App\Services\Pixelforge\Exceptions\PixelforgeException;
use App\Services\Pixelforge\PixelforgeConnector;
use App\Services\Pixelforge\Requests\GetUsageRequest;
use App\Support\Usd;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Builds the operator report: our recorded charge, our recorded provider cost,
 * and the provider's own usage report for the same UTC days, with the delta
 * spelled out rather than hidden.
 */
final class UsageReportBuilder
{
    public function __construct(private readonly PixelforgeConnector $connector)
    {
        //
    }

    /**
     * @return array<string, mixed>
     */
    public function build(CarbonImmutable $start, CarbonImmutable $end): array
    {
        $rows = DB::table('generations')
            ->join('users', 'users.id', '=', 'generations.user_id')
            ->where('generations.status', 'succeeded')
            ->whereBetween('generations.completed_at', [$start->startOfDay(), $end->endOfDay()])
            ->selectRaw("(generations.completed_at at time zone 'UTC')::date as day")
            ->selectRaw('generations.user_id, users.name as user_name')
            ->selectRaw('count(*)::int as generations')
            ->selectRaw('coalesce(sum(generations.provider_cost_usd), 0) as provider_cost')
            ->selectRaw('coalesce(sum(generations.price_usd), 0) as charged')
            ->groupByRaw('1, generations.user_id, users.name')
            ->orderBy('day')
            ->orderBy('generations.user_id')
            ->get();

        $perDay = [];
        $perUser = [];

        foreach ($rows as $row) {
            $day = (string) $row->day;
            $cost = Usd::fromDecimal($row->provider_cost);
            $charged = Usd::fromDecimal($row->charged);

            $perDay[$day] ??= [
                'date' => $day,
                'generations' => 0,
                'provider_cost' => Usd::zero(),
                'charged' => Usd::zero(),
            ];

            $perDay[$day]['generations'] += (int) $row->generations;
            $perDay[$day]['provider_cost'] = $perDay[$day]['provider_cost']->plus($cost);
            $perDay[$day]['charged'] = $perDay[$day]['charged']->plus($charged);

            $key = (int) $row->user_id;

            $perUser[$key] ??= [
                'user_id' => $key,
                'user_name' => (string) $row->user_name,
                'generations' => 0,
                'provider_cost' => Usd::zero(),
                'charged' => Usd::zero(),
            ];

            $perUser[$key]['generations'] += (int) $row->generations;
            $perUser[$key]['provider_cost'] = $perUser[$key]['provider_cost']->plus($cost);
            $perUser[$key]['charged'] = $perUser[$key]['charged']->plus($charged);
        }

        $usage = $this->usage($start, $end);
        $providerDays = [];

        foreach ($usage?->days() ?? [] as $usageDay) {
            $providerDays[$usageDay->date] = $usageDay->cost();
        }

        $reconciliation = [];
        $totalOurs = Usd::zero();

        $dates = array_unique(array_merge(array_keys($perDay), array_keys($providerDays)));
        sort($dates);

        foreach ($dates as $date) {
            $ours = $perDay[$date]['provider_cost'] ?? Usd::zero();
            $provider = $providerDays[$date] ?? Usd::zero();

            $reconciliation[] = [
                'date' => $date,
                'ours' => $ours->decimal(),
                'ours_display' => $ours->format(6),
                'provider' => $provider->decimal(),
                'provider_display' => $provider->format(6),
                'delta' => $ours->minus($provider)->decimal(),
                'delta_display' => $ours->minus($provider)->format(6),
                'balanced' => $ours->equals($provider),
            ];

            $totalOurs = $totalOurs->plus($ours);
        }

        // The provider's own total is authoritative for the range; the daily
        // rows are informational.
        $totalProvider = $usage?->total->cost() ?? Usd::zero();

        $totalCharged = Usd::sum(array_map(
            fn (array $day): Usd => $day['charged'],
            array_values($perDay),
        ));

        $totalCost = Usd::sum(array_map(
            fn (array $day): Usd => $day['provider_cost'],
            array_values($perDay),
        ));

        $profit = $totalCharged->minus($totalCost);

        return [
            'range' => [
                'start' => $start->toDateString(),
                'end' => $end->toDateString(),
            ],
            'summary' => [
                'generations' => array_sum(array_column($perDay, 'generations')),
                'charged' => $totalCharged->decimal(),
                'charged_display' => $totalCharged->format(6),
                'provider_cost' => $totalCost->decimal(),
                'provider_cost_display' => $totalCost->format(6),
                'profit' => $profit->decimal(),
                'profit_display' => $profit->format(6),
                'margin' => $totalCharged->isZero()
                    ? null
                    : round(($profit->nanodollars / $totalCharged->nanodollars) * 100, 1),
            ],
            'days' => array_map(fn (array $day): array => [
                'date' => $day['date'],
                'generations' => $day['generations'],
                'provider_cost' => $day['provider_cost']->decimal(),
                'provider_cost_display' => $day['provider_cost']->format(6),
                'charged' => $day['charged']->decimal(),
                'charged_display' => $day['charged']->format(6),
                'profit' => $day['charged']->minus($day['provider_cost'])->decimal(),
                'profit_display' => $day['charged']->minus($day['provider_cost'])->format(6),
            ], array_values($perDay)),
            'users' => array_map(fn (array $user): array => [
                'user_id' => $user['user_id'],
                'user_name' => $user['user_name'],
                'generations' => $user['generations'],
                'provider_cost' => $user['provider_cost']->decimal(),
                'provider_cost_display' => $user['provider_cost']->format(6),
                'charged' => $user['charged']->decimal(),
                'charged_display' => $user['charged']->format(6),
                'profit' => $user['charged']->minus($user['provider_cost'])->decimal(),
                'profit_display' => $user['charged']->minus($user['provider_cost'])->format(6),
            ], array_values($perUser)),
            'reconciliation' => [
                'days' => $reconciliation,
                'ours' => $totalOurs->decimal(),
                'ours_display' => $totalOurs->format(6),
                'provider' => $totalProvider->decimal(),
                'provider_display' => $totalProvider->format(6),
                'delta' => $totalOurs->minus($totalProvider)->decimal(),
                'delta_display' => $totalOurs->minus($totalProvider)->format(6),
                'balanced' => $totalOurs->equals($totalProvider),
                'fetched_at' => $usage instanceof UsageReportData ? now()->toIso8601String() : null,
                'error' => $this->error,
            ],
        ];
    }

    private ?string $error = null;

    private function usage(CarbonImmutable $start, CarbonImmutable $end): ?UsageReportData
    {
        try {
            /** @var UsageReportData $usage */
            $usage = $this->connector->send(
                new GetUsageRequest($start->toDateString(), $end->toDateString()),
            )->dto();

            return $usage;
        } catch (PixelforgeException $exception) {
            $this->error = $exception->getMessage();

            return null;
        } catch (Throwable $exception) {
            $this->error = 'Could not reach Pixelforge: '.$exception->getMessage();

            return null;
        }
    }
}
