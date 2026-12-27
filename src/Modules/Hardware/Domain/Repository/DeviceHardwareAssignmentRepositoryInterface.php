<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Domain\Repository;

use App\Modules\Hardware\Domain\Entity\DeviceHardwareAssignment;

interface DeviceHardwareAssignmentRepositoryInterface
{
    public function findById(string $id): ?DeviceHardwareAssignment;

    /**
     * Returns the primary hardware assignment for a device.
     */
    public function findByDeviceId(string $deviceId): ?DeviceHardwareAssignment;

    /**
     * Returns all hardware assignments belonging to a project.
     *
     * @return list<DeviceHardwareAssignment>
     */
    public function findByProjectId(string $projectId): array;

    public function save(DeviceHardwareAssignment $assignment): void;

    public function remove(DeviceHardwareAssignment $assignment): void;
}
