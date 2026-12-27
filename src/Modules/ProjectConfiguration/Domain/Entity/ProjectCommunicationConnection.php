<?php

declare(strict_types=1);

namespace App\Modules\ProjectConfiguration\Domain\Entity;

use App\Modules\ProjectConfiguration\Domain\Enum\CommunicationProtocol;
use App\Modules\ProjectConfiguration\Domain\Enum\UartCommunicationMode;
use App\Modules\ProjectConfiguration\Domain\Enum\UartParity;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

/**
 * Represents a project-level communication connection between two devices.
 *
 * Device and project references are stored as UUID values. This entity
 * deliberately avoids Doctrine relationships with other modules.
 *
 * Hardware-specific pin compatibility is validated by the application
 * layer through the HardwareCatalog module.
 */
#[ORM\Entity]
#[ORM\Table(name: 'project_communication_connection')]
#[ORM\Index(name: 'idx_project_communication_connection_project', columns: ['project_id'])]
#[ORM\Index(name: 'idx_project_communication_connection_source', columns: ['source_device_id'])]
#[ORM\Index(name: 'idx_project_communication_connection_target', columns: ['target_device_id'])]
#[ORM\Index(name: 'idx_project_communication_connection_active', columns: ['is_active'])]
#[ORM\UniqueConstraint(name: 'uniq_project_communication_connection_devices', columns: ['project_id', 'source_device_id', 'target_device_id'])]
class ProjectCommunicationConnection
{
    private const MAX_PIN_IDENTIFIER_LENGTH = 64;

    private const MIN_BAUD_RATE = 1;
    private const MAX_BAUD_RATE = 10_000_000;

    private const MIN_DATA_BITS = 5;
    private const MAX_DATA_BITS = 9;

    /**
     * Unique connection identifier.
     */
    #[ORM\Id]
    #[ORM\Column(type: 'guid')]
    private string $id;

    /**
     * UUID of the owning project.
     */
    #[ORM\Column(name: 'project_id', type: 'guid')]
    private string $projectId;

    /**
     * UUID of the transmitting/source device.
     */
    #[ORM\Column(name: 'source_device_id', type: 'guid')]
    private string $sourceDeviceId;

    /**
     * UUID of the receiving/target device.
     */
    #[ORM\Column(name: 'target_device_id', type: 'guid')]
    private string $targetDeviceId;

    /**
     * Communication protocol.
     */
    #[ORM\Column(type: 'string', length: 20, enumType: CommunicationProtocol::class)]
    private CommunicationProtocol $protocol;

    /**
     * UART communication mode.
     */
    #[ORM\Column(name: 'communication_mode', type: 'string', length: 20, enumType: UartCommunicationMode::class)]
    private UartCommunicationMode $communicationMode;

    /**
     * GPIO or hardware pin identifier used for source transmission.
     */
    #[ORM\Column(name: 'source_tx_pin', type: 'string', length: 64)]
    private string $sourceTxPin;

    /**
     * GPIO or hardware pin identifier used for source reception.
     */
    #[ORM\Column(name: 'source_rx_pin', type: 'string', length: 64)]
    private string $sourceRxPin;

    /**
     * GPIO or hardware pin identifier used for target transmission.
     */
    #[ORM\Column(name: 'target_tx_pin', type: 'string', length: 64)]
    private string $targetTxPin;

    /**
     * GPIO or hardware pin identifier used for target reception.
     */
    #[ORM\Column(name: 'target_rx_pin', type: 'string', length: 64)]
    private string $targetRxPin;

    /**
     * UART baud rate in bits per second.
     */
    #[ORM\Column(name: 'baud_rate', type: 'integer')]
    private int $baudRate;

    /**
     * Number of UART data bits.
     */
    #[ORM\Column(name: 'data_bits', type: 'smallint')]
    private int $dataBits;

    /**
     * UART parity mode.
     */
    #[ORM\Column(type: 'string', length: 10, enumType: UartParity::class)]
    private UartParity $parity;

    /**
     * Number of UART stop bits.
     */
    #[ORM\Column(name: 'stop_bits', type: 'smallint')]
    private int $stopBits;

    /**
     * Indicates whether this connection is active.
     */
    #[ORM\Column(name: 'is_active', type: 'boolean')]
    private bool $active;

    /**
     * Creation timestamp.
     */
    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    /**
     * Last modification timestamp.
     */
    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $updatedAt;

    /**
     * Creates a project communication connection.
     *
     * The caller must validate project existence, device ownership,
     * and hardware pin compatibility through application contracts.
     *
     * @throws \InvalidArgumentException When an identifier or UART
     *                                   configuration is invalid.
     */
    public function __construct(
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
        CommunicationProtocol $protocol = CommunicationProtocol::UART,
        UartCommunicationMode $communicationMode = UartCommunicationMode::FULL_DUPLEX,
        bool $active = true,
    ) {
        $this->id = Uuid::v4()->toRfc4122();

        $this->projectId = self::normalizeUuid($projectId, 'Project identifier');

        $this->sourceDeviceId = self::normalizeUuid($sourceDeviceId, 'Source device identifier');

        $this->targetDeviceId = self::normalizeUuid($targetDeviceId, 'Target device identifier');

        $this->assertDistinctDevices($this->sourceDeviceId, $this->targetDeviceId);

        $this->protocol = $protocol;
        $this->communicationMode = $communicationMode;

        $this->sourceTxPin = self::normalizePinIdentifier($sourceTxPin);
        $this->sourceRxPin = self::normalizePinIdentifier($sourceRxPin);
        $this->targetTxPin = self::normalizePinIdentifier($targetTxPin);
        $this->targetRxPin = self::normalizePinIdentifier($targetRxPin);

        $this->assertUartSettings($baudRate, $dataBits, $stopBits);

        $this->baudRate = $baudRate;
        $this->dataBits = $dataBits;
        $this->parity = $parity;
        $this->stopBits = $stopBits;
        $this->active = $active;

        $now = new \DateTimeImmutable();

        $this->createdAt = $now;
        $this->updatedAt = $now;
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getProjectId(): string
    {
        return $this->projectId;
    }

    public function getSourceDeviceId(): string
    {
        return $this->sourceDeviceId;
    }

    public function getTargetDeviceId(): string
    {
        return $this->targetDeviceId;
    }

    public function getProtocol(): CommunicationProtocol
    {
        return $this->protocol;
    }

    public function getCommunicationMode(): UartCommunicationMode
    {
        return $this->communicationMode;
    }

    public function getSourceTxPin(): string
    {
        return $this->sourceTxPin;
    }

    public function getSourceRxPin(): string
    {
        return $this->sourceRxPin;
    }

    public function getTargetTxPin(): string
    {
        return $this->targetTxPin;
    }

    public function getTargetRxPin(): string
    {
        return $this->targetRxPin;
    }

    public function getBaudRate(): int
    {
        return $this->baudRate;
    }

    public function getDataBits(): int
    {
        return $this->dataBits;
    }

    public function getParity(): UartParity
    {
        return $this->parity;
    }

    public function getStopBits(): int
    {
        return $this->stopBits;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /**
     * Updates the UART configuration and pin assignments.
     *
     * Hardware compatibility must be validated by the application
     * service before this method is called.
     *
     * @throws \InvalidArgumentException When the configuration is invalid.
     */
    public function changeUartConfiguration(string $sourceTxPin, string $sourceRxPin, string $targetTxPin, string $targetRxPin, int $baudRate, int $dataBits, UartParity $parity, int $stopBits,): void {

        $sourceTxPin = self::normalizePinIdentifier($sourceTxPin);
        $sourceRxPin = self::normalizePinIdentifier($sourceRxPin);
        $targetTxPin = self::normalizePinIdentifier($targetTxPin);
        $targetRxPin = self::normalizePinIdentifier($targetRxPin);

        self::assertUartSettings($baudRate, $dataBits, $stopBits);

        if ($this->sourceTxPin === $sourceTxPin && $this->sourceRxPin === $sourceRxPin && $this->targetTxPin === $targetTxPin && $this->targetRxPin === $targetRxPin && $this->baudRate === $baudRate && $this->dataBits === $dataBits && $this->parity === $parity && $this->stopBits === $stopBits) {
            return;
        }

        $this->sourceTxPin = $sourceTxPin;
        $this->sourceRxPin = $sourceRxPin;
        $this->targetTxPin = $targetTxPin;
        $this->targetRxPin = $targetRxPin;
        $this->baudRate = $baudRate;
        $this->dataBits = $dataBits;
        $this->parity = $parity;
        $this->stopBits = $stopBits;

        $this->touch();
    }

    /**
     * Activates the communication connection.
     */
    public function activate(): void
    {
        if ($this->active) {
            return;
        }

        $this->active = true;
        $this->touch();
    }

    /**
     * Deactivates the communication connection.
     */
    public function deactivate(): void
    {
        if (!$this->active) {
            return;
        }

        $this->active = false;
        $this->touch();
    }

    /**
     * Normalizes and validates a UUID.
     */
    private static function normalizeUuid(string $value, string $label,): string {
        $value = trim($value);

        if (!Uuid::isValid($value)) {
            throw new \InvalidArgumentException(sprintf('%s must be a valid UUID.', $label));
        }

        return Uuid::fromString($value)->toRfc4122();
    }

    /**
     * Validates and normalizes a hardware pin identifier.
     *
     * This checks only basic identifier integrity. Whether the pin
     * exists and supports UART is a HardwareCatalog responsibility.
     */
    private static function normalizePinIdentifier(string $value): string
    {
        $value = trim($value);

        if ($value === '' || strlen($value) > self::MAX_PIN_IDENTIFIER_LENGTH) {
            throw new \InvalidArgumentException('A pin identifier must contain between 1 and 64 characters.');
        }

        return $value;
    }

    /**
     * Ensures that source and target are different devices.
     */
    private static function assertDistinctDevices(string $sourceDeviceId, string $targetDeviceId,): void {
        if ($sourceDeviceId === $targetDeviceId) {
            throw new \InvalidArgumentException('The source and target devices must be different.');
        }
    }

    /**
     * Validates the UART framing configuration.
     */
    private static function assertUartSettings(int $baudRate, int $dataBits, int $stopBits,): void {

        if ($baudRate < self::MIN_BAUD_RATE || $baudRate > self::MAX_BAUD_RATE) {
            throw new \InvalidArgumentException(sprintf('UART baud rate must be between %d and %d.', self::MIN_BAUD_RATE, self::MAX_BAUD_RATE));
        }

        if ($dataBits < self::MIN_DATA_BITS || $dataBits > self::MAX_DATA_BITS) {
            throw new \InvalidArgumentException(sprintf('UART data bits must be between %d and %d.', self::MIN_DATA_BITS, self::MAX_DATA_BITS));
        }

        if (!in_array($stopBits, [1, 2], true)) {
            throw new \InvalidArgumentException('UART stop bits must be either 1 or 2.');
        }
    }

    /**
     * Updates the modification timestamp.
     */
    private function touch(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }
}
