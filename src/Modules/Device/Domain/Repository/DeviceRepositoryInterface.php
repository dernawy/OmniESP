<?php


declare(strict_types=1);

namespace App\Modules\Device\Domain\Repository;

use App\Modules\Device\Domain\Entity\Device;

/**
 * Defines persistence operations for logical project devices.
 */
interface DeviceRepositoryInterface
{
    public function findById(string $id): ?Device;

    public function findByIdForUpdate(string $id): ?Device;

    public function countByProject(string $projectId): int;

    /**
     * Finds a device belonging to a specific project.
     */
    public function findByIdAndProject(string $deviceId, string $projectId): ?Device;

    /**
     * Returns all devices belonging to a project.
     *
     * @return list<Device>
     */
    public function findByProject(string $projectId): array;

    /**
     * Returns active devices belonging to a project.
     *
     * @return list<Device>
     */
    public function findActiveByProject(string $projectId): array;

    public function save(Device $device): void;

    public function remove(Device $device): void;

    /**
     * Returns devices ordered by creation date, newest first.
     *
     * @param int $limit Maximum number of devices to return.
     * @param int $offset Number of devices to skip.
     *
     * @return list<Device>
     *
     * @throws \InvalidArgumentException When the limit or offset is invalid.
     */
    public function findAllOrderedByCreatedAt(int $limit = 50, int $offset = 0,): array;
}
