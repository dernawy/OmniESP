<?php

declare(strict_types=1);

namespace App\Modules\Deployment\Infrastructure\Integration\Reference;


use App\Modules\Build\Domain\Enum\BuildStatus;
use App\Modules\Build\Domain\Repository\BuildJobRepositoryInterface;
use App\Modules\Device\Domain\Repository\DeviceRepositoryInterface;
use App\Modules\Deployment\Application\Contract\DeploymentReferenceValidatorInterface;
use App\Modules\Deployment\Domain\Enum\DeploymentStrategy;
use App\Modules\Firmware\Domain\Enum\FirmwareStatus;
use App\Modules\Firmware\Domain\Repository\FirmwareRepositoryInterface;
use DomainException;

final readonly class DeploymentReferenceValidator implements DeploymentReferenceValidatorInterface
{
    public function __construct(private DeviceRepositoryInterface $deviceRepository, private FirmwareRepositoryInterface $firmwareRepository, private BuildJobRepositoryInterface $buildJobRepository,) {
    }

    public function validate(
        string $projectId,
        string $deviceId,
        string $firmwareId,
        string $buildJobId,
        DeploymentStrategy $strategy,
    ): void {
        // The device must exist and belong to the requested project.
        $device = $this->deviceRepository->findByIdAndProject(
            $deviceId,
            $projectId,
        );

        if ($device === null) {
            throw new DomainException(
                'The selected device does not exist or does not belong to this project.',
            );
        }

        // Only active devices can receive deployments.
        if (!$device->getStatus()->canReceiveAssignments()) {
            throw new DomainException(
                'The selected device is not active and cannot receive deployments.',
            );
        }

        // The firmware must exist.
        $firmware = $this->firmwareRepository->findById($firmwareId);

        if ($firmware === null) {
            throw new DomainException(
                'The selected firmware does not exist.',
            );
        }

        // The firmware must belong to the same project and device.
        if (
            $firmware->getProjectId() !== $projectId
            || $firmware->getDeviceId() !== $deviceId
        ) {
            throw new DomainException(
                'The selected firmware does not belong to this project and device.',
            );
        }

        // Only successfully generated firmware can be deployed.
        if ($firmware->isDeleted() || $firmware->getStatus() !== FirmwareStatus::GENERATED) {
            throw new DomainException(
                'The selected firmware has not been successfully generated.',
            );
        }

        // The build job must exist.
        $buildJob = $this->buildJobRepository->findById($buildJobId);

        if ($buildJob === null) {
            throw new DomainException(
                'The selected build job does not exist.',
            );
        }

        // The build must belong to the same project and firmware.
        if (
            $buildJob->getProjectId() !== $projectId
            || $buildJob->getFirmwareId() !== $firmwareId
        ) {
            throw new DomainException(
                'The selected build job does not belong to this project and firmware.',
            );
        }

        // Only successful builds are eligible for deployment.
        if ($buildJob->getStatus() !== BuildStatus::SUCCEEDED) {
            throw new DomainException(
                'The selected build job has not completed successfully.',
            );
        }

        /*
         * Strategy-specific hardware and transport compatibility must be
         * checked by the selected executor when transport capabilities
         * become available. The current Device model does not expose
         * OTA or USB-serial capability information.
         */
    }
}
