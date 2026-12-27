<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Application\Service;

use App\Modules\Firmware\Application\Contract\FirmwareArtifactStorageInterface;
use App\Modules\Firmware\Application\Contract\FirmwareTransactionInterface;
use App\Modules\Firmware\Domain\Entity\Firmware;
use App\Modules\Firmware\Domain\Enum\FirmwareStatus;
use App\Modules\Firmware\Domain\Repository\FirmwareRepositoryInterface;

final readonly class FirmwareLifecycleService
{
    public function __construct(
        private FirmwareRepositoryInterface $firmwareRepository,
        private FirmwareArtifactStorageInterface $artifactStorage,
        private FirmwareTransactionInterface $transaction,
    ) {
    }

    /**
     * Reopens a generated or invalid firmware for a new generation attempt.
     *
     * Captures the current attempt before the aggregate clears its attempt
     * information. Deletes its artifacts only after the database update commits.
     *
     * @throws \DomainException When the firmware cannot be reopened.
     * @throws \RuntimeException When its worker lock cannot be acquired.
     */
    public function reopen(string $firmwareId): Firmware
    {
        $initialFirmware = $this->firmwareRepository->findById($firmwareId);

        if (!$initialFirmware instanceof Firmware) {
            throw new \DomainException('Firmware was not found.');
        }

        $attemptId = $initialFirmware->getGenerationAttemptId();
        $attemptIdValue = $attemptId?->getValue();

        if ($attemptIdValue !== null) {
            if (!$this->artifactStorage->acquireWorkerLock(
                $firmwareId,
                $attemptIdValue
            )) {
                throw new \RuntimeException(
                    'The firmware generation worker is still active.'
                );
            }
        }

        try {
            $firmware = $this->transaction->transactional(
                function () use ($firmwareId, $attemptId): Firmware {
                    $current = $this->firmwareRepository->findByIdForUpdate(
                        $firmwareId
                    );

                    if (!$current instanceof Firmware) {
                        throw new \DomainException('Firmware was not found.');
                    }

                    $currentAttemptId = $current->getGenerationAttemptId();

                    if (
                        ($attemptId === null && $currentAttemptId !== null)
                        || (
                            $attemptId !== null
                            && (
                                $currentAttemptId === null
                                || !$currentAttemptId->equals($attemptId)
                            )
                        )
                    ) {
                        throw new \DomainException(
                            'The firmware generation attempt changed. Reload the firmware and try again.'
                        );
                    }

                    if (!$current->getStatus()->canReopen()) {
                        throw new \DomainException(
                            'The firmware cannot be reopened in its current state.'
                        );
                    }

                    $current->reopen();

                    $this->firmwareRepository->save($current);

                    return $current;
                }
            );

            if ($attemptIdValue !== null) {
                $this->artifactStorage->delete(
                    $firmwareId,
                    $attemptIdValue
                );
            }

            return $firmware;
        } finally {
            if ($attemptIdValue !== null) {
                $this->artifactStorage->releaseWorkerLock(
                    $firmwareId,
                    $attemptIdValue
                );
            }
        }
    }

    /**
     * Archives a firmware without deleting its generated source artifacts.
     *
     * Archived source remains available for historical inspection.
     *
     * @throws \DomainException When the firmware is missing or cannot be archived.
     */
    public function archive(string $firmwareId): Firmware
    {
        return $this->transaction->transactional(
            function () use ($firmwareId): Firmware {
                $firmware = $this->firmwareRepository->findByIdForUpdate(
                    $firmwareId
                );

                if (!$firmware instanceof Firmware) {
                    throw new \DomainException('Firmware was not found.');
                }

                $firmware->archive();

                $this->firmwareRepository->save($firmware);

                return $firmware;
            }
        );
    }
}
