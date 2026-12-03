<?php

declare(strict_types=1);

namespace App\Services\Generations;

use App\Models\Generation;

/**
 * Finds the local generation behind a provider object: first by the metadata
 * we attached at submission, then by the provider id. A webhook may arrive
 * before our create response, so neither lookup can be assumed.
 */
final class GenerationLocator
{
    /**
     * @param  array<string, mixed>  $object
     */
    public function find(array $object): ?Generation
    {
        $appId = $object['metadata']['app_generation_id'] ?? null;

        if (is_string($appId) && $appId !== '') {
            $generation = Generation::query()->find($appId);

            if ($generation !== null) {
                return $generation;
            }
        }

        $providerId = $object['id'] ?? null;

        return is_string($providerId)
            ? Generation::query()->where('provider_id', $providerId)->first()
            : null;
    }
}
