<?php

declare(strict_types=1);

namespace App\Tests\Modules\ProjectConfiguration\Unit\Application\Service;

use App\Modules\Hardware\Application\Contract\DeviceUartPinValidatorInterface;
use App\Modules\ProjectConfiguration\Application\Contract\DeviceReferenceValidatorInterface;
use App\Modules\ProjectConfiguration\Application\Contract\ProjectReferenceValidatorInterface;
use App\Modules\ProjectConfiguration\Application\Service\ProjectCommunicationConnectionManagementService;
use App\Modules\ProjectConfiguration\Domain\Entity\ProjectCommunicationConnection;
use App\Modules\ProjectConfiguration\Domain\Repository\ProjectCommunicationConnectionRepositoryInterface;
use PHPUnit\Framework\TestCase;

final class ProjectCommunicationConnectionManagementServiceTest extends TestCase
{
    private const PROJECT_ID = '11111111-1111-4111-8111-111111111111';
    private const OTHER_PROJECT_ID = '44444444-4444-4444-8444-444444444444';
    private const SOURCE_DEVICE_ID = '22222222-2222-4222-8222-222222222222';
    private const TARGET_DEVICE_ID = '33333333-3333-4333-8333-333333333333';
    private const CONNECTION_ID = '55555555-5555-4555-8555-555555555555';

    private ProjectCommunicationConnectionRepositoryInterface $connectionRepository;
    private ProjectReferenceValidatorInterface $projectReferenceValidator;
    private DeviceReferenceValidatorInterface $deviceReferenceValidator;
    private DeviceUartPinValidatorInterface $uartPinValidator;

    private ProjectCommunicationConnectionManagementService $service;

    protected function setUp(): void
    {
        $this->connectionRepository = $this->createMock(
            ProjectCommunicationConnectionRepositoryInterface::class,
        );

        $this->projectReferenceValidator = $this->createMock(
            ProjectReferenceValidatorInterface::class,
        );

        $this->deviceReferenceValidator = $this->createMock(
            DeviceReferenceValidatorInterface::class,
        );

        $this->uartPinValidator = $this->createMock(
            DeviceUartPinValidatorInterface::class,
        );

        $this->service = new ProjectCommunicationConnectionManagementService(
            $this->connectionRepository,
            $this->projectReferenceValidator,
            $this->deviceReferenceValidator,
            $this->uartPinValidator,
        );
    }

    public function testItCreatesAValidatedUartConnection(): void
    {
        $this->projectReferenceValidator
            ->expects(self::once())
            ->method('assertExists')
            ->with(self::PROJECT_ID);

        $this->deviceReferenceValidator
            ->expects(self::exactly(2))
            ->method('assertBelongsToProject')
            ->willReturnCallback(
                function (string $deviceId, string $projectId): void {
                    self::assertSame(self::PROJECT_ID, $projectId);
                    self::assertContains(
                        $deviceId,
                        [self::SOURCE_DEVICE_ID, self::TARGET_DEVICE_ID],
                    );
                },
            );

        $this->connectionRepository
            ->expects(self::once())
            ->method('findByProjectAndDevices')
            ->with(
                self::PROJECT_ID,
                self::SOURCE_DEVICE_ID,
                self::TARGET_DEVICE_ID,
            )
            ->willReturn(null);

        $this->expectValidUartPins();

        $this->connectionRepository
            ->expects(self::once())
            ->method('save')
            ->with(self::callback(
                static fn (mixed $connection): bool =>
                    $connection instanceof ProjectCommunicationConnection,
            ));

        $connection = $this->service->createUartConnection(
            projectId: self::PROJECT_ID,
            sourceDeviceId: self::SOURCE_DEVICE_ID,
            targetDeviceId: self::TARGET_DEVICE_ID,
            sourceTxPin: 'GPIO14',
            sourceRxPin: 'GPIO13',
            targetTxPin: 'GPIO32',
            targetRxPin: 'GPIO33',
        );

        self::assertInstanceOf(
            ProjectCommunicationConnection::class,
            $connection,
        );
    }

    public function testItRejectsAConnectionBetweenTheSameDevice(): void
    {
        $this->projectReferenceValidator
            ->expects(self::once())
            ->method('assertExists')
            ->with(self::PROJECT_ID);

        $this->deviceReferenceValidator
            ->expects(self::never())
            ->method('assertBelongsToProject');

        $this->connectionRepository
            ->expects(self::never())
            ->method('findByProjectAndDevices');

        $this->connectionRepository
            ->expects(self::never())
            ->method('save');

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage(
            'A communication connection requires two different devices.',
        );

        $this->service->createUartConnection(
            projectId: self::PROJECT_ID,
            sourceDeviceId: self::SOURCE_DEVICE_ID,
            targetDeviceId: self::SOURCE_DEVICE_ID,
            sourceTxPin: 'GPIO14',
            sourceRxPin: 'GPIO13',
            targetTxPin: 'GPIO32',
            targetRxPin: 'GPIO33',
        );
    }

    public function testItRejectsAnExistingConnectionInTheSameDirection(): void
    {
        $this->projectReferenceValidator
            ->expects(self::once())
            ->method('assertExists');

        $this->deviceReferenceValidator
            ->expects(self::exactly(2))
            ->method('assertBelongsToProject');

        $existingConnection = $this->createConnection();

        $this->connectionRepository
            ->expects(self::once())
            ->method('findByProjectAndDevices')
            ->willReturn($existingConnection);

        $this->uartPinValidator
            ->expects(self::never())
            ->method('assertUartTransmitPin');

        $this->connectionRepository
            ->expects(self::never())
            ->method('save');

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage(
            'A communication connection already exists between these devices.',
        );

        $this->service->createUartConnection(
            projectId: self::PROJECT_ID,
            sourceDeviceId: self::SOURCE_DEVICE_ID,
            targetDeviceId: self::TARGET_DEVICE_ID,
            sourceTxPin: 'GPIO14',
            sourceRxPin: 'GPIO13',
            targetTxPin: 'GPIO32',
            targetRxPin: 'GPIO33',
        );
    }

    public function testItDoesNotSaveWhenUartPinValidationFails(): void
    {
        $this->projectReferenceValidator
            ->expects(self::once())
            ->method('assertExists');

        $this->deviceReferenceValidator
            ->expects(self::exactly(2))
            ->method('assertBelongsToProject');

        $this->connectionRepository
            ->expects(self::once())
            ->method('findByProjectAndDevices')
            ->willReturn(null);

        $this->uartPinValidator
            ->expects(self::once())
            ->method('assertUartTransmitPin')
            ->with(
                self::PROJECT_ID,
                self::SOURCE_DEVICE_ID,
                'GPIO14',
            );

        $this->uartPinValidator
            ->expects(self::once())
            ->method('assertUartReceivePin')
            ->with(
                self::PROJECT_ID,
                self::SOURCE_DEVICE_ID,
                'GPIO13',
            )
            ->willThrowException(
                new \DomainException('The selected pin does not support UART RX.'),
            );

        $this->connectionRepository
            ->expects(self::never())
            ->method('save');

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage(
            'The selected pin does not support UART RX.',
        );

        $this->service->createUartConnection(
            projectId: self::PROJECT_ID,
            sourceDeviceId: self::SOURCE_DEVICE_ID,
            targetDeviceId: self::TARGET_DEVICE_ID,
            sourceTxPin: 'GPIO14',
            sourceRxPin: 'GPIO13',
            targetTxPin: 'GPIO32',
            targetRxPin: 'GPIO33',
        );
    }

    public function testItUpdatesAValidatedUartConnection(): void
    {
        $connection = $this->createConnection();

        $this->expectConnectionLookup($connection);
        $this->expectValidDeviceReferences();
        $this->expectValidUartPins(
            'GPIO25',
            'GPIO26',
            'GPIO27',
            'GPIO28',
        );

        $this->connectionRepository
            ->expects(self::once())
            ->method('save')
            ->with($connection);

        $result = $this->service->updateUartConnection(
            projectId: self::PROJECT_ID,
            connectionId: self::CONNECTION_ID,
            sourceTxPin: 'GPIO25',
            sourceRxPin: 'GPIO26',
            targetTxPin: 'GPIO27',
            targetRxPin: 'GPIO28',
            baudRate: 1_000_000,
        );

        self::assertSame($connection, $result);
    }

    public function testItDoesNotSaveAnUpdateWhenUartPinValidationFails(): void
    {
        $connection = $this->createConnection();

        $this->expectConnectionLookup($connection);
        $this->expectValidDeviceReferences();

        $this->uartPinValidator
            ->expects(self::once())
            ->method('assertUartTransmitPin')
            ->with(self::PROJECT_ID, self::SOURCE_DEVICE_ID, 'GPIO25');

        $this->uartPinValidator
            ->expects(self::once())
            ->method('assertUartReceivePin')
            ->with(self::PROJECT_ID, self::SOURCE_DEVICE_ID, 'GPIO26')
            ->willThrowException(
                new \DomainException('The selected pin does not support UART RX.'),
            );

        $this->connectionRepository
            ->expects(self::never())
            ->method('save');

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage(
            'The selected pin does not support UART RX.',
        );

        $this->service->updateUartConnection(
            projectId: self::PROJECT_ID,
            connectionId: self::CONNECTION_ID,
            sourceTxPin: 'GPIO25',
            sourceRxPin: 'GPIO26',
            targetTxPin: 'GPIO27',
            targetRxPin: 'GPIO28',
        );
    }

    public function testItRejectsUpdatingAConnectionFromAnotherProject(): void
    {
        $connection = $this->createConnection(
            projectId: self::OTHER_PROJECT_ID,
        );

        $this->projectReferenceValidator
            ->expects(self::once())
            ->method('assertExists')
            ->with(self::PROJECT_ID);

        $this->connectionRepository
            ->expects(self::once())
            ->method('findById')
            ->with(self::CONNECTION_ID)
            ->willReturn($connection);

        $this->deviceReferenceValidator
            ->expects(self::never())
            ->method('assertBelongsToProject');

        $this->uartPinValidator
            ->expects(self::never())
            ->method('assertUartTransmitPin');

        $this->connectionRepository
            ->expects(self::never())
            ->method('save');

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage(
            'The communication connection does not belong to this project.',
        );

        $this->service->updateUartConnection(
            projectId: self::PROJECT_ID,
            connectionId: self::CONNECTION_ID,
            sourceTxPin: 'GPIO25',
            sourceRxPin: 'GPIO26',
            targetTxPin: 'GPIO27',
            targetRxPin: 'GPIO28',
        );
    }

    public function testItActivatesAConnectionAfterValidatingItsPins(): void
    {
        $connection = $this->createConnection();

        $this->expectConnectionLookup($connection);
        $this->expectValidDeviceReferences();
        $this->expectValidUartPins();

        $this->connectionRepository
            ->expects(self::once())
            ->method('save')
            ->with($connection);

        $result = $this->service->activateConnection(
            self::PROJECT_ID,
            self::CONNECTION_ID,
        );

        self::assertSame($connection, $result);
    }

    public function testItDoesNotActivateAConnectionWhenItsPinsAreInvalid(): void
    {
        $connection = $this->createConnection();

        $this->expectConnectionLookup($connection);
        $this->expectValidDeviceReferences();

        $this->uartPinValidator
            ->expects(self::once())
            ->method('assertUartTransmitPin')
            ->with(
                self::PROJECT_ID,
                self::SOURCE_DEVICE_ID,
                'GPIO14',
            )
            ->willThrowException(
                new \DomainException('The selected pin does not support UART TX.'),
            );

        $this->connectionRepository
            ->expects(self::never())
            ->method('save');

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage(
            'The selected pin does not support UART TX.',
        );

        $this->service->activateConnection(
            self::PROJECT_ID,
            self::CONNECTION_ID,
        );
    }

    public function testItDeactivatesAConnection(): void
    {
        $connection = $this->createConnection();

        $this->expectConnectionLookup($connection);

        $this->deviceReferenceValidator
            ->expects(self::never())
            ->method('assertBelongsToProject');

        $this->uartPinValidator
            ->expects(self::never())
            ->method('assertUartTransmitPin');

        $this->connectionRepository
            ->expects(self::once())
            ->method('save')
            ->with($connection);

        $result = $this->service->deactivateConnection(
            self::PROJECT_ID,
            self::CONNECTION_ID,
        );

        self::assertSame($connection, $result);
    }

    public function testItRemovesAConnection(): void
    {
        $connection = $this->createConnection();

        $this->expectConnectionLookup($connection);

        $this->connectionRepository
            ->expects(self::once())
            ->method('remove')
            ->with($connection);

        $this->service->removeConnection(
            self::PROJECT_ID,
            self::CONNECTION_ID,
        );
    }

    public function testItRejectsRemovingAConnectionFromAnotherProject(): void
    {
        $connection = $this->createConnection(
            projectId: self::OTHER_PROJECT_ID,
        );

        $this->projectReferenceValidator
            ->expects(self::once())
            ->method('assertExists')
            ->with(self::PROJECT_ID);

        $this->connectionRepository
            ->expects(self::once())
            ->method('findById')
            ->with(self::CONNECTION_ID)
            ->willReturn($connection);

        $this->connectionRepository
            ->expects(self::never())
            ->method('remove');

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage(
            'The communication connection does not belong to this project.',
        );

        $this->service->removeConnection(
            self::PROJECT_ID,
            self::CONNECTION_ID,
        );
    }

    public function testItRejectsAnUnknownConnection(): void
    {
        $this->projectReferenceValidator
            ->expects(self::once())
            ->method('assertExists')
            ->with(self::PROJECT_ID);

        $this->connectionRepository
            ->expects(self::once())
            ->method('findById')
            ->with(self::CONNECTION_ID)
            ->willReturn(null);

        $this->connectionRepository
            ->expects(self::never())
            ->method('save');

        $this->connectionRepository
            ->expects(self::never())
            ->method('remove');

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage(
            'The communication connection does not exist.',
        );

        $this->service->deactivateConnection(
            self::PROJECT_ID,
            self::CONNECTION_ID,
        );
    }

    private function createConnection(
        ?string $projectId = null,
    ): ProjectCommunicationConnection {
        return new ProjectCommunicationConnection(
            projectId: $projectId ?? self::PROJECT_ID,
            sourceDeviceId: self::SOURCE_DEVICE_ID,
            targetDeviceId: self::TARGET_DEVICE_ID,
            sourceTxPin: 'GPIO14',
            sourceRxPin: 'GPIO13',
            targetTxPin: 'GPIO32',
            targetRxPin: 'GPIO33',
        );
    }

    private function expectConnectionLookup(
        ProjectCommunicationConnection $connection,
    ): void {
        $this->projectReferenceValidator
            ->expects(self::once())
            ->method('assertExists')
            ->with(self::PROJECT_ID);

        $this->connectionRepository
            ->expects(self::once())
            ->method('findById')
            ->with(self::CONNECTION_ID)
            ->willReturn($connection);
    }

    private function expectValidDeviceReferences(): void
    {
        $this->deviceReferenceValidator
            ->expects(self::exactly(2))
            ->method('assertBelongsToProject')
            ->willReturnCallback(
                function (string $deviceId, string $projectId): void {
                    self::assertSame(self::PROJECT_ID, $projectId);
                    self::assertContains(
                        $deviceId,
                        [self::SOURCE_DEVICE_ID, self::TARGET_DEVICE_ID],
                    );
                },
            );
    }

    private function expectValidUartPins(
        string $sourceTxPin = 'GPIO14',
        string $sourceRxPin = 'GPIO13',
        string $targetTxPin = 'GPIO32',
        string $targetRxPin = 'GPIO33',
    ): void {
        $this->uartPinValidator
            ->expects(self::exactly(2))
            ->method('assertUartTransmitPin')
            ->willReturnCallback(
                function (
                    string $projectId,
                    string $deviceId,
                    string $pinIdentifier,
                ) use ($sourceTxPin, $targetTxPin): void {
                    self::assertSame(self::PROJECT_ID, $projectId);

                    $expected = $deviceId === self::SOURCE_DEVICE_ID
                        ? $sourceTxPin
                        : $targetTxPin;

                    self::assertSame($expected, $pinIdentifier);
                },
            );

        $this->uartPinValidator
            ->expects(self::exactly(2))
            ->method('assertUartReceivePin')
            ->willReturnCallback(
                function (
                    string $projectId,
                    string $deviceId,
                    string $pinIdentifier,
                ) use ($sourceRxPin, $targetRxPin): void {
                    self::assertSame(self::PROJECT_ID, $projectId);

                    $expected = $deviceId === self::SOURCE_DEVICE_ID
                        ? $sourceRxPin
                        : $targetRxPin;

                    self::assertSame($expected, $pinIdentifier);
                },
            );
    }
}
