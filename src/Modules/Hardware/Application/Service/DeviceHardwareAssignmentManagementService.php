<?php


declare(strict_types=1);

namespace App\Modules\Hardware\Application\Service;


use App\Modules\Hardware\Domain\Entity\DeviceHardwareAssignment;
use App\Modules\Hardware\Domain\Repository\DeviceHardwareAssignmentRepositoryInterface;
use App\Modules\Hardware\Domain\Repository\HardwareModelRepositoryInterface;
use App\Modules\ProjectConfiguration\Application\Contract\DeviceReferenceValidatorInterface;
use App\Modules\ProjectConfiguration\Application\Contract\ProjectReferenceValidatorInterface;

final readonly class DeviceHardwareAssignmentManagementService
{
    public function __construct(
        private DeviceHardwareAssignmentRepositoryInterface $assignmentRepository,
        private HardwareModelRepositoryInterface $hardwareModelRepository,
        private ProjectReferenceValidatorInterface $projectReferenceValidator,
        private DeviceReferenceValidatorInterface $deviceReferenceValidator,
    ) {
    }

    /**
     * Assigns or replaces the primary hardware model of a device.
     */
    public function assignHardwareModel(
        string $projectId,
        string $deviceId,
        string $hardwareModelId,
    ): DeviceHardwareAssignment {
        $this->projectReferenceValidator->assertExists($projectId);

        $this->deviceReferenceValidator->assertBelongsToProject(
            $deviceId,
            $projectId,
        );

        $hardwareModel = $this->hardwareModelRepository->findById(
            $hardwareModelId,
        );

        if ($hardwareModel === null) {
            throw new \InvalidArgumentException(
                'The requested hardware model does not exist.',
            );
        }

        if (!$hardwareModel->isActive()) {
            throw new \InvalidArgumentException(
                'An inactive hardware model cannot be assigned to a device.',
            );
        }

        $existingAssignment = $this->assignmentRepository->findByDeviceId(
            $deviceId,
        );

        if ($existingAssignment !== null) {
            if ($existingAssignment->getProjectId() !== $projectId) {
                throw new \LogicException(
                    'The existing hardware assignment belongs to another project.',
                );
            }

            $existingAssignment->changeHardwareModel($hardwareModelId);

            $this->assignmentRepository->save($existingAssignment);

            return $existingAssignment;
        }

        $assignment = new DeviceHardwareAssignment(
            projectId: $projectId,
            deviceId: $deviceId,
            hardwareModelId: $hardwareModelId,
        );

        $this->assignmentRepository->save($assignment);

        return $assignment;
    }

    /**
     * Removes the primary hardware assignment from a device.
     */
    public function removeHardwareAssignment(
        string $projectId,
        string $deviceId,
    ): void {
        $this->projectReferenceValidator->assertExists($projectId);

        $this->deviceReferenceValidator->assertBelongsToProject(
            $deviceId,
            $projectId,
        );

        $assignment = $this->assignmentRepository->findByDeviceId(
            $deviceId,
        );

        if ($assignment === null) {
            return;
        }

        if ($assignment->getProjectId() !== $projectId) {
            throw new \LogicException(
                'The existing hardware assignment belongs to another project.',
            );
        }

        $this->assignmentRepository->remove($assignment);
    }
}
