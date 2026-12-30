<?php

declare(strict_types=1);

namespace App\Modules\Build\Domain\Repository;

use App\Modules\Build\Domain\Entity\BuildJob;
use App\Modules\Build\Domain\Enum\BuildStatus;

interface BuildJobRepositoryInterface
{
    public function findById(string $id): ?BuildJob;

    /** @return list<BuildJob> */
    public function findRecentBySubmitter(string $userId, int $limit = 10): array;

    /** @return list<BuildJob> */
    public function findActiveBySubmitter(string $userId, int $limit = 20): array;

    /** @return list<BuildJob> */
    public function findRecentByProjectAndFirmware(string $projectId, string $firmwareId, int $limit = 20): array;

    public function countByProjectAndFirmware(string $projectId, string $firmwareId): int;

    /** @return list<BuildJob> */
    public function findAllByProjectAndFirmware(string $projectId, string $firmwareId, int $limit = 500): array;

    public function hasActiveByProjectAndFirmware(string $projectId, string $firmwareId): bool;

    /**
    - Returns queued jobs ordered from oldest to newest.
    -
    - @return list<BuildJob>
     */
    public function findQueued(int $limit = 50): array;
    /**
    - Returns jobs with the specified status.
    -
    - @return list<BuildJob>
     */
    public function findByStatus(BuildStatus $status, int $limit = 50,): array;

    public function save(BuildJob $buildJob): void;

    /**
     * Finds successful builds for a specific project and firmware.
     *
     * @return list<BuildJob>
     */
    public function findSuccessfulByProjectAndFirmware(string $projectId, string $firmwareId, int $limit = 100,): array;

    /**
     * Atomically claims a queued build job for execution.
     *
     * The implementation must lock the database row, verify that the job
     * is still QUEUED, transition it to RUNNING, and persist the change
     * inside one transaction.
     *
     * Returns null if the job does not exist or has already been claimed.
     */
    public function claimQueued(string $id): ?BuildJob;

    /**
     * Recovers stale RUNNING jobs by transitioning them to terminal FAILED.
     *
     * The implementation must lock each candidate and recheck its status
     * and start time inside a transaction. Recovered jobs must not be
     * automatically returned to QUEUED.
     *
     * @return list<BuildJob>
     */
    public function recoverStaleRunning(\DateTimeImmutable $cutoff, int $limit = 50): array;
}
