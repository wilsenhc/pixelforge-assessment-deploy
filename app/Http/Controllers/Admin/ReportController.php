<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Reports\UsageReportBuilder;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ReportController extends Controller
{
    private const int MAX_RANGE_DAYS = 92;

    public function __construct(private readonly UsageReportBuilder $builder)
    {
        //
    }

    public function index(Request $request): Response
    {
        $end = $this->date($request->query('end'), CarbonImmutable::now('UTC')->startOfDay());
        $start = $this->date($request->query('start'), $end->subDays(29));

        abort_if($start->isAfter($end), 422, 'The start date must be before the end date.');

        abort_if(
            $start->diffInDays($end) + 1 > self::MAX_RANGE_DAYS,
            422,
            'The date range may not exceed 92 days.',
        );

        return Inertia::render('admin/Report', [
            'report' => $this->builder->build($start->startOfDay(), $end->startOfDay()),
        ]);
    }

    private function date(mixed $value, CarbonImmutable $default): CarbonImmutable
    {
        if (! is_string($value) || $value === '') {
            return $default;
        }

        abort_unless(preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1, 422, 'Dates must use the YYYY-MM-DD format.');

        try {
            return CarbonImmutable::parse($value, 'UTC')->startOfDay();
        } catch (\Throwable) {
            abort(422, 'Dates must use the YYYY-MM-DD format.');
        }
    }
}
