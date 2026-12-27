<?php

declare(strict_types=1);

namespace App\Modules\ProjectConfiguration\Domain\Enum;

/**
 * Represents the validation and readiness status of a project feature
 * configuration.
 *
 * This status is independent of the lifecycle of the project, device,
 * and FeatureCatalog definition.
 */
enum FeatureConfigurationStatus: string
{
    case DRAFT = 'draft';
    case VALID = 'valid';
    case INVALID = 'invalid';
    case READY = 'ready';

    /**
     * Determines whether the configuration can be edited directly.
     *
     * A READY configuration must first be reopened before modification.
     */
    public function isEditable(): bool
    {
        return $this === self::DRAFT || $this === self::INVALID;
    }

    /**
     * Determines whether the configuration has passed validation.
     *
     * READY also represents a configuration that has passed validation.
     */
    public function isValid(): bool
    {
        return $this === self::VALID || $this === self::READY;
    }

    /**
     * Determines whether the configuration is ready for downstream
     * project workflows.
     */
    public function isReady(): bool
    {
        return $this === self::READY;
    }
}
