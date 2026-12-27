<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Application\Service;

use App\Modules\Firmware\Application\DTO\FirmwareRecoveryCandidate;
use App\Modules\Firmware\Domain\Repository\FirmwareRepositoryInterface;

/**
 * Discovers firmware generation attempts whose persisted leases have expired.
 *
 * This service does not delete files or modify firmware records.
 * Recovery is performed separately after locking and rechecking the record.
 */
final readonly class FirmwareRecoveryCandidateService
{
    public function __construct(
        private FirmwareRepositoryInterface $firmwareRepository,
    ) {
    }

    /**
     * Finds generation attempts with expired leases.
     *
     * @return list<FirmwareRecoveryCandidate>
     *
     * @throws \InvalidArgumentException When the limit is outside its allowed range.
     */
    public function findCandidates(int $limit = 50): array
    {
        if ($limit < 1 || $limit > 500) {
            throw new \InvalidArgumentException(
                'The recovery candidate limit must be between 1 and 500.'
            );
        }

        $now = new \DateTimeImmutable();

        $firmwares = $this->firmwareRepository->findGeneratingWithExpiredLease(
            $now,
            $limit
        );

        $candidates = [];

        foreach ($firmwares as $firmware) {
            $attemptId = $firmware->getGenerationAttemptId();
            $startedAt = $firmware->getGenerationStartedAt();
            $heartbeatAt = $firmware->getGenerationHeartbeatAt();
            $leaseExpiresAt = $firmware->getGenerationLeaseExpiresAt();

            if (
                $attemptId === null
                || $startedAt === null
                || $heartbeatAt === null
                || $leaseExpiresAt === null
                || $leaseExpiresAt > $now
            ) {
                continue;
            }

            $candidates[] = new FirmwareRecoveryCandidate(
                $firmware->getId(),
                $firmware->getProjectId(),
                $firmware->getDeviceId(),
                $attemptId->getValue(),
                $startedAt,
                $heartbeatAt,
                $leaseExpiresAt
            );
        }

        return $candidates;
    }
}
