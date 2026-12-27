<?php

declare(strict_types=1);

namespace App\Modules\Device\Application\Contract;

/**
 * Validates references to projects owned by the Project module.
 */
interface ProjectReferenceValidatorInterface
{
    /**
     * Ensures that a project exists and can receive devices.
     *
     * @throws \DomainException When the project does not exist
     *                          or cannot receive devices.
     */
    public function assertExists(string $projectId): void;

    public function lockExistingProject(string $projectId): void;
}
