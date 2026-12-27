<?php

declare(strict_types=1);

namespace App\Modules\Monitoring\Domain\Repository;

use App\Modules\Monitoring\Domain\Entity\DeviceConnection;

interface DeviceConnectionRepositoryInterface
{
    public function findById(string $id): ?DeviceConnection;

    public function findByDeviceId(string $deviceId): ?DeviceConnection;

    /**
     * Finds online connections whose last heartbeat is at or before
     * the supplied cutoff.
     *
     * @return list<DeviceConnection>
     */
    public function findStaleOnlineConnections(\DateTimeImmutable $cutoff, int $limit = 100,): array;

    public function save(DeviceConnection $connection): void;
}
