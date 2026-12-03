<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Generations\MarkGenerationFailed;
use App\Jobs\SubmitGenerationJob;
use App\Models\Generation;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Description('Re-dispatch or fail generations stuck before the provider accepted them.')]
#[Signature('pixelforge:reap')]
class ReapStalledGenerations extends Command
{
    public function handle(): int
    {
        $stale = Generation::query()
            ->where('status', 'waiting')
            ->where('created_at', '<=', now()->subMinutes(2))
            ->limit(50)
            ->get();

        foreach ($stale as $generation) {
            if ($generation->submit_reserved_at !== null && $generation->submit_reserved_at->isAfter(now()->subSeconds(30))) {
                continue;
            }

            if ($generation->created_at !== null && $generation->created_at->isBefore(now()->subHour())) {
                app(MarkGenerationFailed::class)->handle(
                    $generation,
                    'submit_expired',
                    'Pixelforge never accepted this generation. Nothing was charged.',
                );

                continue;
            }

            SubmitGenerationJob::dispatch($generation->id)->delay(now()->addSeconds(5));
        }

        return self::SUCCESS;
    }
}
