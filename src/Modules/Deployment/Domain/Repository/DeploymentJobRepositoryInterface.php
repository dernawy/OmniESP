<?php

declare(strict_types=1);

namespace App\Modules\Deployment\Domain\Repository;

use App\Modules\Deployment\Domain\Entity\DeploymentJob;
use App\Modules\Deployment\Domain\Enum\DeploymentStatus;
use DateTimeImmutable;

interface DeploymentJobRepositoryInterface
{
    public function findById(string $id): ?DeploymentJob;

    /**
     * Returns queued deployment jobs, oldest first.
     *
     * @return list<DeploymentJob>
     */
    public function findQueued(int $limit = 50): array;

    /**
     * Returns jobs with the requested status, oldest first.
     *
     * @return list<DeploymentJob>
     */
    public function findByStatus(DeploymentStatus $status, int $limit = 50,): array;

    /**
     * Finds deployment history for a specific project and firmware.
     *
     * @return list<DeploymentJob>
     */
    public function findByProjectAndFirmware(string $projectId, string $firmwareId, int $limit = 100,): array;

    public function hasActiveByProjectAndFirmware(string $projectId, string $firmwareId): bool;

    /**
     * Finds and marks abandoned running deployments as failed.
     *
     * Only deployments whose updatedAt timestamp is older than the
     * supplied cutoff are eligible for recovery.
     *
     * The operation must be atomic and protect selected rows against
     * concurrent recovery workers.
     *
     * @return list<string> IDs of recovered deployments.
     */
    public function recoverStaleRunning(DateTimeImmutable $staleBefore, int $limit = 50,): array;

    /**
     * Atomically claims a queued job for execution.
     *
     * Returns null if the job does not exist or is no longer queued.
     */
    public function claimQueued(string $deploymentId): ?DeploymentJob;

    public function refreshHeartbeat(string $deploymentId): bool;

    public function succeedIfRunning(string $deploymentId): bool;

    public function failIfRunning(string $deploymentId, string $failureMessage,): bool;

    public function save(DeploymentJob $deploymentJob): void;
}
