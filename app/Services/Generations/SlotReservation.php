<?php

declare(strict_types=1);

namespace App\Services\Generations;

use App\Models\Generation;
use Illuminate\Support\Facades\Cache;

/**
 * The provider allows three concurrent generations. A generation holds a slot
 * from the moment we claim it until the provider stops reporting it as queued
 * or processing. The claim is a timestamp on the row, not a held cache lock,
 * so a crashed request cannot wedge the account.
 */
final class SlotReservation
{
    public function reserve(Generation $generation): bool
    {
        $lock = Cache::lock('pixelforge:submit', 5);

        if (! $lock->get()) {
            return false;
        }

        try {
            $inFlight = Generation::query()
                ->withProviderSlot()
                ->whereKeyNot($generation->getKey())
                ->count();

            if ($inFlight >= (int) config('pixelforge.max_in_flight')) {
                return false;
            }

            $generation->forceFill(['submit_reserved_at' => now()])->save();

            return true;
        } finally {
            $lock->release();
        }
    }

    public function release(Generation $generation): void
    {
        if ($generation->submit_reserved_at !== null) {
            $generation->forceFill(['submit_reserved_at' => null])->save();
        }
    }
}
