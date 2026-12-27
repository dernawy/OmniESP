<?php

declare(strict_types=1);

namespace App\Modules\Project\Application\Contract;

/**
 * Validates references to users owned by the User module.
 *
 * Project stores the owner UUID without creating a Doctrine relationship
 * to the User module.
 */
interface ProjectOwnerReferenceValidatorInterface
{
    /**
     * Ensures that the specified user exists and can own projects.
     *
     * @throws \DomainException When the user does not exist or is ineligible.
     */
    public function assertCanOwnProjects(string $userId): void;

    public function lockOwnerForProjectCreation(string $userId): void;
}

