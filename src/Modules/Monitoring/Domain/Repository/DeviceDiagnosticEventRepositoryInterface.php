<?php

declare(strict_types=1);

namespace App\Modules\Monitoring\Domain\Repository;

use App\Modules\Monitoring\Domain\Entity\DeviceDiagnosticEvent;
use App\Modules\Monitoring\Domain\Enum\DiagnosticSeverity;

interface DeviceDiagnosticEventRepositoryInterface
{
    public function findById(string $id): ?DeviceDiagnosticEvent;

    /**
     * Finds the most recent diagnostic events for a device.
     *
     * @return list<DeviceDiagnosticEvent>
     */
    public function findByDeviceId(string $deviceId, int $limit = 100,): array;

    /**
     * Finds the most recent unresolved diagnostic events for a device.
     *
     * @return list<DeviceDiagnosticEvent>
     */
    public function findUnresolvedByDeviceId(string $deviceId, int $limit = 100,): array;

    /**
     * Finds the most recent diagnostic events matching a severity.
     *
     * @return list<DeviceDiagnosticEvent>
     */
    public function findBySeverity(DiagnosticSeverity $severity, int $limit = 100,): array;

    public function save(DeviceDiagnosticEvent $event): void;
}
