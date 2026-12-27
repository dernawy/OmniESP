<?php


declare(strict_types=1);

namespace App\Modules\ProjectConfiguration\Domain\Enum;

/**
 * Supported protocols for project-level device communication connections.
 *
 * The protocol identifies the communication technology independently
 * of the features that use the connection.
 */
enum CommunicationProtocol: string
{
    case UART = 'uart';

    /**
     * Returns the human-readable protocol name.
     */
    public function label(): string
    {
        return match ($this) {
            self::UART => 'UART',
        };
    }
}
