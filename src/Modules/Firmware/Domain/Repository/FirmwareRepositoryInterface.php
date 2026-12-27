<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Domain\Repository;

use App\Modules\Firmware\Domain\Entity\Firmware;

interface FirmwareRepositoryInterface
{
    public function findById(string $id): ?Firmware;

    /**
     * Finds a firmware aggregate and acquires a pessimistic write lock.
     *
     * Must be called inside an active database transaction.
     */
    public function findByIdForUpdate(string $id): ?Firmware;

    public function findByProjectDeviceAndVersion(string $projectId, string $deviceId, string $version): ?Firmware;

    public function countActiveByProjectAndDevice(string $projectId, string $deviceId): int;

    /**
     * @return list<Firmware>
     */
    public function findByProject(string $projectId): array;

    /**
     * @return list<Firmware>
     */
    public function findByDevice(string $deviceId): array;

    /**
     * Finds generation attempts older than the supplied cutoff.
     *
     * @return list<Firmware>
     */
    public function findGeneratingBefore(\DateTimeImmutable $cutoff, int $limit = 50): array;

    /**
     * Finds generating firmware records whose persisted lease has expired.
     *
     * @return list<Firmware>
     */
    public function findGeneratingWithExpiredLease(\DateTimeImmutable $now, int $limit = 50): array;

    public function save(Firmware $firmware): void;

    public function remove(Firmware $firmware): void;
}
