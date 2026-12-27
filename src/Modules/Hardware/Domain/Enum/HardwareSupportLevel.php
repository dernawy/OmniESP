<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Domain\Enum;

/**
 * Defines the level of OmniESP support available for a hardware model.
 *
 * The support level describes OmniESP's responsibility for a model.
 * It does not describe whether the model is active in the catalog.
 */
enum HardwareSupportLevel: string
{
    /**
     * The model is listed in the catalog but has not necessarily
     * undergone complete compatibility validation.
     */
    case CATALOGUED = 'catalogued';

    /**
     * The model is officially supported by OmniESP.
     *
     * Its specifications and compatibility behavior are expected
     * to be maintained and validated.
     */
    case SUPPORTED = 'supported';

    /**
     * The model is available for experimental use.
     *
     * Compatibility and behavior may be incomplete or subject to change.
     */
    case EXPERIMENTAL = 'experimental';

    /**
     * Returns the human-readable support-level label.
     */
    public function label(): string
    {
        return match ($this) {
            self::CATALOGUED => 'Catalogued',
            self::SUPPORTED => 'Supported',
            self::EXPERIMENTAL => 'Experimental',
        };
    }

    /**
     * Indicates whether the model has official OmniESP support.
     */
    public function isOfficiallySupported(): bool
    {
        return $this === self::SUPPORTED;
    }

    /**
     * Indicates whether the model is experimental.
     */
    public function isExperimental(): bool
    {
        return $this === self::EXPERIMENTAL;
    }
}
