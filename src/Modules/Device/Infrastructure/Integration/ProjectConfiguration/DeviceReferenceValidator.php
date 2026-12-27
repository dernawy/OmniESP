<?php

declare(strict_types=1);

namespace App\Modules\Device\Infrastructure\Integration\ProjectConfiguration;

use App\Modules\Device\Domain\Repository\DeviceRepositoryInterface;
use App\Modules\ProjectConfiguration\Application\Contract\DeviceReferenceValidatorInterface;
use DomainException;

/**
 * Validates device references used by ProjectConfiguration.
 */
final readonly class DeviceReferenceValidator implements DeviceReferenceValidatorInterface
{
    public function __construct(private DeviceRepositoryInterface $deviceRepository,) {
    }

    /**
     * Ensures that a device belongs to the specified project
     * and is active before it receives a feature assignment.
     *
     * @throws DomainException When the device does not belong to the project
     *                         or cannot receive assignments.
     */
    public function assertBelongsToProject(string $deviceId, string $projectId): void {

        $device = $this->deviceRepository->findByIdAndProject($deviceId, $projectId);

        if ($device === null) {
            throw new DomainException(sprintf('Device "%s" does not belong to project "%s".', $deviceId, $projectId));
        }

        if (!$device->getStatus()->canReceiveAssignments()) {
            throw new DomainException(sprintf('Device "%s" is not active and cannot receive feature assignments.', $deviceId));
        }
    }
}
