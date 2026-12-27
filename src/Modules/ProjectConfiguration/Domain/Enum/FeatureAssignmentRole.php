<?php


declare(strict_types=1);

namespace App\Modules\ProjectConfiguration\Domain\Enum;

/**
 * Defines the functional role of a device assigned to a project feature.
 *
 * These roles describe the assignment within the feature configuration.
 * They do not determine the device lifecycle or hardware capabilities.
 */
enum FeatureAssignmentRole: string
{
    /**
     * The device is the principal device responsible for the feature.
     */
    case PRIMARY = 'primary';

    /**
     * The device participates in supporting the feature.
     */
    case SUPPORTING = 'supporting';

    /**
     * The device provides an optional contribution to the feature.
     */
    case OPTIONAL = 'optional';
}
