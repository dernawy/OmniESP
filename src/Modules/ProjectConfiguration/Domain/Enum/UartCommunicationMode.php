<?php

declare(strict_types=1);

namespace App\Modules\ProjectConfiguration\Domain\Enum;

/**
 * Defines the communication mode used by a UART connection.
 *
 * The initial implementation supports standard full-duplex UART.
 * Half-duplex transports can be introduced later with their own
 * physical wiring and direction-control configuration.
 */
enum UartCommunicationMode: string
{
    case FULL_DUPLEX = 'full_duplex';

    /**
     * Returns the human-readable communication mode.
     */
    public function label(): string
    {
        return match ($this) {
            self::FULL_DUPLEX => 'Full Duplex',
        };
    }
}
