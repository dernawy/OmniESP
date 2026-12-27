<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Domain\Enum;

/**
 * Describes the physical or electrical category of a hardware pin.
 *
 * This classification is independent of the functions that a pin supports.
 * For example, a GPIO pin may support digital input, digital output, PWM
 * and ADC capabilities.
 */
enum HardwarePinType: string
{
    case GPIO = 'gpio';
    case POWER = 'power';
    case GROUND = 'ground';
    case NOT_CONNECTED = 'not_connected';
    case SPECIAL = 'special';

    /**
     * Returns a human-readable label for administration interfaces.
     */
    public function label(): string
    {
        return match ($this) {
            self::GPIO => 'GPIO',
            self::POWER => 'Power',
            self::GROUND => 'Ground',
            self::NOT_CONNECTED => 'Not connected',
            self::SPECIAL => 'Special function',
        };
    }

    /**
     * Determines whether this pin type can carry an interface signal.
     */
    public function canCarrySignal(): bool
    {
        return in_array($this, [self::GPIO, self::SPECIAL,], true);
    }
}
