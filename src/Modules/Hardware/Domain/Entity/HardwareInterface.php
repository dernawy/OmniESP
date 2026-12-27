<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Domain\Entity;

use App\Modules\Hardware\Domain\Enum\HardwareInterfaceType;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use InvalidArgumentException;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'hardware_interface', indexes: [new ORM\Index(name: 'idx_hw_interface_model_type', columns: ['hardware_model_id', 'type']),], uniqueConstraints: [new ORM\UniqueConstraint(name: 'uniq_hw_interface_model_code', columns: ['hardware_model_id', 'code']),])]
#[ORM\HasLifecycleCallbacks]
class HardwareInterface
{
    #[ORM\Id]
    #[ORM\Column(type: 'guid', unique: true)]
    private string $id;

    #[ORM\ManyToOne(targetEntity: HardwareModel::class)]
    #[ORM\JoinColumn(name: 'hardware_model_id', referencedColumnName: 'id', nullable: false, onDelete: 'RESTRICT')]
    private HardwareModel $hardwareModel;

    #[ORM\Column(length: 32)]
    private string $code;

    #[ORM\Column(enumType: HardwareInterfaceType::class)]
    private HardwareInterfaceType $type;

    #[ORM\Column(length: 120)]
    private string $name;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $description;

    #[ORM\Column(name: 'maximum_frequency_hz', type: 'bigint', nullable: true)]
    private ?string $maximumFrequencyHz;

    #[ORM\Column(name: 'is_hardware_peripheral')]
    private bool $hardwarePeripheral;

    #[ORM\Column(name: 'supports_multiple_devices')]
    private bool $supportsMultipleDevices;

    #[ORM\Column(name: 'is_active')]
    private bool $active;

    #[ORM\Column(name: 'created_at')]
    private DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'updated_at')]
    private DateTimeImmutable $updatedAt;

    /**
     * Creates an interface instance for a hardware model.
     *
     * Example codes: UART0, I2C1, SPI2, I2S0.
     */
    public function __construct(HardwareModel $hardwareModel, string $code, HardwareInterfaceType $type, string $name, ?string $description = null, ?int $maximumFrequencyHz = null, bool $hardwarePeripheral = true, bool $supportsMultipleDevices = false,) {
        $this->id = Uuid::v4()->toRfc4122();
        $this->hardwareModel = $hardwareModel;
        $this->code = self::normalizeCode($code);
        $this->type = $type;
        $this->name = self::normalizeName($name);
        $this->description = self::normalizeDescription($description);
        $this->maximumFrequencyHz = self::normalizeFrequency($maximumFrequencyHz);
        $this->hardwarePeripheral = $hardwarePeripheral;
        $this->supportsMultipleDevices = $supportsMultipleDevices;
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

    public function getCode(): string
    {
        return $this->code;
    }

    public function getType(): HardwareInterfaceType
    {
        return $this->type;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    /**
     * Doctrine stores BIGINT values as strings.
     *
     * Convert to an integer for application-level use.
     */
    public function getMaximumFrequencyHz(): ?int
    {
        return $this->maximumFrequencyHz !== null ? (int) $this->maximumFrequencyHz : null;
    }

    public function isHardwarePeripheral(): bool
    {
        return $this->hardwarePeripheral;
    }

    public function supportsMultipleDevices(): bool
    {
        return $this->supportsMultipleDevices;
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
     * Updates the interface's descriptive and technical information.
     *
     * The interface code and type remain immutable because they identify
     * the peripheral instance in the hardware catalogue.
     */
    public function updateDetails(string $name, ?string $description, ?int $maximumFrequencyHz, bool $supportsMultipleDevices,): void {
        $this->name = self::normalizeName($name);
        $this->description = self::normalizeDescription($description);
        $this->maximumFrequencyHz = self::normalizeFrequency($maximumFrequencyHz);
        $this->supportsMultipleDevices = $supportsMultipleDevices;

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

    #[ORM\PreUpdate]
    public function updateTimestamp(): void
    {
        $this->updatedAt = new DateTimeImmutable();
    }

    private function touch(): void
    {
        $this->updatedAt = new DateTimeImmutable();
    }

    private static function normalizeCode(string $code): string
    {
        $code = strtoupper(trim($code));

        if ($code === '' || strlen($code) > 32 || !preg_match('/^[A-Z][A-Z0-9_]*$/', $code)) {
            throw new InvalidArgumentException('The interface code must start with a letter and contain only letters, numbers and underscores.');
        }

        return $code;
    }

    private static function normalizeName(string $name): string
    {
        $name = trim($name);

        if ($name === '' || mb_strlen($name) > 120) {
            throw new InvalidArgumentException('The interface name must contain between 1 and 120 characters.');
        }

        return $name;
    }

    private static function normalizeDescription(?string $description): ?string
    {
        if ($description === null) {
            return null;
        }

        $description = trim($description);

        return $description === '' ? null : $description;
    }

    private static function normalizeFrequency(?int $frequencyHz): ?string
    {
        if ($frequencyHz === null) {
            return null;
        }

        if ($frequencyHz < 1) {
            throw new InvalidArgumentException('The maximum interface frequency must be greater than zero hertz.');
        }

        return (string) $frequencyHz;
    }
}
