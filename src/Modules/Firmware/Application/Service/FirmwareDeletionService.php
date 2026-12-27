<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Application\Service;

use App\Modules\Build\Application\Contract\BuildArtifactStorageInterface;
use App\Modules\Build\Domain\Repository\BuildJobRepositoryInterface;
use App\Modules\Deployment\Domain\Repository\DeploymentJobRepositoryInterface;
use App\Modules\Device\Domain\Repository\DeviceRepositoryInterface;
use App\Modules\Firmware\Application\Contract\FirmwareArtifactStorageInterface;
use App\Modules\Firmware\Application\Contract\FirmwareTransactionInterface;
use App\Modules\Firmware\Domain\Entity\Firmware;
use App\Modules\Firmware\Domain\Repository\FirmwareRepositoryInterface;

final readonly class FirmwareDeletionService
{
    public function __construct(
        private FirmwareRepositoryInterface $firmwares,
        private FirmwareTransactionInterface $transaction,
        private FirmwareArtifactStorageInterface $sourceStorage,
        private BuildArtifactStorageInterface $buildStorage,
        private BuildJobRepositoryInterface $buildJobs,
        private DeploymentJobRepositoryInterface $deploymentJobs,
        private DeviceRepositoryInterface $devices,
    ) {
    }

    public function delete(string $projectId, string $firmwareId): Firmware
    {
        $firmware = $this->transaction->transactional(function () use ($projectId, $firmwareId): Firmware {
            $locked = $this->firmwares->findByIdForUpdate($firmwareId);
            if (!$locked instanceof Firmware || $locked->getProjectId() !== $projectId) {
                throw new \DomainException('Firmware was not found.');
            }
            if ($this->buildJobs->hasActiveByProjectAndFirmware($projectId, $firmwareId)
                || $this->deploymentJobs->hasActiveByProjectAndFirmware($projectId, $firmwareId)) {
                throw new \DomainException('Firmware cannot be deleted while a build or deployment is active.');
            }
            $device = $this->devices->findByIdForUpdate($locked->getDeviceId());
            if ($device === null || $device->getProjectId() !== $projectId) {
                throw new \DomainException('Firmware device was not found.');
            }
            $locked->markDeleted();
            $this->firmwares->save($locked);
            return $locked;
        });

        $this->sourceStorage->deleteForFirmware($firmwareId);
        foreach ($this->buildJobs->findAllByProjectAndFirmware($projectId, $firmwareId) as $job) {
            $this->buildStorage->deleteForBuild($job->getId());
        }
        return $firmware;
    }
}
