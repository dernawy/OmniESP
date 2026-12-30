<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Application\Service;

use App\Modules\Build\Application\Contract\BuildArtifactStorageInterface;
use App\Modules\Build\Domain\Entity\BuildJob;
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

    public function delete(string $projectId, string $firmwareId,): FirmwareDeletionResult {

        $initial = $this->firmwares->findById($firmwareId);

        if (!$initial instanceof Firmware || $initial->getProjectId() !== $projectId || $initial->isDeleted()) {
            throw new DomainException('Firmware was not found.');
        }

        $attemptId = $initial->getGenerationAttemptId()?->getValue();

        if ($initial->getStatus() === FirmwareStatus::QUEUED || $initial->getStatus() === FirmwareStatus::GENERATING || $this->attempts->hasActiveForFirmware($firmwareId)) {
            throw new DomainException('Firmware cannot be deleted while source generation is active.',);
        }

        if ($attemptId !== null && !$this->sourceStorage->acquireWorkerLock($firmwareId, $attemptId)) {
            throw new RuntimeException('The firmware generation worker is still active. Try again after it has stopped.',);
        }

        try {

            $result = $this->transaction->transactional(

                function () use ($projectId, $firmwareId, $attemptId,): FirmwareDeletionResult {

                    $firmware = $this->firmwares->findByIdForUpdate($firmwareId);

                    if (!$firmware instanceof Firmware || $firmware->getProjectId() !== $projectId || $firmware->isDeleted()) {
                        throw new DomainException('Firmware was not found.');
                    }

                    $currentAttemptId = $firmware->getGenerationAttemptId()?->getValue();

                    if ($currentAttemptId !== $attemptId) {
                        throw new DomainException('The firmware generation attempt changed. Reload the page and try again.',);
                    }

                    if ($firmware->getStatus() === FirmwareStatus::QUEUED || $firmware->getStatus() === FirmwareStatus::GENERATING || $this->attempts->hasActiveForFirmware($firmwareId)) {
                        throw new DomainException('Firmware cannot be deleted while source generation is active.',);
                    }

                    if ($this->buildJobs->hasActiveByProjectAndFirmware($projectId, $firmwareId,) || $this->deploymentJobs->hasActiveByProjectAndFirmware($projectId, $firmwareId,)) {
                        throw new DomainException('Firmware cannot be deleted while a build or deployment is active.',);
                    }

                    $device = $this->devices->findByIdForUpdate($firmware->getDeviceId(),);

                    if ($device === null || $device->getProjectId() !== $projectId) {
                        throw new DomainException('Firmware device was not found.');
                    }

                    $jobs = $this->findCompleteBuildHistory($projectId, $firmwareId,);

                    $jobIds = [];

                    foreach ($jobs as $job) {

                        if (!$job instanceof BuildJob || $job->getProjectId() !== $projectId || $job->getFirmwareId() !== $firmwareId) {
                            throw new DomainException('The build history contains an invalid firmware association.',);
                        }

                        $jobIds[] = $job->getId();
                    }

                    $assessment = $this->integrityAssessment->assess(
                        $firmware,
                    );

                    $archiveCreated = false;

                    if ($assessment->corrupted) {
                        // This verifies or reconciles an existing archive.
                        // A failed archive operation aborts the transaction
                        // before the firmware is marked as deleted.
                        $archiveCreated = $this->binaryArchive->archive($firmware,);
                    }

                    $firmware->markDeleted();
                    $this->firmwares->save($firmware);

                    return new FirmwareDeletionResult(firmware: $firmware, wasCorrupted: $assessment->corrupted, binaryArchiveCreated: $archiveCreated, buildJobIds: $jobIds,);
                },
            );
        }
        finally
        {
            if ($attemptId !== null) {
                $this->sourceStorage->releaseWorkerLock($firmwareId, $attemptId,);
            }
        }

        // The soft deletion is committed. Cleanup has its own transaction
        // and can be retried if any filesystem operation fails.
        $this->cleanupDeletedFirmware($projectId, $firmwareId);

        return $result;
    }

    /**
     * Retries filesystem cleanup for a firmware version that has already
     * been soft-deleted.
     *
     * The cleanup-completion flag is only set after every source and
     * BuildJob artifact directory has been removed successfully.
     */
    public function cleanupDeletedFirmware(string $projectId, string $firmwareId,): void {

        $initial = $this->firmwares->findById($firmwareId);

        if (!$initial instanceof Firmware || $initial->getProjectId() !== $projectId || !$initial->isDeleted()) {
            throw new DomainException('Deleted firmware was not found.');
        }

        if ($initial->isDeletionCleanupCompleted()) {
            return;
        }

        if (!$initial->isDeletionCleanupPending()) {
            throw new DomainException('This firmware has no recorded pending deletion cleanup.',);
        }

        $attemptId = $initial->getGenerationAttemptId()?->getValue();
        $workerLockAcquired = false;

        if ($attemptId !== null) {

            $workerLockAcquired = $this->sourceStorage->acquireWorkerLock($firmwareId, $attemptId,);

            if (!$workerLockAcquired) {
                throw new RuntimeException('The firmware generation worker lock is unavailable. Cleanup has not started.',);
            }
        }

        try {
            $this->transaction->transactional(

                function () use ($projectId, $firmwareId, $attemptId, &$workerLockAcquired,): void {

                    $firmware = $this->firmwares->findByIdForUpdate($firmwareId,);

                    if (!$firmware instanceof Firmware || $firmware->getProjectId() !== $projectId || !$firmware->isDeleted()) {
                        throw new DomainException('Deleted firmware was not found.',);
                    }

                    if ($firmware->isDeletionCleanupCompleted()) {
                        return;
                    }

                    if (!$firmware->isDeletionCleanupPending()) {
                        throw new DomainException('This firmware has no recorded pending deletion cleanup.',);
                    }

                    if ($firmware->getGenerationAttemptId()?->getValue() !== $attemptId) {
                        throw new DomainException('The firmware generation attempt changed during deletion cleanup.',);
                    }

                    if ($this->attempts->hasActiveForFirmware($firmwareId) || $this->buildJobs->hasActiveByProjectAndFirmware($projectId, $firmwareId,) || $this->deploymentJobs->hasActiveByProjectAndFirmware($projectId, $firmwareId,)) {
                        throw new DomainException('Deletion cleanup cannot run while a related operation is active.',);
                    }

                    $jobs = $this->findCompleteBuildHistory($projectId, $firmwareId,);

                    foreach ($jobs as $job) {

                        if (!$job instanceof BuildJob || $job->getProjectId() !== $projectId || $job->getFirmwareId() !== $firmwareId) {
                            throw new DomainException('The build history contains an invalid firmware association.',);
                        }
                    }

                    // The lock file is inside the source artifact directory.
                    // Release it before deleting that directory. The firmware
                    // row remains pessimistically locked throughout cleanup,
                    // preventing concurrent cleanup requests from racing.
                    if ($workerLockAcquired && $attemptId !== null) {

                        $this->sourceStorage->releaseWorkerLock($firmwareId, $attemptId,);

                        $workerLockAcquired = false;
                    }

                    $this->sourceStorage->deleteForFirmware($firmwareId);

                    foreach ($jobs as $job) {

                        $this->buildStorage->deleteForBuild($job->getId(),);
                    }

                    $firmware->markDeletionCleanupCompleted();
                    $this->firmwares->save($firmware);
                },
            );
        }
        finally
        {
            if ($workerLockAcquired && $attemptId !== null) {

                $this->sourceStorage->releaseWorkerLock($firmwareId, $attemptId,);
            }
        }
    }

    /**
     * Returns the complete bounded BuildJob history for this firmware.
     *
     * @return list<BuildJob>
     */
    private function findCompleteBuildHistory(string $projectId, string $firmwareId,): array {

        $totalJobs = $this->buildJobs->countByProjectAndFirmware($projectId, $firmwareId,);

        if ($totalJobs > self::MAX_BUILD_JOBS) {
            throw new DomainException('This firmware has more than 500 build records. Its complete artifact history cannot be safely processed yet.',);
        }

        $jobs = $this->buildJobs->findAllByProjectAndFirmware($projectId, $firmwareId, self::MAX_BUILD_JOBS,);

        if (count($jobs) !== $totalJobs) {
            throw new DomainException('The complete firmware build history could not be retrieved. The operation has been stopped.',);
        }

        return $jobs;
    }
}
