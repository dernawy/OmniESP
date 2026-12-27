<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Domain\Entity;

use App\Modules\Hardware\Domain\Enum\HardwarePlatformType;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use InvalidArgumentException;
use Symfony\Component\Uid\Uuid;

/**
 * Represents a hardware family in the OmniESP hardware catalog.
 *
 * A family groups hardware models that share a common hardware platform
 * architecture or product family.
 *
 * Examples:
 * - ESP32
 * - ESP8266
 * - STM32
 * - RP2040
 * - Raspberry Pi
 *
 * Each family belongs to exactly one platform type:
 * - MICROCONTROLLER
 * - LINUX_SBC
 *
 * Hardware manufacturers and individual hardware models are managed
 * by separate domain entities.
 *
 * Design considerations:
 * - UUIDs provide stable entity identity.
 * - Family codes are unique and immutable.
 * - Platform classification is immutable.
 * - Families can be deactivated without deleting historical references.
 * - Creation and modification timestamps are maintained automatically.
 */
#[ORM\Entity]
#[ORM\Table(name: 'hardware_family', indexes: [new ORM\Index(name: 'idx_hardware_family_platform_active', columns: ['platform_type', 'is_active']),])]
#[ORM\HasLifecycleCallbacks]
class HardwareFamily
{
    /**
     * Unique identifier of the hardware family.
     */
    #[ORM\Id]
    #[ORM\Column(type: 'guid', unique: true)]
    private string $id;

    /**
     * Unique machine-readable family identifier.
     *
     * Examples:
     * - esp32
     * - esp8266
     * - stm32
     * - rp2040
     * - raspberry_pi
     */
    #[ORM\Column(length: 64, unique: true)]
    private string $code;

    /**
     * Human-readable family name.
     */
    #[ORM\Column(length: 120)]
    private string $name;

    /**
     * Broad hardware architecture to which this family belongs.
     */
    #[ORM\Column(name: 'platform_type', type: 'string', length: 32, enumType: HardwarePlatformType::class)]
    private HardwarePlatformType $platformType;

    /**
     * Optional description of the hardware family.
     */
    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $description = null;

    /**
     * Determines whether the family is available for new configurations.
     */
    #[ORM\Column(name: 'is_active', type: 'boolean')]
    private bool $isActive = true;

    /**
     * Determines the display order in catalog interfaces.
     */
    #[ORM\Column(name: 'sort_order', type: 'integer')]
    private int $sortOrder = 0;

    /**
     * Date and time when the family was created.
     */
    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private DateTimeImmutable $createdAt;

    /**
     * Date and time when the family was last modified.
     */
    #[ORM\Column(name: 'updated_at', type: 'datetime_immutable')]
    private DateTimeImmutable $updatedAt;

    /**
     * Creates a new hardware family.
     *
     * The family code and platform type are intentionally immutable.
     * If a family has been classified incorrectly, it should be
     * deactivated and replaced with a correctly classified family.
     *
     * @param string $code Unique machine-readable family code.
     * @param string $name Human-readable family name.
     * @param HardwarePlatformType $platformType Hardware architecture.
     * @param string|null $description Optional family description.
     * @param int $sortOrder Catalog display order.
     */
    public function __construct(string $code, string $name, HardwarePlatformType $platformType, ?string $description = null, int $sortOrder = 0,) {
        $this->id = Uuid::v4()->toRfc4122();

        $this->code = self::normalizeCode($code);
        $this->name = self::normalizeName($name);
        $this->platformType = $platformType;
        $this->description = self::normalizeDescription($description);
        $this->setSortOrder($sortOrder);

        $now = new DateTimeImmutable();

        $this->createdAt = $now;
        $this->updatedAt = $now;
    }

    /**
     * Returns the family UUID.
     */
    public function getId(): string
    {
        return $this->id;
    }

    /**
     * Returns the immutable machine-readable family code.
     */
    public function getCode(): string
    {
        return $this->code;
    }

    /**
     * Returns the human-readable family name.
     */
    public function getName(): string
    {
        return $this->name;
    }

    /**
     * Returns the platform architecture associated with this family.
     */
    public function getPlatformType(): HardwarePlatformType
    {
        return $this->platformType;
    }

    /**
     * Returns the optional family description.
     */
    public function getDescription(): ?string
    {
        return $this->description;
    }

    /**
     * Indicates whether the family is available for new configurations.
     */
    public function isActive(): bool
    {
        return $this->isActive;
    }

    /**
     * Returns the catalog display order.
     */
    public function getSortOrder(): int
    {
        return $this->sortOrder;
    }

    /**
     * Returns the creation timestamp.
     */
    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    /**
     * Returns the last modification timestamp.
     */
    public function getUpdatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /**
     * Changes the human-readable family name.
     */
    public function rename(string $name): void
    {
        $this->name = self::normalizeName($name);
        $this->touch();
    }

    /**
     * Updates the optional family description.
     */
    public function updateDescription(?string $description): void
    {
        $this->description = self::normalizeDescription($description);
        $this->touch();
    }

    /**
     * Changes the catalog display order.
     *
     * Negative ordering values are not permitted.
     */
    public function setSortOrder(int $sortOrder): void
    {
        if ($sortOrder < 0) {
            throw new InvalidArgumentException('Hardware family sort order cannot be negative.');
        }

        $this->sortOrder = $sortOrder;
        $this->touch();
    }

    /**
     * Activates the hardware family.
     */
    public function activate(): void
    {
        if (!$this->isActive) {
            $this->isActive = true;
            $this->touch();
        }
    }

    /**
     * Deactivates the hardware family without deleting it.
     */
    public function deactivate(): void
    {
        if ($this->isActive) {
            $this->isActive = false;
            $this->touch();
        }
    }

    /**
     * Normalizes and validates a machine-readable family code.
     *
     * Only lowercase letters, numbers, underscores and hyphens are allowed.
     */
    private static function normalizeCode(string $code): string
    {
        $code = strtolower(trim($code));

        if (strlen($code) < 2 || strlen($code) > 64 || !preg_match('/^[a-z0-9][a-z0-9_-]*$/D', $code)) {
            throw new InvalidArgumentException('Hardware family code must contain between 2 and 64 valid characters.');
        }

        return $code;
    }

    /**
     * Normalizes and validates a family name.
     */
    private static function normalizeName(string $name): string
    {
        $name = trim($name);

        if ($name === '' || mb_strlen($name) > 120) {
            throw new InvalidArgumentException('Hardware family name must contain between 1 and 120 characters.');
        }

        return $name;
    }

    /**
     * Normalizes an optional family description.
     */
    private static function normalizeDescription(?string $description): ?string
    {
        if ($description === null) {
            return null;
        }

        $description = trim($description);

        if ($description === '') {
            return null;
        }

        if (mb_strlen($description) > 10000) {
            throw new InvalidArgumentException('Hardware family description cannot exceed 10000 characters.');
        }

        return $description;
    }

    /**
     * Updates the modification timestamp.
     */
    private function touch(): void
    {
        $this->updatedAt = new DateTimeImmutable();
    }

    /**
     * Maintains the modification timestamp before Doctrine updates the row.
     */
    #[ORM\PreUpdate]
    public function updateTimestamp(): void
    {
        $this->updatedAt = new DateTimeImmutable();
    }
}
