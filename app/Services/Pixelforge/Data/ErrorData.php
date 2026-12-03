<?php

declare(strict_types=1);

namespace App\Services\Pixelforge\Data;

use Spatie\LaravelData\Data;

class ErrorData extends Data
{
    public function __construct(
        public string $code,
        public string $message,
    ) {
        //
    }
}
