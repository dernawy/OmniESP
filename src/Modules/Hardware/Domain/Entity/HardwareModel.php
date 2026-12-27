<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Domain\Entity;

use App\Modules\Hardware\Domain\Enum\HardwareSupportLevel;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use InvalidArgumentException;
use Symfony\Component\Uid\Uuid;
use LogicException;

/**
 * Represents an individual hardware board or device in the OmniESP catalog.
 *
 * A hardware model belongs to:
 * - Exactly one manufacturer.
 * - Exactly one hardware family.
 *
 * Its support level describes OmniESP's responsibility for maintaining
 * and validating the model.
 *
 * Hardware specifications, pins, interfaces and resource definitions
 * are managed separately and will be associated with this model in
 * subsequent implementation steps.
 */
#[ORM\Entity]
#[ORM\Table(name: 'hardware_model', indexes: [new ORM\Index(name: 'idx_hardware_model_family_active', columns: ['family_id', 'is_active']), new ORM\Index(name: 'idx_hardware_model_support_level', columns: ['support_level']),], uniqueConstraints: [new ORM\UniqueConstraint(name: 'uniq_hardware_model_manufacturer_code', columns: ['manufacturer_id', 'model_code']),])]
#[ORM\HasLifecycleCallbacks]
class HardwareModel
{
    /**
     * Unique hardware model identifier.
     */
    #[ORM\Id]
    #[ORM\Column(type: 'guid', unique: true)]
    private string $id;

    /**
     * Manufacturer responsible for this model.
     */
    #[ORM\ManyToOne(targetEntity: HardwareManufacturer::class)]
    #[ORM\JoinColumn(name: 'manufacturer_id', referencedColumnName: 'id', nullable: false, onDelete: 'RESTRICT')]
    private HardwareManufacturer $manufacturer;

    /**
     * Hardware family to which this model belongs.
     */
    #[ORM\ManyToOne(targetEntity: HardwareFamily::class)]
    #[ORM\JoinColumn(name: 'family_id', referencedColumnName: 'id', nullable: false, onDelete: 'RESTRICT')]
    private HardwareFamily $family;

    #[ORM\OneToOne(targetEntity: HardwareModelSpecification::class, mappedBy: 'hardwareModel', cascade: ['persist'], orphanRemoval: true)]
    private ?HardwareModelSpecification $specification = null;

    /**
     * Manufacturer-specific model identifier.
     *
     * The same code may exist for different manufacturers, but not twice
     * for the same manufacturer.
     */
    #[ORM\Column(name: 'model_code', length: 100)]
    private string $modelCode;

    /**
     * Human-readable model name.
     */
    #[ORM\Column(length: 160)]
    private string $name;

    /**
     * OmniESP support responsibility level.
     */
    #[ORM\Column(name: 'support_level', type: 'string', length: 24, enumType: HardwareSupportLevel::class)]
    private HardwareSupportLevel $supportLevel;

    /**
     * Optional model description.
     */
    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $description = null;

    /**
     * Optional manufacturer datasheet URL.
     */
    #[ORM\Column(name: 'datasheet_url', length: 2048, nullable: true)]
    private ?string $datasheetUrl = null;

    /**
     * Optional official product documentation URL.
     */
    #[ORM\Column(name: 'documentation_url', length: 2048, nullable: true)]
    private ?string $documentationUrl = null;

    /**
     * Determines whether the model is available for new configurations.
     */
    #[ORM\Column(name: 'is_active', type: 'boolean')]
    private bool $isActive = true;

    /**
     * Date and time when the model was added to the catalog.
     */
    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private DateTimeImmutable $createdAt;

    /**
     * Date and time when the model was last modified.
     */
    #[ORM\Column(name: 'updated_at', type: 'datetime_immutable')]
    private DateTimeImmutable $updatedAt;

    /**
     * Creates a hardware model.
     *
     * @param HardwareManufacturer $manufacturer Model manufacturer.
     * @param HardwareFamily $family Hardware family.
     * @param string $modelCode Manufacturer-specific model identifier.
     * @param string $name Human-readable model name.
     * @param HardwareSupportLevel $supportLevel OmniESP support level.
     * @param string|null $description Optional model description.
     * @param string|null $datasheetUrl Official datasheet URL.
     * @param string|null $documentationUrl Official documentation URL.
     */
    public function __construct(HardwareManufacturer $manufacturer, HardwareFamily $family, string $modelCode, string $name, HardwareSupportLevel $supportLevel, ?string $description = null, ?string $datasheetUrl = null, ?string $documentationUrl = null,) {
        if (!$manufacturer->isActive()) {
            throw new InvalidArgumentException('An inactive manufacturer cannot be assigned to a new hardware model.');
        }

        if (!$family->isActive()) {
            throw new InvalidArgumentException('An inactive hardware family cannot be assigned to a new hardware model.');
        }

        $this->id = Uuid::v4()->toRfc4122();

        $this->manufacturer = $manufacturer;
        $this->family = $family;
        $this->modelCode = self::normalizeModelCode($modelCode);
        $this->name = self::normalizeName($name);
        $this->supportLevel = $supportLevel;
        $this->description = self::normalizeDescription($description);
        $this->datasheetUrl = self::normalizeUrl($datasheetUrl);
        $this->documentationUrl = self::normalizeUrl($documentationUrl);

        $now = new DateTimeImmutable();

        $this->createdAt = $now;
        $this->updatedAt = $now;
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getManufacturer(): HardwareManufacturer
    {
        return $this->manufacturer;
    }

    public function getFamily(): HardwareFamily
    {
        return $this->family;
    }

    public function getSpecification(): ?HardwareModelSpecification
    {
        return $this->specification;
    }

    public function setSpecification(?HardwareModelSpecification $specification): void {

        if ($specification !== null && $specification->getHardwareModel() !== $this) {
            throw new \InvalidArgumentException('The specification must belong to this hardware model.');
        }

        $this->specification = $specification;
    }

    public function getModelCode(): string
    {
        return $this->modelCode;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getSupportLevel(): HardwareSupportLevel
    {
        return $this->supportLevel;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function getDatasheetUrl(): ?string
    {
        return $this->datasheetUrl;
    }

    public function getDocumentationUrl(): ?string
    {
        return $this->documentationUrl;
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
     * Changes the human-readable model name.
     */
    public function rename(string $name): void
    {
        $this->name = self::normalizeName($name);
        $this->touch();
    }

    /**
     * Changes the model's OmniESP support level.
     */
    public function changeSupportLevel(HardwareSupportLevel $supportLevel): void
    {
        if ($this->supportLevel !== $supportLevel) {
            $this->supportLevel = $supportLevel;
            $this->touch();
        }
    }

    /**
     * Updates the model description.
     */
    public function updateDescription(?string $description): void
    {
        $this->description = self::normalizeDescription($description);
        $this->touch();
    }

    /**
     * Updates the official datasheet URL.
     */
    public function updateDatasheetUrl(?string $datasheetUrl): void
    {
        $this->datasheetUrl = self::normalizeUrl($datasheetUrl);
        $this->touch();
    }

    /**
     * Updates the official documentation URL.
     */
    public function updateDocumentationUrl(?string $documentationUrl): void
    {
        $this->documentationUrl = self::normalizeUrl($documentationUrl);
        $this->touch();
    }

    /**
     * Activates the model if its manufacturer and family are active.
     */
    public function activate(): void
    {
        if (!$this->manufacturer->isActive()) {
            throw new InvalidArgumentException('The model cannot be activated while its manufacturer is inactive.');
        }

        if (!$this->family->isActive()) {
            throw new InvalidArgumentException('The model cannot be activated while its hardware family is inactive.');
        }

        if (!$this->isActive) {
            $this->isActive = true;
            $this->touch();
        }
    }

    /**
     * Deactivates the model without deleting historical catalog information.
     */
    public function deactivate(): void
    {
        if ($this->isActive) {
            $this->isActive = false;
            $this->touch();
        }
    }

    /**
     * Indicates whether this model is officially supported by OmniESP.
     */
    public function isOfficiallySupported(): bool
    {
        return $this->supportLevel->isOfficiallySupported();
    }

    /**
     * Indicates whether this model is experimental.
     */
    public function isExperimental(): bool
    {
        return $this->supportLevel->isExperimental();
    }

    /**
     * Normalizes and validates a manufacturer-specific model code.
     */
    private static function normalizeModelCode(string $modelCode): string
    {
        $modelCode = trim($modelCode);

        if ($modelCode === '' || mb_strlen($modelCode) > 100) {
            throw new InvalidArgumentException('Hardware model code must contain between 1 and 100 characters.');
        }

        return $modelCode;
    }

    /**
     * Normalizes and validates a model name.
     */
    private static function normalizeName(string $name): string
    {
        $name = trim($name);

        if ($name === '' || mb_strlen($name) > 160) {
            throw new InvalidArgumentException('Hardware model name must contain between 1 and 160 characters.');
        }

        return $name;
    }

    /**
     * Normalizes an optional model description.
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
            throw new InvalidArgumentException('Hardware model description cannot exceed 10000 characters.');
        }

        return $description;
    }

    /**
     * Normalizes and validates an optional HTTP or HTTPS URL.
     */
    private static function normalizeUrl(?string $url): ?string
    {
        if ($url === null || trim($url) === '') {
            return null;
        }

        $url = trim($url);

        if (strlen($url) > 2048) {
            throw new InvalidArgumentException('Hardware documentation URL cannot exceed 2048 characters.');
        }

        $parts = parse_url($url);

        if (filter_var($url, FILTER_VALIDATE_URL) === false || !is_array($parts) || !isset($parts['scheme'], $parts['host']) || !in_array(strtolower($parts['scheme']), ['http', 'https'], true)) {
            throw new InvalidArgumentException('Hardware documentation URL must be a valid HTTP or HTTPS URL.');
        }

        return $url;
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
