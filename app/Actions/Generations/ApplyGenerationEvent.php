<?php

declare(strict_types=1);

namespace App\Actions\Generations;

use App\Enums\GenerationStatus;
use App\Events\GenerationUpdated;
use App\Models\Generation;
use App\Services\Credit\CreditLedger;
use App\Services\Pixelforge\Data\GenerationData;
use App\Services\Pixelforge\Data\RatesData;
use App\Services\Pixelforge\Data\UsageData;
use Illuminate\Support\Facades\DB;

/**
 * The single path a provider event takes into the database, shared by
 * webhooks, the poller and the create response's follow-up. Transitions are
 * monotonic, terminal states are immutable, and money moves exactly once.
 */
final readonly class ApplyGenerationEvent
{
    public function __construct(private CreditLedger $ledger)
    {
        //
    }

    /**
     * @return string One of applied, stale, incomplete, queued, processing,
     *                succeeded, failed.
     */
    public function handle(Generation $generation, GenerationData $dto): string
    {
        return DB::transaction(function () use ($generation, $dto): string {
            $locked = Generation::query()
                ->whereKey($generation->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->isTerminal()) {
                return 'stale';
            }

            $incoming = GenerationStatus::tryFrom($dto->status);

            if ($incoming === null) {
                return 'stale';
            }

            if ($incoming->rank() < $locked->status->rank()) {
                return 'stale';
            }

            $base = [
                'provider_id' => $dto->id,
                'rates' => $dto->rates?->toProviderArray(),
            ];

            $result = match ($incoming) {
                GenerationStatus::Waiting, GenerationStatus::Queued => $this->applyQueued($locked, $base, $incoming),
                GenerationStatus::Processing => $this->applyProcessing($locked, $base, $dto),
                GenerationStatus::Succeeded => $this->applySucceeded($locked, $base, $dto),
                GenerationStatus::Failed => $this->applyFailed($locked, $base, $dto),
            };

            if (in_array($result, ['succeeded', 'failed', 'processing', 'queued'], true)) {
                GenerationUpdated::dispatch($locked->fresh());
            }

            return $result;
        });
    }

    /**
     * @param  array<string, mixed>  $base
     */
    private function applyQueued(Generation $generation, array $base, GenerationStatus $incoming): string
    {
        $generation->forceFill([
            ...$base,
            'status' => $incoming,
            'submitted_at' => $generation->submitted_at ?? now(),
        ])->save();

        return 'queued';
    }

    /**
     * @param  array<string, mixed>  $base
     */
    private function applyProcessing(Generation $generation, array $base, GenerationData $dto): string
    {
        $generation->forceFill([
            ...$base,
            'status' => GenerationStatus::Processing,
            'started_at' => $dto->startedAt ?? $generation->started_at ?? now(),
        ])->save();

        return 'processing';
    }

    /**
     * @param  array<string, mixed>  $base
     */
    private function applySucceeded(Generation $generation, array $base, GenerationData $dto): string
    {
        if (! $dto->usage instanceof UsageData || ! $dto->rates instanceof RatesData) {
            return 'incomplete';
        }

        if ($generation->charged_at !== null) {
            return 'stale';
        }

        $cost = $dto->rates->toRates()->costFor($dto->usage->toProviderArray());
        $price = $cost->withMarkup((int) config('pixelforge.markup_basis_points'));

        $generation->forceFill([
            ...$base,
            'status' => GenerationStatus::Succeeded,
            'usage' => $dto->usage->toProviderArray(),
            'provider_cost_usd' => $cost->decimal(),
            'price_usd' => $price->decimal(),
            'image_url' => $dto->imageUrl,
            'image_url_expires_at' => $dto->imageUrlExpiresAt,
            'completed_at' => $dto->completedAt ?? now(),
            'charged_at' => now(),
        ])->save();

        $this->ledger->release($generation->user, $generation);
        $this->ledger->charge($generation->user, $generation, $price);

        return 'succeeded';
    }

    /**
     * @param  array<string, mixed>  $base
     */
    private function applyFailed(Generation $generation, array $base, GenerationData $dto): string
    {
        $generation->forceFill([
            ...$base,
            'status' => GenerationStatus::Failed,
            'error_code' => $dto->error->code ?? 'generation_failed',
            'error_message' => $dto->error->message ?? 'The generation failed.',
            'completed_at' => $dto->completedAt ?? now(),
        ])->save();

        $this->ledger->release($generation->user, $generation);

        return 'failed';
    }
}
