<?php

declare(strict_types=1);

namespace App\Tests\Modules\Device\Application\Service;

use App\Modules\Device\Application\Contract\ProjectReferenceValidatorInterface;
use App\Modules\Device\Application\Service\DeviceManagementService;
use App\Modules\Device\Domain\Entity\Device;
use App\Modules\Device\Domain\Enum\DeviceStatus;
use App\Modules\Device\Domain\Repository\DeviceRepositoryInterface;
use App\Modules\Device\Domain\ValueObject\DeviceName;
use App\Modules\Project\Application\Contract\ProjectTransactionInterface;
use DomainException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class DeviceManagementServiceTest extends TestCase
{
    private DeviceRepositoryInterface $deviceRepository;

    private ProjectReferenceValidatorInterface $projectValidator;

    private DeviceManagementService $service;
    private ProjectTransactionInterface $transaction;

    protected function setUp(): void
    {
        $this->deviceRepository = $this->createMock(
            DeviceRepositoryInterface::class
        );

        $this->projectValidator = $this->createMock(
            ProjectReferenceValidatorInterface::class
        );
        $this->transaction = $this->createMock(ProjectTransactionInterface::class);
        $this->transaction->method('transactional')->willReturnCallback(static fn (callable $operation): mixed => $operation());

        $this->service = new DeviceManagementService(
            $this->deviceRepository,
            $this->projectValidator,
            $this->transaction,
        );
    }

    public function testItCreatesAndPersistsDevice(): void
    {
        $projectId = Uuid::v4()->toRfc4122();
        $name = new DeviceName('ESP32 Main Controller');

        $this->projectValidator
            ->expects(self::once())
            ->method('lockExistingProject')
            ->with($projectId);

        $this->deviceRepository
            ->expects(self::once())
            ->method('save')
            ->with(self::callback(
                static fn (Device $device): bool =>
                    $device->getProjectId() === $projectId
                    && $device->getStatus() === DeviceStatus::DRAFT
            ));

        $device = $this->service->create($projectId, $name);

        self::assertSame($projectId, $device->getProjectId());
        self::assertSame(
            'ESP32 Main Controller',
            $device->getName()->getValue()
        );
    }

    public function testItRejectsInvalidProjectIdentifier(): void
    {
        $this->projectValidator
            ->expects(self::never())
            ->method('lockExistingProject');

        $this->deviceRepository
            ->expects(self::never())
            ->method('save');

        $this->expectException(DomainException::class);

        $this->service->create(
            'invalid-id',
            new DeviceName('ESP32')
        );
    }

    public function testItDoesNotCreateDeviceForUnknownProject(): void
    {
        $projectId = Uuid::v4()->toRfc4122();

        $this->projectValidator
            ->expects(self::once())
            ->method('lockExistingProject')
            ->with($projectId)
            ->willThrowException(new DomainException('Project not found.'));

        $this->deviceRepository
            ->expects(self::never())
            ->method('save');

        $this->expectException(DomainException::class);

        $this->service->create(
            $projectId,
            new DeviceName('ESP32')
        );
    }

    public function testItRejectsCreatingMoreThanThreeDevicesInAProject(): void
    {
        $projectId = Uuid::v4()->toRfc4122();
        $this->projectValidator->expects(self::once())->method('lockExistingProject')->with($projectId);
        $this->deviceRepository->expects(self::once())->method('countByProject')->with($projectId)->willReturn(3);
        $this->deviceRepository->expects(self::never())->method('save');
        $this->expectException(DomainException::class);
        $this->service->create($projectId, new DeviceName('Fourth Device'));
    }

    public function testItFindsDeviceById(): void
    {
        $deviceId = Uuid::v4()->toRfc4122();
        $device = $this->createDevice();

        $this->deviceRepository
            ->expects(self::once())
            ->method('findById')
            ->with($deviceId)
            ->willReturn($device);

        self::assertSame($device, $this->service->getById($deviceId));
    }

    public function testItFindsDeviceByIdAndProject(): void
    {
        $deviceId = Uuid::v4()->toRfc4122();
        $projectId = Uuid::v4()->toRfc4122();
        $device = $this->createDevice($projectId);

        $this->deviceRepository
            ->expects(self::once())
            ->method('findByIdAndProject')
            ->with($deviceId, $projectId)
            ->willReturn($device);

        self::assertSame(
            $device,
            $this->service->getByIdAndProject($deviceId, $projectId)
        );
    }

    public function testItListsProjectDevices(): void
    {
        $projectId = Uuid::v4()->toRfc4122();
        $devices = [$this->createDevice($projectId)];

        $this->deviceRepository
            ->expects(self::once())
            ->method('findByProject')
            ->with($projectId)
            ->willReturn($devices);

        self::assertSame($devices, $this->service->listByProject($projectId));
    }

    public function testItListsActiveProjectDevices(): void
    {
        $projectId = Uuid::v4()->toRfc4122();
        $devices = [$this->createActiveDevice($projectId)];

        $this->deviceRepository
            ->expects(self::once())
            ->method('findActiveByProject')
            ->with($projectId)
            ->willReturn($devices);

        self::assertSame(
            $devices,
            $this->service->listActiveByProject($projectId)
        );
    }

    public function testItRenamesAndPersistsDevice(): void
    {
        $device = $this->createDevice();

        $this->deviceRepository
            ->expects(self::once())
            ->method('findByIdAndProject')
            ->with($device->getId(), $device->getProjectId())
            ->willReturn($device);

        $this->deviceRepository
            ->expects(self::once())
            ->method('save')
            ->with($device);

        $this->service->rename(
            $device->getId(),
            $device->getProjectId(),
            new DeviceName('ESP32 Receiver')
        );

        self::assertSame('ESP32 Receiver', $device->getName()->getValue());
    }

    public function testItActivatesAndPersistsDevice(): void
    {
        $device = $this->createDevice();

        $this->deviceRepository
            ->expects(self::once())
            ->method('findByIdAndProject')
            ->willReturn($device);

        $this->deviceRepository
            ->expects(self::once())
            ->method('save')
            ->with($device);

        $this->service->activate($device->getId(), $device->getProjectId());

        self::assertSame(DeviceStatus::ACTIVE, $device->getStatus());
    }

    public function testItDeactivatesAndPersistsDevice(): void
    {
        $device = $this->createActiveDevice();

        $this->deviceRepository
            ->expects(self::once())
            ->method('findByIdAndProject')
            ->willReturn($device);

        $this->deviceRepository
            ->expects(self::once())
            ->method('save')
            ->with($device);

        $this->service->deactivate($device->getId(), $device->getProjectId());

        self::assertSame(DeviceStatus::INACTIVE, $device->getStatus());
    }

    public function testItArchivesAndPersistsDevice(): void
    {
        $device = $this->createDevice();

        $this->deviceRepository
            ->expects(self::once())
            ->method('findByIdAndProject')
            ->willReturn($device);

        $this->deviceRepository
            ->expects(self::once())
            ->method('save')
            ->with($device);

        $this->service->archive($device->getId(), $device->getProjectId());

        self::assertSame(DeviceStatus::ARCHIVED, $device->getStatus());
    }

    private function createDevice(?string $projectId = null): Device
    {
        return Device::create(
            $projectId ?? Uuid::v4()->toRfc4122(),
            new DeviceName('ESP32 Main Controller')
        );
    }

    private function createActiveDevice(?string $projectId = null): Device
    {
        $device = $this->createDevice($projectId);
        $device->activate();

        return $device;
    }
}
