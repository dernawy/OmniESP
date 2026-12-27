<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Domain\Enum;

/**
 * Identifies when hardware validation is being performed.
 *
 * The same validation rules can be invoked at different stages of the
 * project lifecycle without coupling this module to the Project module.
 */
enum HardwareValidationMoment: string
{
    case DURING_CONFIGURATION = 'during_configuration';
    case BEFORE_GENERATION = 'before_generation';
    case BEFORE_BUILD = 'before_build';

    public function label(): string
    {
        return match ($this) {
            self::DURING_CONFIGURATION => 'During configuration',
            self::BEFORE_GENERATION => 'Before firmware generation',
            self::BEFORE_BUILD => 'Before firmware build',
        };
    }
}
