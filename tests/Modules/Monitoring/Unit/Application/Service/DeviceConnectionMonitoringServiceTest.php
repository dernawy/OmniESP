<?php

declare(strict_types=1);

namespace App\Tests\Modules\Monitoring\Unit\Application\Service;

use App\Modules\Monitoring\Application\Service\DeviceConnectionMonitoringService;
use App\Modules\Monitoring\Domain\Entity\DeviceConnection;
use App\Modules\Monitoring\Domain\Enum\DeviceConnectionStatus;
use App\Modules\Monitoring\Domain\Repository\DeviceConnectionRepositoryInterface;
use PHPUnit\Framework\TestCase;

final class DeviceConnectionMonitoringServiceTest extends TestCase
{
    private const DEVICE_ID = '01912345-6789-7abc-8def-012345678901';

    public function testItRecordsAHeartbeatForANewDevice(): void
    {
        $repository = $this->createMock(DeviceConnectionRepositoryInterface::class);

        $repository
            ->expects(self::once())
            ->method('findByDeviceId')
            ->with(self::DEVICE_ID)
            ->willReturn(null);

        $repository
            ->expects(self::once())
            ->method('save')
            ->with(self::callback(
                static fn (DeviceConnection $connection): bool =>
                    $connection->getDeviceId() === self::DEVICE_ID
                    && $connection->getStatus() === DeviceConnectionStatus::ONLINE,
            ));

        $service = new DeviceConnectionMonitoringService($repository);

        $connection = $service->recordHeartbeat(self::DEVICE_ID);

        self::assertSame(self::DEVICE_ID, $connection->getDeviceId());
        self::assertSame(DeviceConnectionStatus::ONLINE, $connection->getStatus());
    }

    public function testItUpdatesAnExistingConnection(): void
    {
        $connection = DeviceConnection::create(self::DEVICE_ID);

        $repository = $this->createMock(DeviceConnectionRepositoryInterface::class);

        $repository
            ->expects(self::once())
            ->method('findByDeviceId')
            ->with(self::DEVICE_ID)
            ->willReturn($connection);

        $repository
            ->expects(self::once())
            ->method('save')
            ->with($connection);

        $service = new DeviceConnectionMonitoringService($repository);

        $result = $service->recordHeartbeat(self::DEVICE_ID);

        self::assertSame($connection, $result);
        self::assertSame(DeviceConnectionStatus::ONLINE, $result->getStatus());
    }

    public function testItReturnsUnknownWhenNoConnectionExists(): void
    {
        $repository = $this->createMock(DeviceConnectionRepositoryInterface::class);

        $repository
            ->expects(self::once())
            ->method('findByDeviceId')
            ->with(self::DEVICE_ID)
            ->willReturn(null);

        $service = new DeviceConnectionMonitoringService($repository);

        self::assertSame(
            DeviceConnectionStatus::UNKNOWN,
            $service->getConnectionStatus(self::DEVICE_ID),
        );
    }

    public function testItReturnsTheExistingConnectionStatus(): void
    {
        $connection = DeviceConnection::create(self::DEVICE_ID);
        $connection->recordHeartbeat();

        $repository = $this->createMock(DeviceConnectionRepositoryInterface::class);

        $repository
            ->expects(self::once())
            ->method('findByDeviceId')
            ->with(self::DEVICE_ID)
            ->willReturn($connection);

        $service = new DeviceConnectionMonitoringService($repository);

        self::assertSame(
            DeviceConnectionStatus::ONLINE,
            $service->getConnectionStatus(self::DEVICE_ID),
        );
    }

    public function testItMarksStaleConnectionsOffline(): void
    {
        $connection = DeviceConnection::create(self::DEVICE_ID);
        $connection->recordHeartbeat(
            new \DateTimeImmutable('2026-12-18 09:00:00 UTC'),
        );

        $repository = $this->createMock(DeviceConnectionRepositoryInterface::class);

        $repository
            ->expects(self::once())
            ->method('findStaleOnlineConnections')
            ->willReturn([$connection]);

        $repository
            ->expects(self::once())
            ->method('save')
            ->with($connection);

        $service = new DeviceConnectionMonitoringService(
            $repository,
            120,
        );

        $marked = $service->markOfflineDevices(
            new \DateTimeImmutable('2026-12-18 09:05:00 UTC'),
        );

        self::assertSame(1, $marked);
        self::assertSame(
            DeviceConnectionStatus::OFFLINE,
            $connection->getStatus(),
        );
    }

    public function testItRejectsAnInvalidDeviceIdentifier(): void
    {
        $repository = $this->createMock(DeviceConnectionRepositoryInterface::class);

        $service = new DeviceConnectionMonitoringService($repository);

        $this->expectException(\InvalidArgumentException::class);

        $service->getConnectionStatus('invalid-device-id');
    }

    public function testItRejectsAnInvalidOfflineThreshold(): void
    {
        $repository = $this->createMock(DeviceConnectionRepositoryInterface::class);

        $this->expectException(\InvalidArgumentException::class);

        new DeviceConnectionMonitoringService($repository, 0);
    }
}
