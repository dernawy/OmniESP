<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Application\Service;

use App\Modules\Build\Application\Contract\BuildArtifactStorageInterface;
use App\Modules\Build\Domain\Repository\BuildJobRepositoryInterface;
use App\Modules\Deployment\Domain\Repository\DeploymentJobRepositoryInterface;
use App\Modules\Device\Domain\Repository\DeviceRepositoryInterface;
use App\Modules\Firmware\Application\Contract\FirmwareArtifactStorageInterface;
use App\Modules\Firmware\Application\Contract\FirmwareTransactionInterface;
use App\Modules\Firmware\Application\DTO\FirmwareDeletionResult;
use App\Modules\Firmware\Domain\Entity\Firmware;
use App\Modules\Firmware\Domain\Enum\FirmwareStatus;
use App\Modules\Firmware\Domain\Repository\FirmwareGenerationAttemptRepositoryInterface;
use App\Modules\Firmware\Domain\Repository\FirmwareRepositoryInterface;
use DomainException;
use RuntimeException;

final readonly class FirmwareDeletionService
{
    private const MAX_BUILD_JOBS = 500;

    public function __construct(
        private FirmwareRepositoryInterface $firmwares,
        private FirmwareTransactionInterface $transaction,
        private FirmwareArtifactStorageInterface $sourceStorage,
        private BuildArtifactStorageInterface $buildStorage,
        private BuildJobRepositoryInterface $buildJobs,
        private DeploymentJobRepositoryInterface $deploymentJobs,
        private DeviceRepositoryInterface $devices,
        private FirmwareGenerationAttemptRepositoryInterface $attempts,
        private FirmwareIntegrityAssessmentService $integrityAssessment,
        private FirmwareBinaryArchiveService $binaryArchive,
    ) {
    }

    public function delete(
        string $projectId,
        string $firmwareId,
    ): FirmwareDeletionResult {
        $initial = $this->firmwares->findById($firmwareId);

        if (
            !$initial instanceof Firmware
            || $initial->getProjectId() !== $projectId
            || $initial->isDeleted()
        ) {
            throw new DomainException('Firmware was not found.');
        }

        $initialAttempt = $initial->getGenerationAttemptId();
        $attemptId = $initialAttempt?->getValue();

        if (
            $initial->getStatus() === FirmwareStatus::QUEUED
            || $initial->getStatus() === FirmwareStatus::GENERATING
            || $this->attempts->hasActiveForFirmware($firmwareId)
        ) {
            throw new DomainException(
                'Firmware cannot be deleted while source generation is active.',
            );
        }

        if (
            $attemptId !== null
            && !$this->sourceStorage->acquireWorkerLock($firmwareId, $attemptId)
        ) {
            throw new RuntimeException(
                'The firmware generation worker is still active. Try again after it has stopped.',
            );
        }

        try {
            $result = $this->transaction->transactional(
                function () use (
                    $projectId,
                    $firmwareId,
                    $attemptId,
                ): FirmwareDeletionResult {
                    $firmware = $this->firmwares->findByIdForUpdate($firmwareId);

                    if (
                        !$firmware instanceof Firmware
                        || $firmware->getProjectId() !== $projectId
                        || $firmware->isDeleted()
                    ) {
                        throw new DomainException('Firmware was not found.');
                    }

                    $currentAttemptId = $firmware->getGenerationAttemptId()?->getValue();

                    if ($currentAttemptId !== $attemptId) {
                        throw new DomainException(
                            'The firmware generation attempt changed. Reload the page and try again.',
                        );
                    }

                    if (
                        $firmware->getStatus() === FirmwareStatus::QUEUED
                        || $firmware->getStatus() === FirmwareStatus::GENERATING
                        || $this->attempts->hasActiveForFirmware($firmwareId)
                    ) {
                        throw new DomainException(
                            'Firmware cannot be deleted while source generation is active.',
                        );
                    }

                    if (
                        $this->buildJobs->hasActiveByProjectAndFirmware(
                            $projectId,
                            $firmwareId,
                        )
                        || $this->deploymentJobs->hasActiveByProjectAndFirmware(
                            $projectId,
                            $firmwareId,
                        )
                    ) {
                        throw new DomainException(
                            'Firmware cannot be deleted while a build or deployment is active.',
                        );
                    }

                    $device = $this->devices->findByIdForUpdate(
                        $firmware->getDeviceId(),
                    );

                    if (
                        $device === null
                        || $device->getProjectId() !== $projectId
                    ) {
                        throw new DomainException('Firmware device was not found.');
                    }

                    $totalJobs = $this->buildJobs->countByProjectAndFirmware(
                        $projectId,
                        $firmwareId,
                    );

                    if ($totalJobs > self::MAX_BUILD_JOBS) {
                        throw new DomainException(
                            'This firmware has more than 500 build records. Its complete artifact history cannot be safely cleaned up yet.',
                        );
                    }

                    $jobs = $this->buildJobs->findAllByProjectAndFirmware(
                        $projectId,
                        $firmwareId,
                        self::MAX_BUILD_JOBS,
                    );

                    if (count($jobs) !== $totalJobs) {
                        throw new DomainException(
                            'The complete firmware build history could not be retrieved. Deletion has been stopped.',
                        );
                    }

                    $jobIds = [];

                    foreach ($jobs as $job) {
                        if (
                            $job->getProjectId() !== $projectId
                            || $job->getFirmwareId() !== $firmwareId
                        ) {
                            throw new DomainException(
                                'The build history contains an invalid firmware association.',
                            );
                        }

                        $jobIds[] = $job->getId();
                    }

                    $assessment = $this->integrityAssessment->assess(
                        $firmware,
                    );

                    $archiveCreated = false;

                    if ($assessment->corrupted) {
                        if ($this->binaryArchive->hasArchive($firmwareId)) {
                            throw new DomainException(
                                'A binary archive already exists for this firmware. Its contents must be reconciled before another deletion attempt.',
                            );
                        }

                        // Archive and verify every recorded .bin before
                        // marking the firmware deleted or removing artifacts.
                        $archiveCreated = $this->binaryArchive->archive(
                            $firmware,
                        );
                    }

                    $firmware->markDeleted();
                    $this->firmwares->save($firmware);

                    return new FirmwareDeletionResult(
                        firmware: $firmware,
                        wasCorrupted: $assessment->corrupted,
                        binaryArchiveCreated: $archiveCreated,
                        buildJobIds: $jobIds,
                    );
                },
            );
        } finally {
            // Release the worker lock before deleting the storage directory:
            // the lock file itself is inside that directory.
            if ($attemptId !== null) {
                $this->sourceStorage->releaseWorkerLock(
                    $firmwareId,
                    $attemptId,
                );
            }
        }

        // Database soft deletion has committed. Filesystem cleanup is now
        // performed through the existing path-safe storage interfaces.
        $this->sourceStorage->deleteForFirmware($firmwareId);

        foreach ($result->buildJobIds as $buildJobId) {
            $this->buildStorage->deleteForBuild($buildJobId);
        }

        return $result;
    }
}
