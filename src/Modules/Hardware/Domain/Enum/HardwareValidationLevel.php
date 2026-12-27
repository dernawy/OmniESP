<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Domain\Enum;

/**
 * Identifies the six layers used when validating a hardware configuration.
 *
 * Keeping the layers explicit allows the wizard to validate progressively
 * and display errors in the section where they can be corrected.
 */
enum HardwareValidationLevel: string
{
    case PLATFORM = 'platform';
    case ELECTRICAL = 'electrical';
    case PIN = 'pin';
    case INTERFACE = 'interface';
    case COMPONENT = 'component';
    case RESOURCE = 'resource';

    public function label(): string
    {
        return match ($this) {
            self::PLATFORM => 'Platform and board',
            self::ELECTRICAL => 'Electrical compatibility',
            self::PIN => 'Pin assignments',
            self::INTERFACE => 'Interfaces and connections',
            self::COMPONENT => 'Hardware components',
            self::RESOURCE => 'Hardware resources',
        };
    }
}
