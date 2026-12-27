<?php

declare(strict_types=1);

namespace App\Modules\ProjectConfiguration\Application\Service;

use App\Modules\Hardware\Application\Contract\DeviceUartPinValidatorInterface;
use App\Modules\ProjectConfiguration\Application\Contract\DeviceReferenceValidatorInterface;
use App\Modules\ProjectConfiguration\Application\Contract\ProjectReferenceValidatorInterface;
use App\Modules\ProjectConfiguration\Domain\Entity\ProjectCommunicationConnection;
use App\Modules\ProjectConfiguration\Domain\Enum\UartParity;
use App\Modules\ProjectConfiguration\Domain\Repository\ProjectCommunicationConnectionRepositoryInterface;

final readonly class ProjectCommunicationConnectionManagementService
{
    public function __construct(
        private ProjectCommunicationConnectionRepositoryInterface $connectionRepository,
        private ProjectReferenceValidatorInterface $projectReferenceValidator,
        private DeviceReferenceValidatorInterface $deviceReferenceValidator,
        private DeviceUartPinValidatorInterface $uartPinValidator,
    ) {
    }

    /**
     * Creates a validated full-duplex UART connection.
     */
    public function createUartConnection(
        string $projectId,
        string $sourceDeviceId,
        string $targetDeviceId,
        string $sourceTxPin,
        string $sourceRxPin,
        string $targetTxPin,
        string $targetRxPin,
        int $baudRate = 2_000_000,
        int $dataBits = 8,
        UartParity $parity = UartParity::NONE,
        int $stopBits = 1,
    ): ProjectCommunicationConnection {
        $this->projectReferenceValidator->assertExists($projectId);

        $this->assertDifferentDevices($sourceDeviceId, $targetDeviceId);

        $this->assertDevicesBelongToProject(
            $projectId,
            $sourceDeviceId,
            $targetDeviceId,
        );

        $existingConnection = $this->connectionRepository->findByProjectAndDevices(
            $projectId,
            $sourceDeviceId,
            $targetDeviceId,
        );

        if ($existingConnection !== null) {
            throw new \DomainException(
                'A communication connection already exists between these devices.',
            );
        }

        $this->assertUartPinsAreValid(
            $projectId,
            $sourceDeviceId,
            $targetDeviceId,
            $sourceTxPin,
            $sourceRxPin,
            $targetTxPin,
            $targetRxPin,
        );

        $connection = new ProjectCommunicationConnection(
            projectId: $projectId,
            sourceDeviceId: $sourceDeviceId,
            targetDeviceId: $targetDeviceId,
            sourceTxPin: $sourceTxPin,
            sourceRxPin: $sourceRxPin,
            targetTxPin: $targetTxPin,
            targetRxPin: $targetRxPin,
            baudRate: $baudRate,
            dataBits: $dataBits,
            parity: $parity,
            stopBits: $stopBits,
        );

        $this->connectionRepository->save($connection);

        return $connection;
    }

    /**
     * Updates UART pins and serial framing settings.
     *
     * All device ownership and physical pin capabilities are revalidated
     * before the entity is modified.
     */
    public function updateUartConnection(
        string $projectId,
        string $connectionId,
        string $sourceTxPin,
        string $sourceRxPin,
        string $targetTxPin,
        string $targetRxPin,
        int $baudRate = 2_000_000,
        int $dataBits = 8,
        UartParity $parity = UartParity::NONE,
        int $stopBits = 1,
    ): ProjectCommunicationConnection {
        $connection = $this->findConnectionInProject(
            $projectId,
            $connectionId,
        );

        $this->assertDevicesBelongToProject(
            $projectId,
            $connection->getSourceDeviceId(),
            $connection->getTargetDeviceId(),
        );

        $this->assertUartPinsAreValid(
            $projectId,
            $connection->getSourceDeviceId(),
            $connection->getTargetDeviceId(),
            $sourceTxPin,
            $sourceRxPin,
            $targetTxPin,
            $targetRxPin,
        );

        $connection->changeUartConfiguration(
            $sourceTxPin,
            $sourceRxPin,
            $targetTxPin,
            $targetRxPin,
            $baudRate,
            $dataBits,
            $parity,
            $stopBits,
        );

        $this->connectionRepository->save($connection);

        return $connection;
    }

    /**
     * Activates a connection after revalidating its devices and UART pins.
     */
    public function activateConnection(
        string $projectId,
        string $connectionId,
    ): ProjectCommunicationConnection {
        $connection = $this->findConnectionInProject(
            $projectId,
            $connectionId,
        );

        $this->assertDevicesBelongToProject(
            $projectId,
            $connection->getSourceDeviceId(),
            $connection->getTargetDeviceId(),
        );

        $this->assertUartPinsAreValid(
            $projectId,
            $connection->getSourceDeviceId(),
            $connection->getTargetDeviceId(),
            $connection->getSourceTxPin(),
            $connection->getSourceRxPin(),
            $connection->getTargetTxPin(),
            $connection->getTargetRxPin(),
        );

        $connection->activate();

        $this->connectionRepository->save($connection);

        return $connection;
    }

    /**
     * Deactivates a connection.
     */
    public function deactivateConnection(
        string $projectId,
        string $connectionId,
    ): ProjectCommunicationConnection {
        $connection = $this->findConnectionInProject(
            $projectId,
            $connectionId,
        );

        $connection->deactivate();

        $this->connectionRepository->save($connection);

        return $connection;
    }

    /**
     * Removes a connection after verifying project ownership.
     */
    public function removeConnection(
        string $projectId,
        string $connectionId,
    ): void {
        $connection = $this->findConnectionInProject(
            $projectId,
            $connectionId,
        );

        $this->connectionRepository->remove($connection);
    }

    private function findConnectionInProject(
        string $projectId,
        string $connectionId,
    ): ProjectCommunicationConnection {
        $this->projectReferenceValidator->assertExists($projectId);

        $connection = $this->connectionRepository->findById($connectionId);

        if ($connection === null) {
            throw new \DomainException(
                'The communication connection does not exist.',
            );
        }

        if ($connection->getProjectId() !== $projectId) {
            throw new \DomainException(
                'The communication connection does not belong to this project.',
            );
        }

        return $connection;
    }

    private function assertDifferentDevices(
        string $sourceDeviceId,
        string $targetDeviceId,
    ): void {
        if ($sourceDeviceId === $targetDeviceId) {
            throw new \DomainException(
                'A communication connection requires two different devices.',
            );
        }
    }

    private function assertDevicesBelongToProject(
        string $projectId,
        string $sourceDeviceId,
        string $targetDeviceId,
    ): void {
        $this->deviceReferenceValidator->assertBelongsToProject(
            $sourceDeviceId,
            $projectId,
        );

        $this->deviceReferenceValidator->assertBelongsToProject(
            $targetDeviceId,
            $projectId,
        );
    }

    private function assertUartPinsAreValid(
        string $projectId,
        string $sourceDeviceId,
        string $targetDeviceId,
        string $sourceTxPin,
        string $sourceRxPin,
        string $targetTxPin,
        string $targetRxPin,
    ): void {
        $this->uartPinValidator->assertUartTransmitPin(
            $projectId,
            $sourceDeviceId,
            $sourceTxPin,
        );

        $this->uartPinValidator->assertUartReceivePin(
            $projectId,
            $sourceDeviceId,
            $sourceRxPin,
        );

        $this->uartPinValidator->assertUartTransmitPin(
            $projectId,
            $targetDeviceId,
            $targetTxPin,
        );

        $this->uartPinValidator->assertUartReceivePin(
            $projectId,
            $targetDeviceId,
            $targetRxPin,
        );
    }
}
