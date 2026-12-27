<?php

declare(strict_types=1);

namespace App\Tests\Modules\Hardware\Unit\Application\Service;


use App\Modules\Hardware\Application\Service\DeviceHardwareAssignmentManagementService;
use App\Modules\Hardware\Domain\Entity\DeviceHardwareAssignment;
use App\Modules\Hardware\Domain\Entity\HardwareModel;
use App\Modules\Hardware\Domain\Repository\DeviceHardwareAssignmentRepositoryInterface;
use App\Modules\Hardware\Domain\Repository\HardwareModelRepositoryInterface;

use App\Modules\ProjectConfiguration\Application\Contract\DeviceReferenceValidatorInterface;
use App\Modules\ProjectConfiguration\Application\Contract\ProjectReferenceValidatorInterface;
use PHPUnit\Framework\TestCase;

final class DeviceHardwareAssignmentManagementServiceTest extends TestCase
{
    private DeviceHardwareAssignmentRepositoryInterface $assignmentRepository;
    private HardwareModelRepositoryInterface $hardwareModelRepository;
    private ProjectReferenceValidatorInterface $projectValidator;
    private DeviceReferenceValidatorInterface $deviceValidator;

    private DeviceHardwareAssignmentManagementService $service;

    private string $projectId;
    private string $deviceId;
    private string $hardwareModelId;

    protected function setUp(): void
    {
        $this->projectId = '11111111-1111-4111-8111-111111111111';
        $this->deviceId = '22222222-2222-4222-8222-222222222222';
        $this->hardwareModelId = '33333333-3333-4333-8333-333333333333';

        $this->assignmentRepository = $this->createMock(
            DeviceHardwareAssignmentRepositoryInterface::class,
        );

        $this->hardwareModelRepository = $this->createMock(
            HardwareModelRepositoryInterface::class,
        );

        $this->projectValidator = $this->createMock(
            ProjectReferenceValidatorInterface::class,
        );

        $this->deviceValidator = $this->createMock(
            DeviceReferenceValidatorInterface::class,
        );

        $this->service = new DeviceHardwareAssignmentManagementService(
            $this->assignmentRepository,
            $this->hardwareModelRepository,
            $this->projectValidator,
            $this->deviceValidator,
        );
    }

    public function testItCreatesANewHardwareAssignment(): void
    {
        $hardwareModel = $this->createMock(HardwareModel::class);
        $hardwareModel->method('isActive')->willReturn(true);

        $this->hardwareModelRepository
            ->expects(self::once())
            ->method('findById')
            ->with($this->hardwareModelId)
            ->willReturn($hardwareModel);

        $this->assignmentRepository
            ->expects(self::once())
            ->method('findByDeviceId')
            ->with($this->deviceId)
            ->willReturn(null);

        $this->assignmentRepository
            ->expects(self::once())
            ->method('save')
            ->with(self::callback(
                fn (DeviceHardwareAssignment $assignment): bool =>
                    $assignment->getProjectId() === $this->projectId
                    && $assignment->getDeviceId() === $this->deviceId
                    && $assignment->getHardwareModelId() === $this->hardwareModelId,
            ));

        $result = $this->service->assignHardwareModel(
            $this->projectId,
            $this->deviceId,
            $this->hardwareModelId,
        );

        self::assertInstanceOf(DeviceHardwareAssignment::class, $result);
        self::assertSame($this->hardwareModelId, $result->getHardwareModelId());
    }

    public function testItRejectsAnUnknownHardwareModel(): void
    {
        $this->hardwareModelRepository
            ->expects(self::once())
            ->method('findById')
            ->with($this->hardwareModelId)
            ->willReturn(null);

        $this->assignmentRepository
            ->expects(self::never())
            ->method('save');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'The requested hardware model does not exist.',
        );

        $this->service->assignHardwareModel(
            $this->projectId,
            $this->deviceId,
            $this->hardwareModelId,
        );
    }

    public function testItRejectsAnInactiveHardwareModel(): void
    {
        $hardwareModel = $this->createMock(HardwareModel::class);
        $hardwareModel->method('isActive')->willReturn(false);

        $this->hardwareModelRepository
            ->method('findById')
            ->willReturn($hardwareModel);

        $this->assignmentRepository
            ->expects(self::never())
            ->method('save');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'An inactive hardware model cannot be assigned to a device.',
        );

        $this->service->assignHardwareModel(
            $this->projectId,
            $this->deviceId,
            $this->hardwareModelId,
        );
    }

    public function testItReplacesAnExistingHardwareAssignment(): void
    {
        $newHardwareModelId = '44444444-4444-4444-8444-444444444444';

        $hardwareModel = $this->createMock(HardwareModel::class);
        $hardwareModel->method('isActive')->willReturn(true);

        $existingAssignment = new DeviceHardwareAssignment(
            $this->projectId,
            $this->deviceId,
            $this->hardwareModelId,
        );

        $this->hardwareModelRepository
            ->method('findById')
            ->with($newHardwareModelId)
            ->willReturn($hardwareModel);

        $this->assignmentRepository
            ->expects(self::once())
            ->method('findByDeviceId')
            ->with($this->deviceId)
            ->willReturn($existingAssignment);

        $this->assignmentRepository
            ->expects(self::once())
            ->method('save')
            ->with($existingAssignment);

        $result = $this->service->assignHardwareModel(
            $this->projectId,
            $this->deviceId,
            $newHardwareModelId,
        );

        self::assertSame($existingAssignment, $result);
        self::assertSame(
            $newHardwareModelId,
            $result->getHardwareModelId(),
        );
    }

    public function testItRejectsAnAssignmentBelongingToAnotherProject(): void
    {
        $otherProjectId = '55555555-5555-4555-8555-555555555555';

        $hardwareModel = $this->createMock(HardwareModel::class);
        $hardwareModel->method('isActive')->willReturn(true);

        $existingAssignment = new DeviceHardwareAssignment(
            $otherProjectId,
            $this->deviceId,
            $this->hardwareModelId,
        );

        $this->hardwareModelRepository
            ->method('findById')
            ->willReturn($hardwareModel);

        $this->assignmentRepository
            ->method('findByDeviceId')
            ->willReturn($existingAssignment);

        $this->assignmentRepository
            ->expects(self::never())
            ->method('save');

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage(
            'The existing hardware assignment belongs to another project.',
        );

        $this->service->assignHardwareModel(
            $this->projectId,
            $this->deviceId,
            $this->hardwareModelId,
        );
    }

    public function testItRemovesAnExistingHardwareAssignment(): void
    {
        $assignment = new DeviceHardwareAssignment(
            $this->projectId,
            $this->deviceId,
            $this->hardwareModelId,
        );

        $this->assignmentRepository
            ->expects(self::once())
            ->method('findByDeviceId')
            ->with($this->deviceId)
            ->willReturn($assignment);

        $this->assignmentRepository
            ->expects(self::once())
            ->method('remove')
            ->with($assignment);

        $this->service->removeHardwareAssignment(
            $this->projectId,
            $this->deviceId,
        );
    }

    public function testRemovingANonexistentAssignmentDoesNothing(): void
    {
        $this->assignmentRepository
            ->expects(self::once())
            ->method('findByDeviceId')
            ->with($this->deviceId)
            ->willReturn(null);

        $this->assignmentRepository
            ->expects(self::never())
            ->method('remove');

        $this->service->removeHardwareAssignment(
            $this->projectId,
            $this->deviceId,
        );
    }
}
