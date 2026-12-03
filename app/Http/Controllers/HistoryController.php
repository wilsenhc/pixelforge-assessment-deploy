<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Jobs\PollGenerationJob;
use App\Models\Generation;
use App\Services\Generations\GenerationPresenter;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class HistoryController extends Controller
{
    private const array FILTERS = ['all', 'in_progress', 'succeeded', 'failed'];

    public function __construct(private readonly GenerationPresenter $presenter)
    {
        //
    }

    public function index(Request $request): Response
    {
        $status = (string) $request->query('status', 'all');
        $status = in_array($status, self::FILTERS, true) ? $status : 'all';

        $userId = $request->user()?->getKey();

        if (config('pixelforge.poll_on_page_load')) {
            Generation::query()
                ->where('user_id', $userId)
                ->whereNotNull('provider_id')
                ->nonTerminal()
                ->limit(3)
                ->get()
                ->each(fn (Generation $generation) => PollGenerationJob::dispatch($generation->id));
        }

        $generations = Generation::query()
            ->where('user_id', $userId)
            ->when($status === 'in_progress', fn ($query) => $query->nonTerminal())
            ->when($status === 'succeeded', fn ($query) => $query->where('status', 'succeeded'))
            ->when($status === 'failed', fn ($query) => $query->where('status', 'failed'))
            ->latest()
            ->paginate(12)
            ->withQueryString()
            ->through(fn ($generation) => $this->presenter->present($generation));

        return Inertia::render('History', [
            'generations' => $generations,
            'filters' => ['status' => $status],
            'balance' => [
                'available' => $request->user()->availableBalance()->decimal(),
                'available_display' => $request->user()->availableBalance()->format(),
            ],
        ]);
    }
}
