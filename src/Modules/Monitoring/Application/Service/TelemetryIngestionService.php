<?php

declare(strict_types=1);

namespace App\Modules\Monitoring\Application\Service;

use App\Modules\Monitoring\Domain\Entity\DeviceTelemetryReading;
use App\Modules\Monitoring\Domain\Repository\DeviceTelemetryReadingRepositoryInterface;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use Symfony\Component\Uid\Uuid;

final readonly class TelemetryIngestionService
{
    public function __construct(
        private DeviceTelemetryReadingRepositoryInterface $readingRepository,
        private int $maximumFutureClockSkewSeconds = 300,
    ) {
        if (
            $this->maximumFutureClockSkewSeconds < 0
            || $this->maximumFutureClockSkewSeconds > 3600
        ) {
            throw new InvalidArgumentException(
                'Maximum future clock skew must be between 0 and 3600 seconds.'
            );
        }
    }

    /**
     * @throws \Exception
     */
    public function ingest(
        string $deviceId,
        string $metricName,
        float $value,
        ?string $unit,
        DateTimeImmutable $measuredAt,
        ?DateTimeImmutable $receivedAt = null,
    ): DeviceTelemetryReading {
        $this->assertValidDeviceId($deviceId);

        $receivedAt ??= new DateTimeImmutable('now', new DateTimeZone('UTC'));

        $latestAllowedMeasurement = $receivedAt->modify(
            sprintf('+%d seconds', $this->maximumFutureClockSkewSeconds)
        );

        if ($measuredAt > $latestAllowedMeasurement) {
            throw new InvalidArgumentException(
                'Telemetry measurement timestamp is too far in the future.'
            );
        }

        $reading = DeviceTelemetryReading::create(
            $deviceId,
            $metricName,
            $value,
            $unit,
            $measuredAt,
            $receivedAt,
        );

        $this->readingRepository->save($reading);

        return $reading;
    }

    public function getRecentReadings(
        string $deviceId,
        int $limit = 100,
    ): array {
        $this->assertValidDeviceId($deviceId);
        $this->assertValidLimit($limit);

        return $this->readingRepository->findRecentByDeviceId(
            $deviceId,
            $limit,
        );
    }

    public function getMetricHistory(
        string $deviceId,
        string $metricName,
        int $limit = 100,
    ): array {
        $this->assertValidDeviceId($deviceId);
        $this->assertValidLimit($limit);

        return $this->readingRepository->findByDeviceAndMetric(
            $deviceId,
            $metricName,
            $limit,
        );
    }

    private function assertValidDeviceId(string $deviceId): void
    {
        if (!Uuid::isValid($deviceId)) {
            throw new InvalidArgumentException(
                'Device ID must be a valid UUID.'
            );
        }
    }

    private function assertValidLimit(int $limit): void
    {
        if ($limit < 1 || $limit > 500) {
            throw new InvalidArgumentException(
                'Limit must be between 1 and 500.'
            );
        }
    }
}
