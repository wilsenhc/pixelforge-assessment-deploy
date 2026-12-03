<?php

declare(strict_types=1);

namespace App\Actions\Generations;

use App\Models\Generation;
use App\Services\Pixelforge\Data\GenerationData;
use App\Services\Pixelforge\PixelforgeConnector;
use App\Services\Pixelforge\Requests\GetGenerationRequest;

final readonly class PollGeneration
{
    public function __construct(
        private PixelforgeConnector $connector,
        private ApplyGenerationEvent $apply,
    ) {
        //
    }

    public function handle(Generation $generation): ?string
    {
        if ($generation->provider_id === null || $generation->isTerminal()) {
            return null;
        }

        /** @var GenerationData $dto */
        $dto = $this->connector->send(new GetGenerationRequest($generation->provider_id))->dto();

        return $this->apply->handle($generation, $dto);
    }
}
