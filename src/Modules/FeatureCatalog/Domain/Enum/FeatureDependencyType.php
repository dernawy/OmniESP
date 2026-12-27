<?php

declare(strict_types=1);

namespace App\Modules\FeatureCatalog\Domain\Enum;

/**
 * Defines the possible relationships between two feature definitions.
 *
 * Required dependencies must be satisfied.
 * Incompatible dependencies prohibit selecting both features together.
 * Recommended dependencies provide non-blocking guidance.
 */
enum FeatureDependencyType: string
{
    case REQUIRED = 'required';

    case INCOMPATIBLE = 'incompatible';

    case RECOMMENDED = 'recommended';

    /**
     * Determines whether this dependency must be satisfied.
     */
    public function isMandatory(): bool
    {
        return $this === self::REQUIRED;
    }

    /**
     * Determines whether this dependency represents a conflict.
     */
    public function isIncompatibility(): bool
    {
        return $this === self::INCOMPATIBLE;
    }

    /**
     * Determines whether this dependency is only advisory.
     */
    public function isRecommendation(): bool
    {
        return $this === self::RECOMMENDED;
    }
}
