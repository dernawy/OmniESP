<?php

declare(strict_types=1);

namespace App\Tests\Modules\Device\Infrastructure\Integration\ProjectConfiguration;

use App\Modules\Device\Domain\Entity\Device;
use App\Modules\Device\Domain\Enum\DeviceStatus;
use App\Modules\Device\Domain\Repository\DeviceRepositoryInterface;
use App\Modules\Device\Domain\ValueObject\DeviceName;
use App\Modules\Device\Infrastructure\Integration\ProjectConfiguration\DeviceReferenceValidator;
use DomainException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class DeviceReferenceValidatorTest extends TestCase
{
    private DeviceRepositoryInterface $deviceRepository;

    private DeviceReferenceValidator $validator;

    protected function setUp(): void
    {
        $this->deviceRepository = $this->createMock(
            DeviceRepositoryInterface::class
        );

        $this->validator = new DeviceReferenceValidator(
            $this->deviceRepository
        );
    }

    public function testItAcceptsAnActiveDeviceBelongingToProject(): void
    {
        $projectId = Uuid::v4()->toRfc4122();
        $device = $this->createActiveDevice($projectId);

        $this->deviceRepository
            ->expects(self::once())
            ->method('findByIdAndProject')
            ->with($device->getId(), $projectId)
            ->willReturn($device);

        $this->validator->assertBelongsToProject(
            $device->getId(),
            $projectId
        );

        self::assertSame(DeviceStatus::ACTIVE, $device->getStatus());
    }

    public function testItRejectsDeviceThatDoesNotBelongToProject(): void
    {
        $projectId = Uuid::v4()->toRfc4122();
        $deviceId = Uuid::v4()->toRfc4122();

        $this->deviceRepository
            ->expects(self::once())
            ->method('findByIdAndProject')
            ->with($deviceId, $projectId)
            ->willReturn(null);

        $this->expectException(DomainException::class);

        $this->validator->assertBelongsToProject($deviceId, $projectId);
    }

    public function testItRejectsDraftDevice(): void
    {
        $projectId = Uuid::v4()->toRfc4122();
        $device = $this->createDevice($projectId);

        $this->deviceRepository
            ->expects(self::once())
            ->method('findByIdAndProject')
            ->willReturn($device);

        $this->expectException(DomainException::class);

        $this->validator->assertBelongsToProject(
            $device->getId(),
            $projectId
        );
    }

    public function testItRejectsInactiveDevice(): void
    {
        $projectId = Uuid::v4()->toRfc4122();
        $device = $this->createDevice($projectId);
        $device->activate();
        $device->deactivate();

        $this->deviceRepository
            ->expects(self::once())
            ->method('findByIdAndProject')
            ->willReturn($device);

        $this->expectException(DomainException::class);

        $this->validator->assertBelongsToProject(
            $device->getId(),
            $projectId
        );
    }

    public function testItRejectsArchivedDevice(): void
    {
        $projectId = Uuid::v4()->toRfc4122();
        $device = $this->createDevice($projectId);
        $device->archive();

        $this->deviceRepository
            ->expects(self::once())
            ->method('findByIdAndProject')
            ->willReturn($device);

        $this->expectException(DomainException::class);

        $this->validator->assertBelongsToProject(
            $device->getId(),
            $projectId
        );
    }

    private function createDevice(string $projectId): Device
    {
        return Device::create(
            $projectId,
            new DeviceName('ESP32 Main Controller')
        );
    }

    private function createActiveDevice(string $projectId): Device
    {
        $device = $this->createDevice($projectId);
        $device->activate();

        return $device;
    }
}
