<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Domain\Entity;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use InvalidArgumentException;
use Symfony\Component\Uid\Uuid;

/**
 * Represents a hardware manufacturer in the OmniESP catalog.
 *
 * Manufacturers are independent of hardware families because one
 * manufacturer may produce devices belonging to several families.
 *
 * Examples include manufacturers of microcontroller boards and
 * Linux single-board computers.
 *
 * Manufacturer records are not deleted when they are no longer active.
 * Existing hardware models may still reference them.
 */
#[ORM\Entity]
#[ORM\Table(name: 'hardware_manufacturer', indexes: [new ORM\Index(name: 'idx_hardware_manufacturer_active', columns: ['is_active']),])]
#[ORM\HasLifecycleCallbacks]
class HardwareManufacturer
{
    /**
     * Unique manufacturer identifier.
     */
    #[ORM\Id]
    #[ORM\Column(type: 'guid', unique: true)]
    private string $id;

    /**
     * Immutable machine-readable manufacturer code.
     */
    #[ORM\Column(length: 64, unique: true)]
    private string $code;

    /**
     * Manufacturer's display name.
     */
    #[ORM\Column(length: 160)]
    private string $name;

    /**
     * Official manufacturer website.
     */
    #[ORM\Column(length: 2048, nullable: true)]
    private ?string $websiteUrl = null;

    /**
     * Optional manufacturer description.
     */
    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $description = null;

    /**
     * Determines whether the manufacturer appears in new catalog selections.
     */
    #[ORM\Column(name: 'is_active', type: 'boolean')]
    private bool $isActive = true;

    /**
     * Manufacturer creation timestamp.
     */
    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private DateTimeImmutable $createdAt;

    /**
     * Manufacturer last modification timestamp.
     */
    #[ORM\Column(name: 'updated_at', type: 'datetime_immutable')]
    private DateTimeImmutable $updatedAt;

    /**
     * Creates a manufacturer.
     *
     * @param string $code Stable machine-readable identifier.
     * @param string $name Manufacturer display name.
     * @param string|null $websiteUrl Official website URL.
     * @param string|null $description Manufacturer description.
     */
    public function __construct(string $code, string $name, ?string $websiteUrl = null, ?string $description = null,) {

        $this->id = Uuid::v4()->toRfc4122();
        $this->code = self::normalizeCode($code);
        $this->name = self::normalizeName($name);
        $this->websiteUrl = self::normalizeWebsiteUrl($websiteUrl);
        $this->description = self::normalizeDescription($description);

        $now = new DateTimeImmutable();

        $this->createdAt = $now;
        $this->updatedAt = $now;
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getWebsiteUrl(): ?string
    {
        return $this->websiteUrl;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function isActive(): bool
    {
        return $this->isActive;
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
     * Changes the manufacturer's display name.
     */
    public function rename(string $name): void
    {
        $this->name = self::normalizeName($name);
        $this->touch();
    }

    /**
     * Changes the official manufacturer website.
     */
    public function changeWebsiteUrl(?string $websiteUrl): void
    {
        $this->websiteUrl = self::normalizeWebsiteUrl($websiteUrl);
        $this->touch();
    }

    /**
     * Updates the manufacturer description.
     */
    public function updateDescription(?string $description): void
    {
        $this->description = self::normalizeDescription($description);
        $this->touch();
    }

    /**
     * Activates the manufacturer in the catalog.
     */
    public function activate(): void
    {
        if (!$this->isActive) {
            $this->isActive = true;
            $this->touch();
        }
    }

    /**
     * Deactivates the manufacturer without deleting its record.
     */
    public function deactivate(): void
    {
        if ($this->isActive) {
            $this->isActive = false;
            $this->touch();
        }
    }

    /**
     * Normalizes and validates the manufacturer code.
     */
    private static function normalizeCode(string $code): string
    {
        $code = strtolower(trim($code));

        if (strlen($code) < 2 || strlen($code) > 64 || !preg_match('/^[a-z0-9][a-z0-9_-]*$/D', $code)) {
            throw new InvalidArgumentException('Manufacturer code must contain between 2 and 64 valid characters.');
        }

        return $code;
    }

    /**
     * Normalizes and validates the manufacturer's display name.
     */
    private static function normalizeName(string $name): string
    {
        $name = trim($name);

        if ($name === '' || mb_strlen($name) > 160) {
            throw new InvalidArgumentException('Manufacturer name must contain between 1 and 160 characters.');
        }

        return $name;
    }

    /**
     * Normalizes an optional website URL.
     *
     * Only HTTP and HTTPS URLs with a valid host are accepted.
     */
    private static function normalizeWebsiteUrl(?string $websiteUrl): ?string
    {
        if ($websiteUrl === null || trim($websiteUrl) === '') {
            return null;
        }

        $websiteUrl = trim($websiteUrl);

        if (strlen($websiteUrl) > 2048) {
            throw new InvalidArgumentException('Manufacturer website URL cannot exceed 2048 characters.');
        }

        $parts = parse_url($websiteUrl);

        if (filter_var($websiteUrl, FILTER_VALIDATE_URL) === false || !is_array($parts) || !isset($parts['scheme'], $parts['host']) || !in_array(strtolower($parts['scheme']), ['http', 'https'], true)) {
            throw new InvalidArgumentException('Manufacturer website must be a valid HTTP or HTTPS URL.');
        }

        return $websiteUrl;
    }

    /**
     * Normalizes an optional manufacturer description.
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
            throw new InvalidArgumentException('Manufacturer description cannot exceed 10000 characters.');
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
     * Automatically updates the modification timestamp before Doctrine updates.
     */
    #[ORM\PreUpdate]
    public function updateTimestamp(): void
    {
        $this->updatedAt = new DateTimeImmutable();
    }
}
