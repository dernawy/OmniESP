<?php

declare(strict_types=1);

namespace App\Modules\Project\Application\Contract;

/**
 * Defines the contract for validating user references used by project
 * membership operations.
 *
 * The Project module stores User identifiers as UUIDs and does not depend
 * directly on User module entities or persistence.
 */
interface ProjectMemberReferenceValidatorInterface
{
    /**
     * Ensures that a user exists and is eligible to join a project.
     *
     * @param string $userId User UUID.
     *
     * @throws \DomainException If the user does not exist or is ineligible.
     */
    public function assertEligibleForProjectMembership(string $userId): void;
}
