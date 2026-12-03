<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Support\Usd;
use RuntimeException;

final class InsufficientCreditsException extends RuntimeException
{
    public function __construct(
        public readonly Usd $balance,
        public readonly Usd $required,
    ) {
        parent::__construct(sprintf(
            'Not enough credits: balance %s, required %s.',
            $balance->format(2),
            $required->format(2),
        ));
    }
}
