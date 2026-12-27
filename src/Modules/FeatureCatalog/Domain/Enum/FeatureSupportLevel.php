<?php

declare(strict_types=1);

namespace App\Modules\FeatureCatalog\Domain\Enum;

/**
 * Describes the maturity and availability of a feature provider.
 *
 * These values describe implementation support, not the lifecycle
 * of the feature definition itself.
 */
enum FeatureSupportLevel: string
{
    /**
     * The provider is known to the catalog, but its implementation
     * has not been verified as supported.
     */
    case CATALOGUED = 'catalogued';

    /**
     * The provider is verified and approved for normal use.
     */
    case SUPPORTED = 'supported';

    /**
     * The provider is available for evaluation but may have limitations.
     */
    case EXPERIMENTAL = 'experimental';

    /**
     * Determines whether the provider is approved for normal use.
     */
    public function isSupported(): bool
    {
        return $this === self::SUPPORTED;
    }

    /**
     * Determines whether the provider is experimental.
     */
    public function isExperimental(): bool
    {
        return $this === self::EXPERIMENTAL;
    }

    /**
     * Determines whether the provider is only catalogued.
     */
    public function isCatalogued(): bool
    {
        return $this === self::CATALOGUED;
    }
}
