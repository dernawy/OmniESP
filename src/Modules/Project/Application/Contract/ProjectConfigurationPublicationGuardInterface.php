<?php

declare(strict_types=1);

namespace App\Modules\Project\Application\Contract;

/**
 * Defines the boundary through which the Project module verifies that
 * a project's feature configuration is ready for publication.
 *
 * The Project module must not depend directly on ProjectConfiguration
 * entities, repositories, or persistence implementations.
 */
interface ProjectConfigurationPublicationGuardInterface
{
    /**
     * Validates and transitions the project's configuration to READY.
     *
     * Implementations must reject publication when the configuration
     * contains blocking validation issues or cannot enter the READY state.
     *
     * @param string $projectId The UUID of the project being published.
     *
     * @throws \DomainException If the configuration is invalid or cannot
     *                          be marked as ready.
     * @throws \RuntimeException If the configuration cannot be validated.
     */
    public function assertReadyForPublication(string $projectId): void;
}
