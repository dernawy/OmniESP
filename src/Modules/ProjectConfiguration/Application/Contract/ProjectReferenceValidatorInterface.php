<?php

declare(strict_types=1);

namespace App\Modules\ProjectConfiguration\Application\Contract;

/**
 * Defines the application contract for validating external project references.
 *
 * The implementation must delegate project existence checks to the Project
 * module. ProjectConfiguration must not query Project-owned entities directly.
 */
interface ProjectReferenceValidatorInterface
{
    /**
     * Verifies that a project exists.
     *
     * @param string $projectId Project UUID.
     *
     * @throws \DomainException When the project does not exist or cannot
     *                          be used for configuration.
     */
    public function assertExists(string $projectId): void;
}
