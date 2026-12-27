<?php

declare(strict_types=1);

namespace App\Tests\Modules\Monitoring\Unit\Domain\Entity;

use App\Modules\Monitoring\Domain\Entity\DeviceTelemetryReading;
use PHPUnit\Framework\TestCase;

final class DeviceTelemetryReadingTest extends TestCase
{
    private const DEVICE_ID = '01912345-6789-7abc-8def-012345678901';

    public function testItCreatesATelemetryReading(): void
    {
        $measuredAt = new \DateTimeImmutable('2026-12-18 10:00:00 UTC');
        $receivedAt = new \DateTimeImmutable('2026-12-18 10:00:05 UTC');

        $reading = DeviceTelemetryReading::create(
            self::DEVICE_ID,
            'temperature',
            23.5,
            '°C',
            $measuredAt,
            $receivedAt,
        );

        self::assertNotEmpty($reading->getId());
        self::assertSame(self::DEVICE_ID, $reading->getDeviceId());
        self::assertSame('temperature', $reading->getMetricName());
        self::assertSame(23.5, $reading->getValue());
        self::assertSame('°C', $reading->getUnit());
        self::assertSame($measuredAt, $reading->getMeasuredAt());
        self::assertSame($receivedAt, $reading->getReceivedAt());
    }

    public function testItUsesTheMeasuredAtTimestampWhenReceivedAtIsOmitted(): void
    {
        $measuredAt = new \DateTimeImmutable('2026-12-18 10:00:00 UTC');

        $reading = DeviceTelemetryReading::create(
            self::DEVICE_ID,
            'temperature',
            23.5,
            null,
            $measuredAt,
        );

        self::assertSame($measuredAt, $reading->getMeasuredAt());
        self::assertNotNull($reading->getReceivedAt());
    }

    public function testItRejectsAnInvalidDeviceIdentifier(): void
    {
        $this->expectException(\DomainException::class);

        DeviceTelemetryReading::create(
            'invalid-device-id',
            'temperature',
            23.5,
            '°C',
            new \DateTimeImmutable(),
        );
    }

    public function testItRejectsAnInvalidMetricName(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        DeviceTelemetryReading::create(
            self::DEVICE_ID,
            'Temperature',
            23.5,
            '°C',
            new \DateTimeImmutable(),
        );
    }

    public function testItRejectsAnEmptyMetricName(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        DeviceTelemetryReading::create(
            self::DEVICE_ID,
            '',
            23.5,
            '°C',
            new \DateTimeImmutable(),
        );
    }

    public function testItRejectsANonFiniteValue(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        DeviceTelemetryReading::create(
            self::DEVICE_ID,
            'temperature',
            INF,
            '°C',
            new \DateTimeImmutable(),
        );
    }

    public function testItRejectsNanValues(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        DeviceTelemetryReading::create(
            self::DEVICE_ID,
            'temperature',
            NAN,
            '°C',
            new \DateTimeImmutable(),
        );
    }

    public function testItRejectsAnEmptyUnit(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        DeviceTelemetryReading::create(
            self::DEVICE_ID,
            'temperature',
            23.5,
            '   ',
            new \DateTimeImmutable(),
        );
    }

    public function testItRejectsAUnitLongerThanThirtyTwoCharacters(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        DeviceTelemetryReading::create(
            self::DEVICE_ID,
            'temperature',
            23.5,
            str_repeat('a', 33),
            new \DateTimeImmutable(),
        );
    }

    public function testItRejectsControlCharactersInTheUnit(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        DeviceTelemetryReading::create(
            self::DEVICE_ID,
            'temperature',
            23.5,
            "degree\nCelsius",
            new \DateTimeImmutable(),
        );
    }
}
