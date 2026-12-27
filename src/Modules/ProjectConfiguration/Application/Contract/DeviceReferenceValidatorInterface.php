<?php

declare(strict_types=1);

namespace App\Modules\ProjectConfiguration\Application\Contract;

/**
 * Defines the application contract for validating logical device references.
 *
 * The implementation must delegate device lookups and project membership
 * checks to the Device module.
 */
interface DeviceReferenceValidatorInterface
{
    /**
     * Verifies that a device exists and belongs to the specified project.
     *
     * @param string $deviceId Logical device UUID.
     * @param string $projectId Owning project UUID.
     *
     * @throws \DomainException When the device does not exist, does not
     *                          belong to the project, or cannot be assigned.
     */
    public function assertBelongsToProject(string $deviceId, string $projectId): void;
}
