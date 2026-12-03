<?php

declare(strict_types=1);

namespace App\Actions\Generations;

use App\Enums\GenerationStatus;
use App\Models\Generation;
use App\Services\Credit\CreditLedger;
use Illuminate\Support\Facades\DB;

/**
 * The single way a generation becomes failed. Releasing the hold is idempotent
 * and guarded by the ledger's unique constraint.
 */
final readonly class MarkGenerationFailed
{
    public function __construct(private CreditLedger $ledger)
    {
        //
    }

    public function handle(Generation $generation, string $code, string $message): void
    {
        DB::transaction(function () use ($generation, $code, $message): void {
            $locked = Generation::query()->whereKey($generation->getKey())->lockForUpdate()->first();

            if ($locked === null || $locked->isTerminal()) {
                return;
            }

            $locked->forceFill([
                'status' => GenerationStatus::Failed,
                'error_code' => $code,
                'error_message' => $message,
                'completed_at' => now(),
            ])->save();

            $this->ledger->release($locked->user, $locked);
        });
    }
}
