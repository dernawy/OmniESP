<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Application\Service;

use App\Modules\Firmware\Application\Contract\FirmwareArtifactStorageInterface;
use App\Modules\Firmware\Application\Contract\FirmwareTransactionInterface;
use App\Modules\Firmware\Application\DTO\FirmwareRecoveryCandidate;
use App\Modules\Firmware\Domain\Entity\Firmware;
use App\Modules\Firmware\Domain\Enum\FirmwareGenerationAttemptStatus;
use App\Modules\Firmware\Domain\Enum\FirmwareStatus;
use App\Modules\Firmware\Domain\Repository\FirmwareGenerationAttemptRepositoryInterface;
use App\Modules\Firmware\Domain\Repository\FirmwareRepositoryInterface;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationAttemptId;

/**
 * Recovers firmware generation attempts whose persisted leases have expired.
 *
 * Database state is updated transactionally. Filesystem cleanup happens
 * after the transaction commits because filesystem operations cannot be
 * rolled back with the database transaction.
 */
final readonly class FirmwareGenerationRecoveryService
{
    public function __construct(
        private FirmwareRepositoryInterface $firmwareRepository,
        private FirmwareArtifactStorageInterface $artifactStorage,
        private FirmwareTransactionInterface $transaction,
        private FirmwareRecoveryCandidateService $candidateService,
        private FirmwareGenerationAttemptRepositoryInterface $attemptRepository,
    ) {
    }

    /**
     * Recovers one expired generation attempt only when its worker is inactive.
     *
     * Returns false if either record has changed, either lease is still valid,
     * or the worker lock is currently held.
     */
    public function recover(FirmwareRecoveryCandidate $candidate): bool
    {
        $attemptId = new FirmwareGenerationAttemptId($candidate->attemptId);

        $lockAcquired = $this->artifactStorage->acquireWorkerLock(
            $candidate->firmwareId,
            $candidate->attemptId
        );

        if (!$lockAcquired) {
            return false;
        }

        try {
            $recovered = $this->transaction->transactional(
                function () use ($candidate, $attemptId): ?Firmware {
                    // Always lock Firmware first to preserve the global lock order.
                    $firmware = $this->firmwareRepository->findByIdForUpdate(
                        $candidate->firmwareId
                    );

                    if (
                        !$firmware instanceof Firmware
                        || $firmware->getStatus() !== FirmwareStatus::GENERATING
                        || $firmware->getGenerationAttemptId()?->equals($attemptId) !== true
                        || !$firmware->hasExpiredGenerationLease()
                    ) {
                        return null;
                    }

                    // Lock and validate the matching persisted attempt second.
                    $attempt = $this->attemptRepository->findByIdForUpdate(
                        $attemptId->getValue()
                    );

                    if (
                        $attempt === null
                        || $attempt->getFirmwareId() !== $firmware->getId()
                        || $attempt->getStatus() !== FirmwareGenerationAttemptStatus::GENERATING
                        || !$attempt->hasExpiredLease()
                    ) {
                        return null;
                    }

                    $attempt->fail(
                        'The firmware generation lease expired and the attempt was recovered.'
                    );
                    $firmware->failGeneration($attemptId);

                    $this->attemptRepository->save($attempt);
                    $this->firmwareRepository->save($firmware);

                    return $firmware;
                }
            );

            if ($recovered === null) {
                return false;
            }

            // The database transaction has committed. Delete only this attempt.
            $this->artifactStorage->delete(
                $candidate->firmwareId,
                $candidate->attemptId
            );

            return true;
        } finally {
            $this->artifactStorage->releaseWorkerLock(
                $candidate->firmwareId,
                $candidate->attemptId
            );
        }
    }

    /**
     * Recovers all currently discoverable expired generation attempts.
     *
     * @return array{
     *     examined: int,
     *     recovered: int,
     *     skipped: int
     * }
     */
    public function recoverExpiredAttempts(int $limit = 50): array
    {
        $candidates = $this->candidateService->findCandidates($limit);

        $recovered = 0;
        $skipped = 0;

        foreach ($candidates as $candidate) {
            if ($this->recover($candidate)) {
                ++$recovered;
            } else {
                ++$skipped;
            }
        }

        return [
            'examined' => count($candidates),
            'recovered' => $recovered,
            'skipped' => $skipped,
        ];
    }
}
