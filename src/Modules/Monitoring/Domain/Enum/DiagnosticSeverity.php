<?php

declare(strict_types=1);

namespace App\Modules\Monitoring\Domain\Enum;

enum DiagnosticSeverity: string
{
    case INFO = 'INFO';
    case WARNING = 'WARNING';
    case ERROR = 'ERROR';
    case CRITICAL = 'CRITICAL';

    public function requiresAttention(): bool
    {
        return match ($this) {
            self::INFO => false,
            self::WARNING,
            self::ERROR,
            self::CRITICAL => true,
        };
    }

    public function isCritical(): bool
    {
        return $this === self::CRITICAL;
    }

    public function isErrorOrAbove(): bool
    {
        return match ($this) {
            self::INFO,
            self::WARNING => false,
            self::ERROR,
            self::CRITICAL => true,
        };
    }
}
