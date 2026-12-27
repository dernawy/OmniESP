<?php

declare(strict_types=1);

namespace App\Tests\Modules\Hardware\Unit\Application\Service;


use App\Modules\Hardware\Application\Service\DeviceUartPinValidator;
use App\Modules\Hardware\Domain\Entity\DeviceHardwareAssignment;
use App\Modules\Hardware\Domain\Entity\HardwareModel;
use App\Modules\Hardware\Domain\Entity\HardwarePin;
use App\Modules\Hardware\Domain\Enum\HardwarePinCapability;
use App\Modules\Hardware\Domain\Repository\DeviceHardwareAssignmentRepositoryInterface;
use App\Modules\Hardware\Domain\Repository\HardwareModelRepositoryInterface;
use App\Modules\Hardware\Domain\Repository\HardwarePinRepositoryInterface;
use App\Modules\ProjectConfiguration\Application\Contract\DeviceReferenceValidatorInterface;
use PHPUnit\Framework\TestCase;

final class DeviceUartPinValidatorTest extends TestCase
{
    private const PROJECT_ID = '11111111-1111-4111-8111-111111111111';
    private const DEVICE_ID = '22222222-2222-4222-8222-222222222222';
    private const MODEL_ID = '33333333-3333-4333-8333-333333333333';

    private DeviceHardwareAssignmentRepositoryInterface $assignmentRepository;
    private HardwareModelRepositoryInterface $hardwareModelRepository;
    private HardwarePinRepositoryInterface $hardwarePinRepository;
    private DeviceReferenceValidatorInterface $deviceValidator;

    private DeviceUartPinValidator $validator;

    protected function setUp(): void
    {
        $this->assignmentRepository = $this->createMock(
            DeviceHardwareAssignmentRepositoryInterface::class,
        );

        $this->hardwareModelRepository = $this->createMock(
            HardwareModelRepositoryInterface::class,
        );

        $this->hardwarePinRepository = $this->createMock(
            HardwarePinRepositoryInterface::class,
        );

        $this->deviceValidator = $this->createMock(
            DeviceReferenceValidatorInterface::class,
        );

        $this->validator = new DeviceUartPinValidator(
            $this->assignmentRepository,
            $this->hardwareModelRepository,
            $this->hardwarePinRepository,
            $this->deviceValidator,
        );
    }

    public function testItAcceptsAValidUartTransmitPin(): void
    {
        $this->prepareValidHardware(
            HardwarePinCapability::UART_TX,
            pinIdentifier: 'GPIO14',
        );

        $this->validator->assertUartTransmitPin(
            self::PROJECT_ID,
            self::DEVICE_ID,
            'GPIO14',
        );

        self::assertTrue(true);
    }

    public function testItAcceptsAValidUartReceivePin(): void
    {
        $this->prepareValidHardware(
            HardwarePinCapability::UART_RX,
            pinIdentifier: 'GPIO13',
        );

        $this->validator->assertUartReceivePin(
            self::PROJECT_ID,
            self::DEVICE_ID,
            'GPIO13',
        );

        self::assertTrue(true);
    }

    public function testItRejectsADeviceWithoutHardwareAssignment(): void
    {
        $this->assignmentRepository
            ->expects(self::once())
            ->method('findByDeviceId')
            ->with(self::DEVICE_ID)
            ->willReturn(null);

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('has no assigned hardware model');

        $this->validator->assertUartTransmitPin(
            self::PROJECT_ID,
            self::DEVICE_ID,
            'GPIO14',
        );
    }

    public function testItRejectsAnAssignmentBelongingToAnotherProject(): void
    {
        $assignment = new DeviceHardwareAssignment(
            '44444444-4444-4444-8444-444444444444',
            self::DEVICE_ID,
            self::MODEL_ID,
        );

        $this->assignmentRepository
            ->method('findByDeviceId')
            ->willReturn($assignment);

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage(
            'The device hardware assignment belongs to another project.',
        );

        $this->validator->assertUartTransmitPin(
            self::PROJECT_ID,
            self::DEVICE_ID,
            'GPIO14',
        );
    }

    public function testItRejectsAnInactiveHardwareModel(): void
    {
        $this->prepareAssignment();

        $model = $this->createMock(HardwareModel::class);
        $model->method('isActive')->willReturn(false);

        $this->hardwareModelRepository
            ->method('findById')
            ->willReturn($model);

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage(
            'The assigned hardware model is inactive.',
        );

        $this->validator->assertUartTransmitPin(
            self::PROJECT_ID,
            self::DEVICE_ID,
            'GPIO14',
        );
    }

    public function testItRejectsAnUnknownPin(): void
    {
        $this->prepareAssignmentAndActiveModel();

        $this->hardwarePinRepository
            ->method('findByIdentifierAndModel')
            ->willReturn(null);

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage(
            'does not exist on hardware model',
        );

        $this->validator->assertUartTransmitPin(
            self::PROJECT_ID,
            self::DEVICE_ID,
            'GPIO99',
        );
    }

    public function testItRejectsAReservedPin(): void
    {
        $this->prepareValidHardware(
            HardwarePinCapability::UART_TX,
            reserved: true,
        );

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('is reserved');

        $this->validator->assertUartTransmitPin(
            self::PROJECT_ID,
            self::DEVICE_ID,
            'GPIO14',
        );
    }

    public function testItRejectsAnUnsupportedUartCapability(): void
    {
        $this->prepareValidHardware(
            HardwarePinCapability::UART_RX,
            pinIdentifier: 'GPIO13',
        );

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('does not support the required capability');

        $this->validator->assertUartTransmitPin(
            self::PROJECT_ID,
            self::DEVICE_ID,
            'GPIO13',
        );
    }

    private function prepareAssignment(): void
    {
        $assignment = new DeviceHardwareAssignment(
            self::PROJECT_ID,
            self::DEVICE_ID,
            self::MODEL_ID,
        );

        $this->assignmentRepository
            ->method('findByDeviceId')
            ->with(self::DEVICE_ID)
            ->willReturn($assignment);
    }

    private function prepareAssignmentAndActiveModel(): HardwareModel
    {
        $this->prepareAssignment();

        $model = $this->createMock(HardwareModel::class);
        $model->method('isActive')->willReturn(true);
        $model->method('getModelCode')->willReturn('ESP32-TEST');

        $this->hardwareModelRepository
            ->method('findById')
            ->with(self::MODEL_ID)
            ->willReturn($model);

        return $model;
    }

    private function prepareValidHardware(
        HardwarePinCapability $capability,
        bool $reserved = false,
        string $pinIdentifier = 'GPIO14',
    ): void {
        $model = $this->prepareAssignmentAndActiveModel();

        $pin = $this->createMock(HardwarePin::class);
        $pin->method('isActive')->willReturn(true);
        $pin->method('isReserved')->willReturn($reserved);
        $pin->method('canCarrySignal')->willReturn(true);
        $pin->method('getCapabilities')->willReturn([$capability]);

        $this->hardwarePinRepository
            ->method('findByIdentifierAndModel')
            ->with($pinIdentifier, $model)
            ->willReturn($pin);
    }
}
