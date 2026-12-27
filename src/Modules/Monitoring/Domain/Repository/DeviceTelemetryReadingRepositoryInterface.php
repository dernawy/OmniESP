<?php

declare(strict_types=1);

namespace App\Modules\Monitoring\Domain\Repository;

use App\Modules\Monitoring\Domain\Entity\DeviceTelemetryReading;

interface DeviceTelemetryReadingRepositoryInterface
{
    public function findById(string $id): ?DeviceTelemetryReading;

    public function findLatestByDeviceAndMetric(string $deviceId, string $metricName,): ?DeviceTelemetryReading;

    /**
     * @return list<DeviceTelemetryReading>
     */
    public function findByDeviceAndMetricBetween(string $deviceId, string $metricName, \DateTimeImmutable $from, \DateTimeImmutable $to, int $limit = 100,): array;

    /**
     * @return list<DeviceTelemetryReading>
     */
    public function findLatestByDevice(string $deviceId, int $limit = 100,): array;

    /**
     * @return list<DeviceTelemetryReading>
     */
    public function findRecentByDeviceId(string $deviceId, int $limit = 100,): array;

    /**
     * @return list<DeviceTelemetryReading>
     */
    public function findByDeviceAndMetric(string $deviceId, string $metricName, int $limit = 100,): array;

    public function save(DeviceTelemetryReading $reading): void;
}
