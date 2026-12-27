<?php

declare(strict_types=1);

namespace App\Modules\FeatureCatalog\Domain\Enum;

/**
 * Represents the lifecycle state of a feature definition.
 *
 * Lifecycle status controls whether a feature can be newly selected,
 * remains available for historical configurations, or is no longer
 * available for normal catalog operations.
 */
enum FeatureLifecycleStatus: string
{
    /**
     * The feature is being prepared and is not available for selection.
     */
    case DRAFT = 'draft';

    /**
     * The feature is available for new project configurations.
     */
    case ACTIVE = 'active';

    /**
     * The feature remains identifiable for existing configurations
     * but should not be selected for new configurations.
     */
    case DEPRECATED = 'deprecated';

    /**
     * The feature has been retired from normal catalog operations.
     */
    case ARCHIVED = 'archived';

    /**
     * Determines whether the feature can be selected for a new
     * project configuration.
     */
    public function isSelectable(): bool
    {
        return $this === self::ACTIVE;
    }

    /**
     * Determines whether the feature is retained for historical
     * configuration references.
     */
    public function isHistoricallyAvailable(): bool
    {
        return $this !== self::ARCHIVED;
    }
}
