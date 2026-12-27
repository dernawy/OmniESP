<?php

namespace App\Tests\Modules\Deployment\Integration\Reference;

use App\Modules\Build\Domain\Entity\BuildJob;
use App\Modules\Build\Domain\Enum\BuildStatus;
use App\Modules\Build\Domain\Repository\BuildJobRepositoryInterface;
use App\Modules\Device\Domain\Entity\Device;
use App\Modules\Device\Domain\Repository\DeviceRepositoryInterface;
use App\Modules\Device\Domain\ValueObject\DeviceName;
use App\Modules\Deployment\Domain\Enum\DeploymentStrategy;
use App\Modules\Deployment\Infrastructure\Integration\Reference\DeploymentReferenceValidator;
use App\Modules\Firmware\Domain\Entity\Firmware;
use App\Modules\Firmware\Domain\Enum\FirmwareStatus;
use App\Modules\Firmware\Domain\Repository\FirmwareRepositoryInterface;
use PHPUnit\Framework\TestCase;

final class DeploymentReferenceValidatorTest extends TestCase
{
    private const PROJECT_ID = '01900000-0000-7000-8000-000000000001';
    private const DEVICE_ID = '01900000-0000-7000-8000-000000000002';
    private const FIRMWARE_ID = '01900000-0000-7000-8000-000000000003';
    private const BUILD_ID = '01900000-0000-7000-8000-000000000004';

    private function createActiveDevice(): Device
    {
        $device = Device::create(
            self::PROJECT_ID,
            new DeviceName('Deployment test device'),
        );

        $device->activate();

        return $device;
    }

    private function createGeneratedFirmware(): Firmware
    {
        $firmware = Firmware::create(
            self::PROJECT_ID,
            self::DEVICE_ID,
            'Deployment test firmware',
            new \App\Modules\Firmware\Domain\ValueObject\FirmwareVersion('1.0.0'),
        );

        $property = new \ReflectionProperty(Firmware::class, 'status');
        $property->setValue($firmware, FirmwareStatus::GENERATED);

        return $firmware;
    }

    private function createValidator(
        DeviceRepositoryInterface $devices,
        FirmwareRepositoryInterface $firmwares,
        BuildJobRepositoryInterface $builds,
    ): DeploymentReferenceValidator {
        return new DeploymentReferenceValidator(
            $devices,
            $firmwares,
            $builds,
        );
    }

    public function testItAcceptsValidDeploymentReferences(): void
    {
        $device = $this->createActiveDevice();
        $firmware = $this->createGeneratedFirmware();

        $build = $this->createMock(BuildJob::class);

        $build->method('getProjectId')->willReturn(self::PROJECT_ID);
        $build->method('getFirmwareId')->willReturn(self::FIRMWARE_ID);
        $build->method('getStatus')->willReturn(BuildStatus::SUCCEEDED);

        $devices = $this->createMock(DeviceRepositoryInterface::class);
        $firmwares = $this->createMock(FirmwareRepositoryInterface::class);
        $builds = $this->createMock(BuildJobRepositoryInterface::class);

        $devices
            ->method('findByIdAndProject')
            ->with(self::DEVICE_ID, self::PROJECT_ID)
            ->willReturn($device);

        $firmwares
            ->method('findById')
            ->with(self::FIRMWARE_ID)
            ->willReturn($firmware);

        $builds
            ->method('findById')
            ->with(self::BUILD_ID)
            ->willReturn($build);

        $validator = $this->createValidator($devices, $firmwares, $builds);

        $validator->validate(
            self::PROJECT_ID,
            self::DEVICE_ID,
            self::FIRMWARE_ID,
            self::BUILD_ID,
            DeploymentStrategy::OTA,
        );

        self::assertTrue(true);
    }

    public function testItRejectsADeviceNotBelongingToTheProject(): void
    {
        $devices = $this->createMock(DeviceRepositoryInterface::class);
        $firmwares = $this->createMock(FirmwareRepositoryInterface::class);
        $builds = $this->createMock(BuildJobRepositoryInterface::class);

        $devices
            ->method('findByIdAndProject')
            ->willReturn(null);

        $validator = $this->createValidator($devices, $firmwares, $builds);

        $this->expectException(\DomainException::class);

        $validator->validate(
            self::PROJECT_ID,
            self::DEVICE_ID,
            self::FIRMWARE_ID,
            self::BUILD_ID,
            DeploymentStrategy::OTA,
        );
    }

    public function testItRejectsADeviceThatIsNotActive(): void
    {
        $device = Device::create(
            self::PROJECT_ID,
            new DeviceName('Draft device'),
        );

        $devices = $this->createMock(DeviceRepositoryInterface::class);
        $firmwares = $this->createMock(FirmwareRepositoryInterface::class);
        $builds = $this->createMock(BuildJobRepositoryInterface::class);

        $devices
            ->method('findByIdAndProject')
            ->willReturn($device);

        $validator = $this->createValidator($devices, $firmwares, $builds);

        $this->expectException(\DomainException::class);

        $validator->validate(
            self::PROJECT_ID,
            self::DEVICE_ID,
            self::FIRMWARE_ID,
            self::BUILD_ID,
            DeploymentStrategy::OTA,
        );
    }

    public function testItRejectsAMissingFirmware(): void
    {
        $devices = $this->createMock(DeviceRepositoryInterface::class);
        $firmwares = $this->createMock(FirmwareRepositoryInterface::class);
        $builds = $this->createMock(BuildJobRepositoryInterface::class);

        $devices
            ->method('findByIdAndProject')
            ->willReturn($this->createActiveDevice());

        $firmwares
            ->method('findById')
            ->willReturn(null);

        $validator = $this->createValidator($devices, $firmwares, $builds);

        $this->expectException(\DomainException::class);

        $validator->validate(
            self::PROJECT_ID,
            self::DEVICE_ID,
            self::FIRMWARE_ID,
            self::BUILD_ID,
            DeploymentStrategy::OTA,
        );
    }

    public function testItRejectsAMissingBuildJob(): void
    {
        $devices = $this->createMock(DeviceRepositoryInterface::class);
        $firmwares = $this->createMock(FirmwareRepositoryInterface::class);
        $builds = $this->createMock(BuildJobRepositoryInterface::class);

        $devices
            ->method('findByIdAndProject')
            ->willReturn($this->createActiveDevice());

        $firmwares
            ->method('findById')
            ->willReturn($this->createGeneratedFirmware());

        $builds
            ->method('findById')
            ->willReturn(null);

        $validator = $this->createValidator($devices, $firmwares, $builds);

        $this->expectException(\DomainException::class);

        $validator->validate(
            self::PROJECT_ID,
            self::DEVICE_ID,
            self::FIRMWARE_ID,
            self::BUILD_ID,
            DeploymentStrategy::OTA,
        );
    }
}
