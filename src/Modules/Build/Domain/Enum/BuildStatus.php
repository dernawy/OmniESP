<?php

declare(strict_types=1);

namespace App\Modules\Build\Domain\Enum;

enum BuildStatus: string
{
    case QUEUED = 'QUEUED';
    case RUNNING = 'RUNNING';
    case SUCCEEDED = 'SUCCEEDED';
    case FAILED = 'FAILED';
    case CANCELLED = 'CANCELLED';

    public function isTerminal(): bool
    {
        return match ($this) {
            self::SUCCEEDED,
            self::FAILED,
            self::CANCELLED => true,
            default => false,
        };
    }

    public function canStart(): bool
    {
        return $this === self::QUEUED;
    }

    public function canComplete(): bool
    {
        return $this === self::RUNNING;
    }

    public function canCancel(): bool
    {
        return $this === self::QUEUED || $this === self::RUNNING;
    }

    public function canRetry(): bool
    {
        return $this === self::FAILED || $this === self::CANCELLED;
    }
}
