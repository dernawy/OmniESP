<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Domain\Enum;

/**
 * Defines the major hardware platform architectures supported by OmniESP.
 *
 * Platform types provide the highest-level classification used by the
 * hardware catalog and compatibility validation system.
 *
 * New hardware families can be added under an existing platform type
 * without introducing a new platform type.
 */
enum HardwarePlatformType: string
{
    /**
     * Microcontroller-based hardware platforms.
     *
     * Examples:
     * - ESP32
     * - ESP8266
     * - STM32
     * - Raspberry Pi Pico / RP2040
     */
    case MICROCONTROLLER = 'microcontroller';

    /**
     * Linux-based single-board computers.
     *
     * Examples:
     * - Raspberry Pi computers
     * - Orange Pi computers
     *
     * These devices run a Linux operating system and are not classified
     * as microcontroller boards.
     */
    case LINUX_SBC = 'linux_sbc';

    /**
     * Returns the human-readable platform label.
     */
    public function label(): string
    {
        return match ($this) {
            self::MICROCONTROLLER => 'Microcontroller',
            self::LINUX_SBC => 'Linux Single-Board Computer',
        };
    }

    /**
     * Indicates whether the platform is a microcontroller architecture.
     */
    public function isMicrocontroller(): bool
    {
        return $this === self::MICROCONTROLLER;
    }

    /**
     * Indicates whether the platform is a Linux SBC architecture.
     */
    public function isLinuxSbc(): bool
    {
        return $this === self::LINUX_SBC;
    }
}
