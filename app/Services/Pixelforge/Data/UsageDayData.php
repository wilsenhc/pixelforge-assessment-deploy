<?php

declare(strict_types=1);

namespace App\Services\Pixelforge\Data;

use App\Support\Usd;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapInputName(SnakeCaseMapper::class)]
class UsageDayData extends Data
{
    public function __construct(
        public string $date,
        public int $generations = 0,
        public int $inputTextTokens = 0,
        public int $inputImageTokens = 0,
        public int $outputTokens = 0,
        public int $reasoningTokens = 0,
        public string $costUsd = '0',
    ) {
        //
    }

    public function cost(): Usd
    {
        return Usd::fromDecimal($this->costUsd);
    }

    public function totalTokens(): int
    {
        return $this->inputTextTokens
            + $this->inputImageTokens
            + $this->outputTokens
            + $this->reasoningTokens;
    }
}
