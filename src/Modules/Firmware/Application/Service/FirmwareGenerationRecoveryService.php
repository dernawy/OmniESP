<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Application\Service;

use App\Modules\Firmware\Application\Contract\FirmwareArtifactStorageInterface;
use App\Modules\Firmware\Application\Contract\FirmwareTransactionInterface;
use App\Modules\Firmware\Application\DTO\FirmwareRecoveryCandidate;
use App\Modules\Firmware\Domain\Entity\Firmware;
use App\Modules\Firmware\Domain\Enum\FirmwareStatus;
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
    ) {
    }

    /**
     * Recovers one expired generation attempt only when its worker is inactive.
     *
     * Returns false if the attempt has changed, its lease is still valid,
     * or its worker lock is currently held.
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

                    $firmware->failGeneration($attemptId);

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
    public function recoverExpiredAttempts(
        int $limit = 50
    ): array {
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
