<?php

declare(strict_types=1);

namespace App\Tests\Modules\ProjectConfiguration\Integration\Application\Service;

use App\Modules\Hardware\Application\Contract\DeviceUartPinValidatorInterface;
use App\Modules\Hardware\Application\Service\DeviceUartPinValidator;
use App\Modules\Hardware\Domain\Entity\DeviceHardwareAssignment;
use App\Modules\Hardware\Domain\Entity\HardwareModel;
use App\Modules\Hardware\Domain\Entity\HardwarePin;
use App\Modules\Hardware\Domain\Enum\HardwarePinCapability;
use App\Modules\Hardware\Domain\Repository\DeviceHardwareAssignmentRepositoryInterface;
use App\Modules\Hardware\Domain\Repository\HardwareModelRepositoryInterface;
use App\Modules\Hardware\Domain\Repository\HardwarePinRepositoryInterface;
use App\Modules\ProjectConfiguration\Application\Contract\DeviceReferenceValidatorInterface;
use App\Modules\ProjectConfiguration\Application\Contract\ProjectReferenceValidatorInterface;
use App\Modules\ProjectConfiguration\Application\Service\ProjectCommunicationConnectionManagementService;
use App\Modules\ProjectConfiguration\Domain\Repository\ProjectCommunicationConnectionRepositoryInterface;
use App\Modules\ProjectConfiguration\Domain\Enum\UartParity;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ProjectCommunicationConnectionHardwareIntegrationTest extends TestCase
{
    private const PROJECT_ID = '11111111-1111-4111-8111-111111111111';

    private const SOURCE_DEVICE_ID = '22222222-2222-4222-8222-222222222222';

    private const TARGET_DEVICE_ID = '33333333-3333-4333-8333-333333333333';

    private const SOURCE_MODEL_ID = '44444444-4444-4444-8444-444444444444';

    private const TARGET_MODEL_ID = '55555555-5555-4555-8555-555555555555';

    public function testItValidatesAllFourUartPinsBeforeCreatingConnection(): void
    {
        [$service, $connectionRepository] = $this->createFixture();

        $connectionRepository
            ->expects(self::once())
            ->method('save');

        $connection = $service->createUartConnection(
            projectId: self::PROJECT_ID,
            sourceDeviceId: self::SOURCE_DEVICE_ID,
            targetDeviceId: self::TARGET_DEVICE_ID,
            sourceTxPin: 'GPIO14',
            sourceRxPin: 'GPIO13',
            targetTxPin: 'GPIO33',
            targetRxPin: 'GPIO32',
        );

        self::assertSame('GPIO14', $connection->getSourceTxPin());
        self::assertSame('GPIO13', $connection->getSourceRxPin());
        self::assertSame('GPIO33', $connection->getTargetTxPin());
        self::assertSame('GPIO32', $connection->getTargetRxPin());
    }

    #[DataProvider('invalidUartPins')]
    public function testItRejectsConnectionWhenAnyUartPinHasWrongCapability(
        string $invalidPin,
        HardwarePinCapability $wrongCapability,
    ): void {
        [$service, $connectionRepository] = $this->createFixture(
            invalidPin: $invalidPin,
            wrongCapability: $wrongCapability,
        );

        $connectionRepository
            ->expects(self::never())
            ->method('save');

        $this->expectException(\DomainException::class);

        $service->createUartConnection(
            projectId: self::PROJECT_ID,
            sourceDeviceId: self::SOURCE_DEVICE_ID,
            targetDeviceId: self::TARGET_DEVICE_ID,
            sourceTxPin: 'GPIO14',
            sourceRxPin: 'GPIO13',
            targetTxPin: 'GPIO33',
            targetRxPin: 'GPIO32',
        );
    }

    public static function invalidUartPins(): iterable
    {
        yield 'source TX requires UART_TX' => [
            'GPIO14',
            HardwarePinCapability::UART_RX,
        ];

        yield 'source RX requires UART_RX' => [
            'GPIO13',
            HardwarePinCapability::UART_TX,
        ];

        yield 'target TX requires UART_TX' => [
            'GPIO33',
            HardwarePinCapability::UART_RX,
        ];

        yield 'target RX requires UART_RX' => [
            'GPIO32',
            HardwarePinCapability::UART_TX,
        ];
    }

    /**
     * @return array{
     *     0: ProjectCommunicationConnectionManagementService,
     *     1: ProjectCommunicationConnectionRepositoryInterface
     * }
     */
    private function createFixture(
        ?string $invalidPin = null,
        ?HardwarePinCapability $wrongCapability = null,
    ): array {
        $connectionRepository = $this->createMock(
            ProjectCommunicationConnectionRepositoryInterface::class,
        );

        $connectionRepository
            ->method('findByProjectAndDevices')
            ->with(
                self::PROJECT_ID,
                self::SOURCE_DEVICE_ID,
                self::TARGET_DEVICE_ID,
            )
            ->willReturn(null);

        $projectReferenceValidator = $this->createMock(
            ProjectReferenceValidatorInterface::class,
        );

        $deviceReferenceValidator = $this->createMock(
            DeviceReferenceValidatorInterface::class,
        );

        $assignmentRepository = $this->createMock(
            DeviceHardwareAssignmentRepositoryInterface::class,
        );

        $hardwareModelRepository = $this->createMock(
            HardwareModelRepositoryInterface::class,
        );

        $hardwarePinRepository = $this->createMock(
            HardwarePinRepositoryInterface::class,
        );

        $sourceModel = $this->createMock(HardwareModel::class);
        $sourceModel->method('isActive')->willReturn(true);

        $targetModel = $this->createMock(HardwareModel::class);
        $targetModel->method('isActive')->willReturn(true);

        $sourceAssignment = $this->createMock(DeviceHardwareAssignment::class);
        $sourceAssignment->method('getProjectId')->willReturn(self::PROJECT_ID);
        $sourceAssignment->method('getHardwareModelId')->willReturn(self::SOURCE_MODEL_ID);

        $targetAssignment = $this->createMock(DeviceHardwareAssignment::class);
        $targetAssignment->method('getProjectId')->willReturn(self::PROJECT_ID);
        $targetAssignment->method('getHardwareModelId')->willReturn(self::TARGET_MODEL_ID);

        $assignmentRepository
            ->method('findByDeviceId')
            ->willReturnCallback(
                static fn (string $deviceId): ?DeviceHardwareAssignment => match ($deviceId) {
                    self::SOURCE_DEVICE_ID => $sourceAssignment,
                    self::TARGET_DEVICE_ID => $targetAssignment,
                    default => null,
                },
            );

        $hardwareModelRepository
            ->method('findById')
            ->willReturnCallback(
                static fn (string $modelId): ?HardwareModel => match ($modelId) {
                    self::SOURCE_MODEL_ID => $sourceModel,
                    self::TARGET_MODEL_ID => $targetModel,
                    default => null,
                },
            );

        $pinCapabilities = [
            'GPIO14' => HardwarePinCapability::UART_TX,
            'GPIO13' => HardwarePinCapability::UART_RX,
            'GPIO33' => HardwarePinCapability::UART_TX,
            'GPIO32' => HardwarePinCapability::UART_RX,
        ];

        $pins = [];

        foreach ($pinCapabilities as $identifier => $capability) {
            $pin = $this->createMock(HardwarePin::class);

            $actualCapability = $identifier === $invalidPin
                ? $wrongCapability
                : $capability;

            $pin->method('getCapabilities')->willReturn([$actualCapability]);
            $pin->method('isActive')->willReturn(true);
            $pin->method('isReserved')->willReturn(false);
            $pin->method('canCarrySignal')->willReturn(true);

            $pins[$identifier] = $pin;
        }

        $hardwarePinRepository
            ->method('findByIdentifierAndModel')
            ->willReturnCallback(
                static fn (string $identifier, HardwareModel $model): ?HardwarePin =>
                    $pins[$identifier] ?? null,
            );

        $uartPinValidator = new DeviceUartPinValidator(
            $assignmentRepository,
            $hardwareModelRepository,
            $hardwarePinRepository,
            $deviceReferenceValidator,
        );

        $service = new ProjectCommunicationConnectionManagementService(
            $connectionRepository,
            $projectReferenceValidator,
            $deviceReferenceValidator,
            $uartPinValidator,
        );

        return [$service, $connectionRepository];
    }
}
