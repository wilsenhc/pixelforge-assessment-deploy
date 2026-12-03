<?php

declare(strict_types=1);

namespace App\Services\Pixelforge\Data;

use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapInputName(SnakeCaseMapper::class)]
class UsageReportData extends Data
{
    /**
     * @param  array<int, array<string, mixed>>  $data
     */
    public function __construct(
        public string $object,
        public string $startDate,
        public string $endDate,
        public array $data,
        public UsageTotalData $total,
    ) {
        //
    }

    /**
     * @return array<int, UsageDayData>
     */
    public function days(): array
    {
        return array_map(
            UsageDayData::from(...),
            $this->data,
        );
    }
}
