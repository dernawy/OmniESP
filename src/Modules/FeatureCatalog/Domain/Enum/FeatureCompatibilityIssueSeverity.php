<?php

declare(strict_types=1);

namespace App\Modules\FeatureCatalog\Domain\Enum;

/**
 * Defines the severity of a feature compatibility issue.
 */
enum FeatureCompatibilityIssueSeverity: string
{
    /**
     * The compatibility issue prevents a valid configuration.
     */
    case ERROR = 'error';

    /**
     * The issue provides advice but does not prevent configuration.
     */
    case WARNING = 'warning';
}
