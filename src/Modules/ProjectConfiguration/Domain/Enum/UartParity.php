<?php


declare(strict_types=1);

namespace App\Modules\ProjectConfiguration\Domain\Enum;

/**
 * Supported UART parity modes.
 */
enum UartParity: string
{
    case NONE = 'none';
    case EVEN = 'even';
    case ODD = 'odd';

    /**
     * Returns the human-readable parity name.
     */
    public function label(): string
    {
        return match ($this) {
            self::NONE => 'None',
            self::EVEN => 'Even',
            self::ODD => 'Odd',
        };
    }
}
