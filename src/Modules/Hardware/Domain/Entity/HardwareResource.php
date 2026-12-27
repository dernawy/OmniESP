<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Domain\Entity;

use App\Modules\Hardware\Domain\Enum\HardwareResourceSharingPolicy;
use App\Modules\Hardware\Domain\Enum\HardwareResourceType;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use InvalidArgumentException;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'hardware_resource', indexes: [new ORM\Index(name: 'idx_hw_resource_model_type', columns: ['hardware_model_id', 'type']), new ORM\Index(name: 'idx_hw_resource_model_active', columns: ['hardware_model_id', 'is_active']),], uniqueConstraints: [new ORM\UniqueConstraint(name: 'uniq_hw_resource_model_code', columns: ['hardware_model_id', 'code']),])]
#[ORM\HasLifecycleCallbacks]
class HardwareResource
{
    #[ORM\Id]
    #[ORM\Column(type: 'guid', unique: true)]
    private string $id;

    #[ORM\ManyToOne(targetEntity: HardwareModel::class)]
    #[ORM\JoinColumn(name: 'hardware_model_id', referencedColumnName: 'id', nullable: false, onDelete: 'RESTRICT')]
    private HardwareModel $hardwareModel;

    #[ORM\ManyToOne(targetEntity: HardwarePin::class)]
    #[ORM\JoinColumn(name: 'hardware_pin_id', referencedColumnName: 'id', nullable: true, onDelete: 'RESTRICT')]
    private ?HardwarePin $hardwarePin;

    #[ORM\ManyToOne(targetEntity: HardwareInterface::class)]
    #[ORM\JoinColumn(name: 'hardware_interface_id', referencedColumnName: 'id', nullable: true, onDelete: 'RESTRICT')]
    private ?HardwareInterface $hardwareInterface;

    #[ORM\Column(length: 40)]
    private string $code;

    #[ORM\Column(length: 120)]
    private string $name;

    #[ORM\Column(enumType: HardwareResourceType::class)]
    private HardwareResourceType $type;

    #[ORM\Column(enumType: HardwareResourceSharingPolicy::class)]
    private HardwareResourceSharingPolicy $sharingPolicy;

    #[ORM\Column(nullable: true)]
    private ?int $capacity;

    #[ORM\Column(name: 'capacity_unit', length: 40, nullable: true)]
    private ?string $capacityUnit;

    /**
     * Unit used to express the resource capacity.
     *
     * Examples: channels, bytes, kilobytes, cores, devices.
     *
     * Null means that the resource does not use a measurable unit.
     */
    #[ORM\Column(name: 'unit', type: 'string', length: 50, nullable: true)]
    private ?string $unit = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $description;

    #[ORM\Column(name: 'is_active')]
    private bool $active;

    #[ORM\Column(name: 'created_at')]
    private DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'updated_at')]
    private DateTimeImmutable $updatedAt;

    public function __construct(HardwareModel $hardwareModel, string $code, string $name, HardwareResourceType $type, HardwareResourceSharingPolicy $sharingPolicy, ?HardwarePin $hardwarePin = null, ?HardwareInterface $hardwareInterface = null, ?int $capacity = null, ?string $capacityUnit = null, ?string $description = null,) {

        if (!$hardwareModel->isActive()) {
            throw new InvalidArgumentException('An inactive hardware model cannot receive new resource definitions.');
        }

        self::validateHardwareReferences($hardwareModel, $type, $hardwarePin, $hardwareInterface);

        self::validateCapacity($sharingPolicy, $capacity);

        $this->id = Uuid::v4()->toRfc4122();
        $this->hardwareModel = $hardwareModel;
        $this->hardwarePin = $hardwarePin;
        $this->hardwareInterface = $hardwareInterface;
        $this->code = self::normalizeCode($code);
        $this->name = self::normalizeName($name);
        $this->type = $type;
        $this->sharingPolicy = $sharingPolicy;
        $this->capacity = $capacity;
        $this->capacityUnit = self::normalizeOptionalText($capacityUnit, 40);
        $this->description = self::normalizeOptionalText($description, 10000);
        $this->active = true;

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

    public function getHardwarePin(): ?HardwarePin
    {
        return $this->hardwarePin;
    }

    public function getHardwareInterface(): ?HardwareInterface
    {
        return $this->hardwareInterface;
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getType(): HardwareResourceType
    {
        return $this->type;
    }

    public function getSharingPolicy(): HardwareResourceSharingPolicy
    {
        return $this->sharingPolicy;
    }

    public function getCapacity(): ?int
    {
        return $this->capacity;
    }

    /**
     * Returns the unit used to express the resource capacity.
     *
     * @return string|null The resource capacity unit, or null if not applicable.
     */
    public function getUnit(): ?string
    {
        return $this->unit;
    }

    /**
     * Updates the resource capacity unit.
     *
     * @param string|null $unit The unit, or null if not applicable.
     *
     * @throws \InvalidArgumentException When the unit exceeds 50 characters.
     */
    public function setUnit(?string $unit): void
    {
        $unit = $unit !== null ? trim($unit) : null;

        if ($unit === '') {
            $unit = null;
        }

        if ($unit !== null && mb_strlen($unit) > 50) {
            throw new \InvalidArgumentException(
                'The resource unit cannot exceed 50 characters.'
            );
        }

        $this->unit = $unit;
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getCapacityUnit(): ?string
    {
        return $this->capacityUnit;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function isActive(): bool
    {
        return $this->active;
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
     * Updates editable resource metadata and its sharing configuration.
     *
     * The resource's identity, hardware model, type and physical association
     * remain immutable. Changing those properties should create a new
     * resource definition instead.
     */
    public function updateDetails(string $name, HardwareResourceSharingPolicy $sharingPolicy, ?int $capacity, ?string $capacityUnit, ?string $description,): void {

        self::validateCapacity($sharingPolicy, $capacity);

        $this->name = self::normalizeName($name);
        $this->sharingPolicy = $sharingPolicy;
        $this->capacity = $capacity;
        $this->capacityUnit = self::normalizeOptionalText($capacityUnit, 40);
        $this->description = self::normalizeOptionalText($description, 10000);

        $this->touch();
    }

    public function activate(): void
    {
        if (!$this->hardwareModel->isActive()) {
            throw new InvalidArgumentException('The hardware model must be active before its resource can be activated.');
        }

        if ($this->hardwarePin !== null && !$this->hardwarePin->isActive()) {
            throw new InvalidArgumentException('The associated hardware pin is inactive.');
        }

        if ($this->hardwareInterface !== null && !$this->hardwareInterface->isActive()) {
            throw new InvalidArgumentException('The associated hardware interface is inactive.');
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

    private static function validateHardwareReferences(HardwareModel $hardwareModel, HardwareResourceType $type, ?HardwarePin $hardwarePin, ?HardwareInterface $hardwareInterface,): void {

        if ($hardwarePin !== null && $hardwarePin->getHardwareModel() !== $hardwareModel) {
            throw new InvalidArgumentException('The resource pin must belong to the selected hardware model.');
        }

        if ($hardwareInterface !== null && $hardwareInterface->getHardwareModel() !== $hardwareModel) {
            throw new InvalidArgumentException('The resource interface must belong to the selected hardware model.');
        }

        if ($hardwarePin !== null && !$hardwarePin->isActive()) {
            throw new InvalidArgumentException('An inactive pin cannot be associated with a new resource.');
        }

        if ($hardwareInterface !== null && !$hardwareInterface->isActive()) {
            throw new InvalidArgumentException('An inactive interface cannot be associated with a new resource.');
        }

        if ($type === HardwareResourceType::GPIO_PIN && ($hardwarePin === null || $hardwareInterface !== null || !$hardwarePin->canCarrySignal())) {
            throw new InvalidArgumentException('A GPIO pin resource requires an active signal-capable pin and no interface reference.');
        }

        if ($type === HardwareResourceType::HARDWARE_INTERFACE && ($hardwareInterface === null || $hardwarePin !== null)) {
            throw new InvalidArgumentException('A hardware interface resource requires an interface reference and no pin reference.');
        }

        if (!in_array($type, [HardwareResourceType::GPIO_PIN, HardwareResourceType::HARDWARE_INTERFACE,], true) && ($hardwarePin !== null || $hardwareInterface !== null)) {
            throw new InvalidArgumentException('This resource type cannot directly reference a pin or interface.');
        }
    }

    private static function validateCapacity(HardwareResourceSharingPolicy $sharingPolicy, ?int $capacity,): void {

        if ($capacity !== null && $capacity < 1) {
            throw new InvalidArgumentException('Resource capacity must be greater than zero.');
        }

        if ($sharingPolicy === HardwareResourceSharingPolicy::CAPACITY_LIMITED && $capacity === null) {
            throw new InvalidArgumentException('A capacity-limited resource must define its capacity.');
        }
    }

    private static function normalizeCode(string $code): string
    {
        $code = strtoupper(trim($code));

        if ($code === '' || strlen($code) > 40 || !preg_match('/^[A-Z][A-Z0-9_]*$/', $code)) {
            throw new InvalidArgumentException('The resource code must start with a letter and contain only letters, numbers and underscores.');
        }

        return $code;
    }

    private static function normalizeName(string $name): string
    {
        $name = trim($name);

        if ($name === '' || mb_strlen($name) > 120) {
            throw new InvalidArgumentException('The resource name must contain between 1 and 120 characters.');
        }

        return $name;
    }

    private static function normalizeOptionalText(?string $value, int $maximumLength,): ?string {

        if ($value === null) {
            return null;
        }

        $value = trim($value);

        if ($value === '') {
            return null;
        }

        if (mb_strlen($value) > $maximumLength) {
            throw new InvalidArgumentException(sprintf('This value cannot exceed %d characters.', $maximumLength));
        }

        return $value;
    }

    private function touch(): void
    {
        $this->updatedAt = new DateTimeImmutable();
    }
}
