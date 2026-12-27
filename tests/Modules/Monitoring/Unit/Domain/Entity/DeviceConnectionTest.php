<?php

declare(strict_types=1);

namespace App\Tests\Modules\Monitoring\Unit\Domain\Entity;

use App\Modules\Monitoring\Domain\Entity\DeviceConnection;
use App\Modules\Monitoring\Domain\Enum\DeviceConnectionStatus;
use PHPUnit\Framework\TestCase;

final class DeviceConnectionTest extends TestCase
{
    private const DEVICE_ID = '01912345-6789-7abc-8def-012345678901';

    public function testItCreatesAnUnknownConnection(): void
    {
        $connection = DeviceConnection::create(self::DEVICE_ID);

        self::assertNotEmpty($connection->getId());
        self::assertSame(self::DEVICE_ID, $connection->getDeviceId());
        self::assertSame(
            DeviceConnectionStatus::UNKNOWN,
            $connection->getStatus(),
        );
        self::assertNull($connection->getLastHeartbeatAt());
        self::assertNotNull($connection->getCreatedAt());
        self::assertNotNull($connection->getUpdatedAt());
    }

    public function testItRejectsAnInvalidDeviceIdentifier(): void
    {
        $this->expectException(\DomainException::class);

        DeviceConnection::create('invalid-device-id');
    }

    public function testItRecordsAHeartbeatAndMarksTheDeviceOnline(): void
    {
        $connection = DeviceConnection::create(self::DEVICE_ID);
        $heartbeatAt = new \DateTimeImmutable('2026-12-18 10:00:00 UTC');

        $connection->recordHeartbeat($heartbeatAt);

        self::assertSame(
            DeviceConnectionStatus::ONLINE,
            $connection->getStatus(),
        );
        self::assertSame(
            $heartbeatAt,
            $connection->getLastHeartbeatAt(),
        );
        self::assertSame(
            $heartbeatAt,
            $connection->getUpdatedAt(),
        );
    }

    public function testItRejectsAnOlderHeartbeat(): void
    {
        $connection = DeviceConnection::create(self::DEVICE_ID);

        $connection->recordHeartbeat(
            new \DateTimeImmutable('2026-12-18 10:00:00 UTC'),
        );

        $this->expectException(\DomainException::class);

        $connection->recordHeartbeat(
            new \DateTimeImmutable('2026-12-18 09:59:59 UTC'),
        );
    }

    public function testItCanRecordAHeartbeatAfterBeingMarkedOffline(): void
    {
        $connection = DeviceConnection::create(self::DEVICE_ID);

        $connection->recordHeartbeat(
            new \DateTimeImmutable('2026-12-18 10:00:00 UTC'),
        );

        $connection->markOffline(
            new \DateTimeImmutable('2026-12-18 10:02:00 UTC'),
        );

        $newHeartbeatAt = new \DateTimeImmutable('2026-12-18 10:03:00 UTC');

        $connection->recordHeartbeat($newHeartbeatAt);

        self::assertSame(
            DeviceConnectionStatus::ONLINE,
            $connection->getStatus(),
        );
        self::assertSame(
            $newHeartbeatAt,
            $connection->getLastHeartbeatAt(),
        );
    }

    public function testItMarksTheConnectionOffline(): void
    {
        $connection = DeviceConnection::create(self::DEVICE_ID);

        $connection->recordHeartbeat(
            new \DateTimeImmutable('2026-12-18 10:00:00 UTC'),
        );

        $offlineAt = new \DateTimeImmutable('2026-12-18 10:02:00 UTC');

        $connection->markOffline($offlineAt);

        self::assertSame(
            DeviceConnectionStatus::OFFLINE,
            $connection->getStatus(),
        );
        self::assertSame(
            $offlineAt,
            $connection->getUpdatedAt(),
        );
        self::assertEquals(
            new \DateTimeImmutable('2026-12-18 10:00:00 UTC'),
            $connection->getLastHeartbeatAt(),
        );
    }

    public function testItRejectsAnOfflineTimestampBeforeTheLastHeartbeat(): void
    {
        $connection = DeviceConnection::create(self::DEVICE_ID);

        $connection->recordHeartbeat(
            new \DateTimeImmutable('2026-12-18 10:00:00 UTC'),
        );

        $this->expectException(\DomainException::class);

        $connection->markOffline(
            new \DateTimeImmutable('2026-12-18 09:59:59 UTC'),
        );
    }
}
