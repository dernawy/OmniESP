<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Domain\Entity;

use App\Modules\Hardware\Domain\Enum\HardwareConnectionType;
use App\Modules\Hardware\Domain\Enum\HardwareInterfaceType;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use InvalidArgumentException;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'hardware_component_connection', indexes: [new ORM\Index(name: 'idx_hw_component_connection_model', columns: ['hardware_model_id', 'is_active']), new ORM\Index(name: 'idx_hw_component_connection_component', columns: ['component_id', 'is_active']), new ORM\Index(name: 'idx_hw_component_connection_type', columns: ['connection_type']),])]
#[ORM\HasLifecycleCallbacks]
class HardwareComponentConnection
{
    #[ORM\Id]
    #[ORM\Column(type: 'guid', unique: true)]
    private string $id;

    #[ORM\ManyToOne(targetEntity: HardwareComponent::class)]
    #[ORM\JoinColumn(name: 'component_id', referencedColumnName: 'id', nullable: false, onDelete: 'RESTRICT')]
    private HardwareComponent $component;

    #[ORM\ManyToOne(targetEntity: HardwareModel::class)]
    #[ORM\JoinColumn(name: 'hardware_model_id', referencedColumnName: 'id', nullable: false, onDelete: 'RESTRICT')]
    private HardwareModel $hardwareModel;

    /**
     * Optional because a profile can describe a general connection method
     * without selecting one exact peripheral instance.
     */
    #[ORM\ManyToOne(targetEntity: HardwareInterface::class)]
    #[ORM\JoinColumn(name: 'interface_id', referencedColumnName: 'id', nullable: true, onDelete: 'RESTRICT')]
    private ?HardwareInterface $hardwareInterface;

    #[ORM\Column(name: 'connection_type', enumType: HardwareConnectionType::class)]
    private HardwareConnectionType $connectionType;

    /**
     * Signal names required or supported by this connection profile.
     *
     * Examples:
     * ['SDA', 'SCL']
     * ['BCLK', 'WS', 'DOUT']
     * ['SCK', 'MOSI', 'MISO', 'CS']
     *
     * @var list<string>
     */
    #[ORM\Column(type: 'json')]
    private array $signals = [];

    #[ORM\Column(name: 'requires_physical_pins')]
    private bool $requiresPhysicalPins;

    #[ORM\Column(name: 'is_active')]
    private bool $active;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $notes;

    #[ORM\Column(name: 'created_at')]
    private DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'updated_at')]
    private DateTimeImmutable $updatedAt;

    /**
     * Creates a component connection profile for a hardware model.
     *
     * When an exact HardwareInterface is supplied, it must belong to the
     * same hardware model and match the connection type.
     *
     * Wireless profiles must not require physical pins.
     *
     * @param list<string> $signals
     */
    public function __construct(HardwareComponent $component, HardwareModel $hardwareModel, HardwareConnectionType $connectionType, ?HardwareInterface $hardwareInterface = null, array $signals = [], ?bool $requiresPhysicalPins = null, ?string $notes = null,) {

        if (!$component->isActive()) {
            throw new InvalidArgumentException('An inactive component cannot be used in a new connection profile.');
        }

        if (!$hardwareModel->isActive()) {
            throw new InvalidArgumentException('An inactive hardware model cannot be used in a new connection profile.');
        }

        self::validateInterface($hardwareModel, $connectionType, $hardwareInterface);

        $physicalPinsRequired = $requiresPhysicalPins ?? !$connectionType->isWireless();

        if ($connectionType->isWireless() && $physicalPinsRequired) {
            throw new InvalidArgumentException('Wireless connections cannot require physical GPIO pin assignments.');
        }

        $normalizedSignals = self::normalizeSignals($signals);

        if ($physicalPinsRequired && $normalizedSignals === []) {
            throw new InvalidArgumentException('At least one signal must be specified when physical pins are required.');
        }

        if (!$physicalPinsRequired && $normalizedSignals !== []) {
            throw new InvalidArgumentException('A connection profile without physical pins cannot contain pin signals.');
        }

        $this->id = Uuid::v4()->toRfc4122();
        $this->component = $component;
        $this->hardwareModel = $hardwareModel;
        $this->hardwareInterface = $hardwareInterface;
        $this->connectionType = $connectionType;
        $this->signals = $normalizedSignals;
        $this->requiresPhysicalPins = $physicalPinsRequired;
        $this->active = true;
        $this->notes = self::normalizeNotes($notes);

        $now = new DateTimeImmutable();

        $this->createdAt = $now;
        $this->updatedAt = $now;
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getComponent(): HardwareComponent
    {
        return $this->component;
    }

    /**
     * Returns the hardware interface associated with this connection.
     *
     * Returns null when the connection does not use a specific physical
     * hardware interface, for example a wireless Bluetooth connection.
     */
    public function getInterface(): ?HardwareInterface
    {
        return $this->hardwareInterface;
    }

    public function getHardwareModel(): HardwareModel
    {
        return $this->hardwareModel;
    }

    public function getHardwareInterface(): ?HardwareInterface
    {
        return $this->hardwareInterface;
    }

    public function getConnectionType(): HardwareConnectionType
    {
        return $this->connectionType;
    }

    /**
     * Returns the connection's signal names.
     *
     * @return list<string>
     */
    public function getSignals(): array
    {
        return $this->signals;
    }

    public function requiresPhysicalPins(): bool
    {
        return $this->requiresPhysicalPins;
    }

    public function isWireless(): bool
    {
        return $this->connectionType->isWireless();
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function getNotes(): ?string
    {
        return $this->notes;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /**
     * Updates the connection profile.
     *
     * Component and hardware model references remain immutable. If a profile
     * needs to target another component or board, create a separate profile.
     *
     * @param list<string> $signals
     */
    public function updateConnection(HardwareConnectionType $connectionType, ?HardwareInterface $hardwareInterface, array $signals, ?bool $requiresPhysicalPins = null, ?string $notes = null,): void {

        self::validateInterface($this->hardwareModel, $connectionType, $hardwareInterface);

        $physicalPinsRequired = $requiresPhysicalPins ?? !$connectionType->isWireless();

        if ($connectionType->isWireless() && $physicalPinsRequired) {
            throw new InvalidArgumentException('Wireless connections cannot require physical GPIO pin assignments.');
        }

        $normalizedSignals = self::normalizeSignals($signals);

        if ($physicalPinsRequired && $normalizedSignals === []) {
            throw new InvalidArgumentException('At least one signal must be specified when physical pins are required.');
        }

        if (!$physicalPinsRequired && $normalizedSignals !== []) {
            throw new InvalidArgumentException('A connection profile without physical pins cannot contain pin signals.');
        }

        $this->connectionType = $connectionType;
        $this->hardwareInterface = $hardwareInterface;
        $this->signals = $normalizedSignals;
        $this->requiresPhysicalPins = $physicalPinsRequired;
        $this->notes = self::normalizeNotes($notes);

        $this->touch();
    }

    public function activate(): void
    {
        if (!$this->component->isActive() || !$this->hardwareModel->isActive()) {
            throw new InvalidArgumentException('The component and hardware model must both be active before this profile can be activated.');
        }

        $this->active = true;

        $this->touch();
    }

    public function deactivate(): void
    {
        $this->active = false;

        $this->touch();
    }

    #[ORM\PreUpdate]
    public function updateTimestamp(): void
    {
        $this->updatedAt = new DateTimeImmutable();
    }

    /**
     * Ensures that an optional interface belongs to the target board and
     * corresponds to the selected connection type.
     */
    private static function validateInterface(HardwareModel $hardwareModel, HardwareConnectionType $connectionType, ?HardwareInterface $hardwareInterface,): void {

        if ($hardwareInterface === null) {
            return;
        }

        if ($hardwareInterface->getHardwareModel() !== $hardwareModel) {
            throw new InvalidArgumentException('The selected interface must belong to the selected hardware model.');
        }

        if (!$hardwareInterface->isActive()) {
            throw new InvalidArgumentException(
                'An inactive hardware interface cannot be used in a connection profile.'
            );
        }

        if (!$connectionType->hasHardwareInterfaceType() || HardwareInterfaceType::from($connectionType->value) !== $hardwareInterface->getType()) {
            throw new InvalidArgumentException('The selected hardware interface type does not match the connection type.');
        }
    }

    /**
     * Normalizes and validates signal identifiers.
     *
     * @param list<string> $signals
     * @return list<string>
     */
    private static function normalizeSignals(array $signals): array
    {
        $normalized = [];

        foreach ($signals as $signal) {

            if (!is_string($signal)) {
                throw new InvalidArgumentException('Every connection signal must be a string.');
            }

            $signal = strtoupper(trim($signal));

            if ($signal === '' || strlen($signal) > 32 || !preg_match('/^[A-Z][A-Z0-9_]*$/', $signal)) {
                throw new InvalidArgumentException('Each signal must start with a letter and contain only letters, numbers and underscores.');
            }

            $normalized[] = $signal;
        }

        return array_values(array_unique($normalized));
    }

    private static function normalizeNotes(?string $notes): ?string
    {
        if ($notes === null) {
            return null;
        }

        $notes = trim($notes);

        return $notes === '' ? null : $notes;
    }

    private function touch(): void
    {
        $this->updatedAt = new DateTimeImmutable();
    }
}
