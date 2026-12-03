<?php

declare(strict_types=1);

namespace App\Services\Pixelforge\Requests;

use App\Services\Pixelforge\Data\UsageReportData;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Http\Response;

class GetUsageRequest extends Request
{
    protected Method $method = Method::GET;

    public function __construct(
        private readonly string $startDate,
        private readonly string $endDate,
    ) {
        //
    }

    #[\Override]
    public function resolveEndpoint(): string
    {
        return '/usage';
    }

    /**
     * @return array<string, string>
     */
    #[\Override]
    protected function defaultQuery(): array
    {
        return [
            'start_date' => $this->startDate,
            'end_date' => $this->endDate,
        ];
    }

    #[\Override]
    public function createDtoFromResponse(Response $response): UsageReportData
    {
        /** @var array<string, mixed> $payload */
        $payload = $response->json();

        return UsageReportData::from($payload);
    }
}
