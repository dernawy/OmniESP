<?php

declare(strict_types=1);

namespace App\Tests\Modules\Monitoring\Unit\Application\Service;

use App\Modules\Monitoring\Application\Service\TelemetryIngestionService;
use App\Modules\Monitoring\Domain\Entity\DeviceTelemetryReading;
use App\Modules\Monitoring\Domain\Repository\DeviceTelemetryReadingRepositoryInterface;
use PHPUnit\Framework\TestCase;

final class TelemetryIngestionServiceTest extends TestCase
{
    private const DEVICE_ID = '01912345-6789-7abc-8def-012345678901';

    public function testItIngestsATelemetryReading(): void
    {
        $measuredAt = new \DateTimeImmutable('2026-12-18 10:00:00 UTC');
        $receivedAt = new \DateTimeImmutable('2026-12-18 10:00:05 UTC');

        $repository = $this->createMock(DeviceTelemetryReadingRepositoryInterface::class);

        $repository
            ->expects(self::once())
            ->method('save')
            ->with(self::callback(
                static fn (DeviceTelemetryReading $reading): bool =>
                    $reading->getDeviceId() === self::DEVICE_ID
                    && $reading->getMetricName() === 'temperature'
                    && $reading->getValue() === 23.5,
            ));

        $service = new TelemetryIngestionService($repository);

        $reading = $service->ingest(
            self::DEVICE_ID,
            'temperature',
            23.5,
            '°C',
            $measuredAt,
            $receivedAt,
        );

        self::assertSame(self::DEVICE_ID, $reading->getDeviceId());
        self::assertSame('temperature', $reading->getMetricName());
        self::assertSame(23.5, $reading->getValue());
    }

    public function testItRejectsAnInvalidDeviceIdentifier(): void
    {
        $repository = $this->createMock(DeviceTelemetryReadingRepositoryInterface::class);

        $service = new TelemetryIngestionService($repository);

        $this->expectException(\InvalidArgumentException::class);

        $service->ingest(
            'invalid-device-id',
            'temperature',
            23.5,
            '°C',
            new \DateTimeImmutable(),
        );
    }

    public function testItRejectsAMeasurementTooFarInTheFuture(): void
    {
        $repository = $this->createMock(DeviceTelemetryReadingRepositoryInterface::class);

        $service = new TelemetryIngestionService($repository);

        $receivedAt = new \DateTimeImmutable('2026-12-18 10:00:00 UTC');
        $measuredAt = new \DateTimeImmutable('2026-12-18 10:10:00 UTC');

        $this->expectException(\InvalidArgumentException::class);

        $service->ingest(
            self::DEVICE_ID,
            'temperature',
            23.5,
            '°C',
            $measuredAt,
            $receivedAt,
        );
    }

    public function testItReturnsRecentReadings(): void
    {
        $reading = DeviceTelemetryReading::create(
            self::DEVICE_ID,
            'temperature',
            23.5,
            '°C',
            new \DateTimeImmutable(),
        );

        $repository = $this->createMock(DeviceTelemetryReadingRepositoryInterface::class);

        $repository
            ->expects(self::once())
            ->method('findRecentByDeviceId')
            ->with(self::DEVICE_ID, 20)
            ->willReturn([$reading]);

        $service = new TelemetryIngestionService($repository);

        self::assertSame(
            [$reading],
            $service->getRecentReadings(self::DEVICE_ID, 20),
        );
    }

    public function testItReturnsMetricHistory(): void
    {
        $reading = DeviceTelemetryReading::create(
            self::DEVICE_ID,
            'temperature',
            23.5,
            '°C',
            new \DateTimeImmutable(),
        );

        $repository = $this->createMock(DeviceTelemetryReadingRepositoryInterface::class);

        $repository
            ->expects(self::once())
            ->method('findByDeviceAndMetric')
            ->with(self::DEVICE_ID, 'temperature', 10)
            ->willReturn([$reading]);

        $service = new TelemetryIngestionService($repository);

        self::assertSame(
            [$reading],
            $service->getMetricHistory(self::DEVICE_ID, 'temperature', 10),
        );
    }

    public function testItRejectsAnInvalidReadingLimit(): void
    {
        $repository = $this->createMock(DeviceTelemetryReadingRepositoryInterface::class);

        $service = new TelemetryIngestionService($repository);

        $this->expectException(\InvalidArgumentException::class);

        $service->getRecentReadings(self::DEVICE_ID, 0);
    }
}
