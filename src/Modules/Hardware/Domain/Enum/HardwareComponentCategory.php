<?php


declare(strict_types=1);

namespace App\Modules\Hardware\Domain\Enum;

/**
 * Classifies hardware components in the OmniESP component catalogue.
 *
 * Categories are intentionally broad so that new component models can be
 * added without requiring a new database structure.
 */
enum HardwareComponentCategory: string
{
    case DISPLAY = 'display';
    case SENSOR = 'sensor';
    case AUDIO = 'audio';
    case INPUT = 'input';
    case OUTPUT = 'output';
    case COMMUNICATION = 'communication';
    case STORAGE = 'storage';
    case POWER = 'power';
    case MOTOR = 'motor';
    case ACTUATOR = 'actuator';
    case EXPANSION = 'expansion';
    case OTHER = 'other';

    /**
     * Returns the category label displayed in administration screens.
     */
    public function label(): string
    {
        return match ($this) {
            self::DISPLAY => 'Display',
            self::SENSOR => 'Sensor',
            self::AUDIO => 'Audio',
            self::INPUT => 'Input device',
            self::OUTPUT => 'Output device',
            self::COMMUNICATION => 'Communication',
            self::STORAGE => 'Storage',
            self::POWER => 'Power management',
            self::MOTOR => 'Motor',
            self::ACTUATOR => 'Actuator',
            self::EXPANSION => 'Expansion board',
            self::OTHER => 'Other',
        };
    }
}
