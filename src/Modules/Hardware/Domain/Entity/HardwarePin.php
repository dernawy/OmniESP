<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Domain\Entity;

use App\Modules\Hardware\Domain\Enum\HardwarePinCapability;
use App\Modules\Hardware\Domain\Enum\HardwarePinType;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use InvalidArgumentException;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'hardware_pin', indexes: [new ORM\Index(name: 'idx_hw_pin_model_active', columns: ['hardware_model_id', 'is_active']),], uniqueConstraints: [new ORM\UniqueConstraint(name: 'uniq_hw_pin_model_identifier', columns: ['hardware_model_id', 'identifier']),])]
#[ORM\HasLifecycleCallbacks]
class HardwarePin
{
    #[ORM\Id]
    #[ORM\Column(type: 'guid', unique: true)]
    private string $id;

    #[ORM\ManyToOne(targetEntity: HardwareModel::class)]
    #[ORM\JoinColumn(name: 'hardware_model_id', referencedColumnName: 'id', nullable: false, onDelete: 'RESTRICT')]
    private HardwareModel $hardwareModel;

    #[ORM\Column(length: 40)]
    private string $identifier;

    #[ORM\Column(length: 100)]
    private string $label;

    #[ORM\Column(name: 'physical_number', nullable: true)]
    private ?int $physicalNumber;

    #[ORM\Column(enumType: HardwarePinType::class)]
    private HardwarePinType $type;

    /**
     * Stores HardwarePinCapability enum values as strings.
     *
     * @var list<string>
     */
    #[ORM\Column(type: 'json')]
    private array $capabilities = [];

    #[ORM\Column(name: 'maximum_voltage_mv', nullable: true)]
    private ?int $maximumVoltageMillivolts;

    #[ORM\Column(name: 'is_boot_strapping')]
    private bool $bootStrapping;

    #[ORM\Column(name: 'is_reserved')]
    private bool $reserved;

    #[ORM\Column(name: 'is_active')]
    private bool $active;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $notes;

    #[ORM\Column(name: 'created_at')]
    private DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'updated_at')]
    private DateTimeImmutable $updatedAt;

    /**
     * Creates a pin belonging to a specific hardware model.
     *
     * @param list<HardwarePinCapability> $capabilities
     */
    public function __construct(HardwareModel $hardwareModel, string $identifier, HardwarePinType $type, ?int $physicalNumber = null, ?string $label = null, array $capabilities = [], ?int $maximumVoltageMillivolts = null, bool $bootStrapping = false, bool $reserved = false, ?string $notes = null,) {

        $this->id = Uuid::v4()->toRfc4122();
        $this->hardwareModel = $hardwareModel;

        $this->identifier = self::normalizeIdentifier($identifier);
        $this->type = $type;
        $this->physicalNumber = self::normalizePhysicalNumber($physicalNumber);
        $this->label = self::normalizeLabel($label ?? $identifier);
        $this->capabilities = self::normalizeCapabilities($capabilities);

        $this->maximumVoltageMillivolts = self::normalizeVoltage($maximumVoltageMillivolts);

        $this->bootStrapping = $bootStrapping;
        $this->reserved = $reserved;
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

    public function getHardwareModel(): HardwareModel
    {
        return $this->hardwareModel;
    }

    public function getIdentifier(): string
    {
        return $this->identifier;
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    public function getPhysicalNumber(): ?int
    {
        return $this->physicalNumber;
    }

    public function getType(): HardwarePinType
    {
        return $this->type;
    }

    /**
     * Converts the stored capability values back into enum instances.
     *
     * @return list<HardwarePinCapability>
     */
    public function getCapabilities(): array
    {
        return array_map(static fn (string $value): HardwarePinCapability => HardwarePinCapability::from($value), $this->capabilities);
    }

    /**
     * Determines whether this pin supports a specific hardware capability.
     */
    public function hasCapability(HardwarePinCapability $capability): bool
    {
        return in_array($capability, $this->getCapabilities(), true);
    }

    public function getMaximumVoltageMillivolts(): ?int
    {
        return $this->maximumVoltageMillivolts;
    }

    public function isBootStrapping(): bool
    {
        return $this->bootStrapping;
    }

    public function isReserved(): bool
    {
        return $this->reserved;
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
     * Updates the descriptive information of this pin.
     */
    public function updateDetails(string $label, ?int $physicalNumber, ?string $notes,): void {

        $this->label = self::normalizeLabel($label);
        $this->physicalNumber = self::normalizePhysicalNumber($physicalNumber);
        $this->notes = self::normalizeNotes($notes);

        $this->touch();
    }

    /**
     * Replaces the set of capabilities supported by this pin.
     *
     * @param list<HardwarePinCapability> $capabilities
     */
    public function updateCapabilities(array $capabilities): void
    {
        $this->capabilities = self::normalizeCapabilities($capabilities);

        $this->touch();
    }

    /**
     * Updates the maximum permitted voltage for this pin.
     *
     * The value is stored in millivolts to avoid floating-point precision
     * problems in electrical specifications.
     */
    public function updateMaximumVoltage(?int $millivolts): void
    {
        $this->maximumVoltageMillivolts = self::normalizeVoltage($millivolts);

        $this->touch();
    }

    /**
     * Indicates whether the pin is reserved by the board design.
     *
     * Reserved pins remain in the hardware catalogue but should not be
     * automatically offered for ordinary project allocation.
     */
    public function setReserved(bool $reserved): void
    {
        $this->reserved = $reserved;

        $this->touch();
    }

    public function setBootStrapping(bool $bootStrapping): void
    {
        $this->bootStrapping = $bootStrapping;

        $this->touch();
    }

    public function activate(): void
    {
        $this->active = true;

        $this->touch();
    }

    public function deactivate(): void
    {
        $this->active = false;

        $this->touch();
    }

    /**
     * Determines whether the physical pin can carry an interface signal.
     *
     * This does not mean the pin is currently available to a project.
     * Reservation and allocation are handled separately.
     */
    public function canCarrySignal(): bool
    {
        return $this->active && $this->type->canCarrySignal();
    }

    #[ORM\PreUpdate]
    public function updateTimestamp(): void
    {
        $this->updatedAt = new DateTimeImmutable();
    }

    private function touch(): void
    {
        $this->updatedAt = new DateTimeImmutable();
    }

    private static function normalizeIdentifier(string $identifier): string
    {
        $identifier = strtoupper(trim($identifier));

        if ($identifier === '' || strlen($identifier) > 40 || !preg_match('/^[A-Z0-9_]+$/', $identifier)) {
            throw new InvalidArgumentException('The pin identifier must contain only letters, numbers and underscores.');
        }

        return $identifier;
    }

    private static function normalizeLabel(string $label): string
    {
        $label = trim($label);

        if ($label === '' || mb_strlen($label) > 100) {
            throw new InvalidArgumentException('The pin label must contain between 1 and 100 characters.');
        }

        return $label;
    }

    private static function normalizePhysicalNumber(?int $number): ?int
    {
        if ($number !== null && $number < 1) {
            throw new InvalidArgumentException('The physical pin number must be greater than zero.');
        }

        return $number;
    }

    private static function normalizeVoltage(?int $millivolts): ?int
    {
        if ($millivolts !== null && $millivolts < 1) {
            throw new InvalidArgumentException('The maximum pin voltage must be greater than zero millivolts.');
        }

        return $millivolts;
    }

    /**
     * @param list<HardwarePinCapability> $capabilities
     * @return list<string>
     */
    private static function normalizeCapabilities(array $capabilities): array
    {
        $values = [];

        foreach ($capabilities as $capability) {
            if (!$capability instanceof HardwarePinCapability) {
                throw new InvalidArgumentException('Every pin capability must be a HardwarePinCapability enum.');
            }

            $values[] = $capability->value;
        }

        return array_values(array_unique($values));
    }

    private static function normalizeNotes(?string $notes): ?string
    {
        if ($notes === null) {
            return null;
        }

        $notes = trim($notes);

        return $notes === '' ? null : $notes;
    }
}
