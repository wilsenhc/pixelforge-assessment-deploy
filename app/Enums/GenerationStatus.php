<?php

declare(strict_types=1);

namespace App\Enums;

enum GenerationStatus: string
{
    case Waiting = 'waiting';
    case Queued = 'queued';
    case Processing = 'processing';
    case Succeeded = 'succeeded';
    case Failed = 'failed';

    /**
     * Higher ranks may never be replaced by lower ones. Terminal states share
     * a rank and can never leave it.
     */
    public function rank(): int
    {
        return match ($this) {
            self::Waiting => 0,
            self::Queued => 1,
            self::Processing => 2,
            self::Succeeded, self::Failed => 3,
        };
    }

    public function isTerminal(): bool
    {
        return $this->rank() === 3;
    }

    public function label(): string
    {
        return match ($this) {
            self::Waiting, self::Queued => 'Queued',
            self::Processing => 'Processing',
            self::Succeeded => 'Succeeded',
            self::Failed => 'Failed',
        };
    }

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * @return array<int, string>
     */
    public static function nonTerminalValues(): array
    {
        return array_values(array_filter(
            self::values(),
            fn (string $status): bool => ! self::from($status)->isTerminal(),
        ));
    }
}
