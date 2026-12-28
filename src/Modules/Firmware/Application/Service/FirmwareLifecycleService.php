<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Application\Service;

use App\Modules\Build\Domain\Repository\BuildJobRepositoryInterface;
use App\Modules\Deployment\Domain\Repository\DeploymentJobRepositoryInterface;
use App\Modules\Firmware\Application\Contract\FirmwareArtifactStorageInterface;
use App\Modules\Firmware\Application\Contract\FirmwareTransactionInterface;
use App\Modules\Firmware\Domain\Entity\Firmware;
use App\Modules\Firmware\Domain\Repository\FirmwareRepositoryInterface;
use DomainException;
use RuntimeException;

final readonly class FirmwareLifecycleService
{
    public function __construct(
        private FirmwareRepositoryInterface $firmwareRepository,
        private FirmwareArtifactStorageInterface $artifactStorage,
        private FirmwareTransactionInterface $transaction,
        private BuildJobRepositoryInterface $buildJobs,
        private DeploymentJobRepositoryInterface $deploymentJobs,
    ) {
    }

    /**
     * Reopens a generated or invalid firmware for a new generation attempt.
     *
     * A firmware cannot be reopened while a build or deployment is active.
     * The generation worker lock and attempt identity checks are preserved.
     */
    public function reopen(string $firmwareId): Firmware
    {
        $initialFirmware = $this->firmwareRepository->findById($firmwareId);

        if (!$initialFirmware instanceof Firmware) {
            throw new DomainException('Firmware was not found.');
        }

        $attemptId = $initialFirmware->getGenerationAttemptId();
        $attemptIdValue = $attemptId?->getValue();

        if ($attemptIdValue !== null) {
            if (!$this->artifactStorage->acquireWorkerLock($firmwareId, $attemptIdValue)) {
                throw new RuntimeException('The firmware generation worker is still active.');
            }
        }

        try {

            $firmware = $this->transaction->transactional(

                function () use ($firmwareId, $attemptId): Firmware {

                    $current = $this->firmwareRepository->findByIdForUpdate($firmwareId);

                    if (!$current instanceof Firmware) {
                        throw new DomainException('Firmware was not found.');
                    }

                    $currentAttemptId = $current->getGenerationAttemptId();

                    if (($attemptId === null && $currentAttemptId !== null) || ($attemptId !== null && ($currentAttemptId === null || !$currentAttemptId->equals($attemptId)))) {
                        throw new DomainException('The firmware generation attempt changed. Reload the firmware and try again.',);
                    }

                    if (!$current->getStatus()->canReopen()) {
                        throw new DomainException('The firmware cannot be reopened in its current state.',);
                    }

                    $this->assertNoActiveOperations($current);

                    $current->reopen();

                    $this->firmwareRepository->save($current);

                    return $current;
                },
            );

            if ($attemptIdValue !== null) {
                $this->artifactStorage->delete($firmwareId, $attemptIdValue);
            }

            return $firmware;
        }
        finally {
            if ($attemptIdValue !== null) {
                $this->artifactStorage->releaseWorkerLock($firmwareId, $attemptIdValue);
            }
        }
    }

    /**
     * Archives firmware only when no build or deployment is active.
     */
    public function archive(string $firmwareId): Firmware
    {
        return $this->transaction->transactional(

            function () use ($firmwareId): Firmware {

                $firmware = $this->firmwareRepository->findByIdForUpdate($firmwareId);

                if (!$firmware instanceof Firmware) {
                    throw new DomainException('Firmware was not found.');
                }

                $this->assertNoActiveOperations($firmware);

                $firmware->archive();

                $this->firmwareRepository->save($firmware);

                return $firmware;
            },
        );
    }

    /**
     * Prevents lifecycle changes while a build or deployment is active.
     */
    private function assertNoActiveOperations(Firmware $firmware): void
    {
        $projectId = $firmware->getProjectId();
        $firmwareId = $firmware->getId();

        if ($this->buildJobs->hasActiveByProjectAndFirmware($projectId, $firmwareId) || $this->deploymentJobs->hasActiveByProjectAndFirmware($projectId, $firmwareId)) {
            throw new DomainException(
                'Firmware cannot be reopened or archived while a build or deployment is active.',
            );
        }
    }
}
