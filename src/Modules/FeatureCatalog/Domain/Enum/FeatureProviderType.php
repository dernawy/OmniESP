<?php

declare(strict_types=1);

namespace App\Modules\FeatureCatalog\Domain\Enum;

/**
 * Identifies the general implementation approach used by a provider.
 */
enum FeatureProviderType: string
{
    /**
     * Functionality provided directly by the platform or its SDK.
     */
    case NATIVE = 'native';

    /**
     * Functionality supplied by an external software library.
     */
    case LIBRARY = 'library';

    /**
     * Functionality supplied through a software framework.
     */
    case FRAMEWORK = 'framework';

    /**
     * A platform-specific implementation maintained by OmniESP.
     */
    case CUSTOM = 'custom';
}
