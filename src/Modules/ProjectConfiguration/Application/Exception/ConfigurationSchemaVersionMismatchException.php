<?php

declare(strict_types=1);

namespace App\Modules\ProjectConfiguration\Application\Exception;

use DomainException;

/**
 * Raised when a project feature configuration uses an outdated parameter schema.
 *
 * Parameter values must not be changed against a newer schema until the
 * configuration has been explicitly migrated. This prevents silent changes
 * to the meaning or validity of saved project configuration data.
 */
final class ConfigurationSchemaVersionMismatchException extends DomainException
{
    /**
     * Creates an exception describing the incompatible schema versions.
     *
     * @param int $configurationVersion Schema version stored in the project configuration.
     * @param int $currentVersion       Current schema version in FeatureCatalog.
     */
    public function __construct(int $configurationVersion, int $currentVersion,) {
        parent::__construct(sprintf('The project feature configuration uses schema version %d, but the current feature schema version is %d. Migrate the configuration before modifying its parameter values.', $configurationVersion, $currentVersion,));
    }
}
