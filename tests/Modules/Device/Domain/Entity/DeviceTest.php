<?php

declare(strict_types=1);

namespace App\Tests\Modules\Device\Domain\Entity;

use App\Modules\Device\Domain\Entity\Device;
use App\Modules\Device\Domain\Enum\DeviceStatus;
use App\Modules\Device\Domain\ValueObject\DeviceName;
use DomainException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class DeviceTest extends TestCase
{
    private function createDevice(): Device
    {
        return Device::create(
            Uuid::v4()->toRfc4122(),
            new DeviceName('ESP32 Main Controller')
        );
    }

    public function testItCreatesDeviceInDraftStatus(): void
    {
        $device = $this->createDevice();

        self::assertNotEmpty($device->getId());
        self::assertSame(DeviceStatus::DRAFT, $device->getStatus());
        self::assertSame(
            'ESP32 Main Controller',
            $device->getName()->getValue()
        );
    }

    public function testItRejectsInvalidProjectIdentifier(): void
    {
        $this->expectException(DomainException::class);

        Device::create(
            'invalid-project-id',
            new DeviceName('ESP32')
        );
    }

    public function testItCanBeRenamedWhileEditable(): void
    {
        $device = $this->createDevice();

        $device->rename(new DeviceName('ESP32 Receiver'));

        self::assertSame('ESP32 Receiver', $device->getName()->getValue());
    }

    public function testItCanBeActivated(): void
    {
        $device = $this->createDevice();

        $device->activate();

        self::assertSame(DeviceStatus::ACTIVE, $device->getStatus());
        self::assertTrue($device->getStatus()->canReceiveAssignments());
    }

    public function testItCanBeDeactivated(): void
    {
        $device = $this->createDevice();
        $device->activate();

        $device->deactivate();

        self::assertSame(DeviceStatus::INACTIVE, $device->getStatus());
        self::assertFalse($device->getStatus()->canReceiveAssignments());
    }

    public function testItCanBeArchived(): void
    {
        $device = $this->createDevice();

        $device->archive();

        self::assertSame(DeviceStatus::ARCHIVED, $device->getStatus());
    }

    public function testArchivedDeviceCannotBeRenamed(): void
    {
        $device = $this->createDevice();
        $device->archive();

        $this->expectException(DomainException::class);

        $device->rename(new DeviceName('Updated Device'));
    }

    public function testItCannotBeActivatedTwice(): void
    {
        $device = $this->createDevice();
        $device->activate();

        $this->expectException(DomainException::class);

        $device->activate();
    }

    public function testItCannotBeDeactivatedUnlessActive(): void
    {
        $device = $this->createDevice();

        $this->expectException(DomainException::class);

        $device->deactivate();
    }
}
