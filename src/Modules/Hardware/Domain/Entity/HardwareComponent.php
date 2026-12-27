<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Domain\Entity;

use App\Modules\Hardware\Domain\Enum\HardwareComponentCategory;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use InvalidArgumentException;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'hardware_component', indexes: [new ORM\Index(name: 'idx_hw_component_category_active', columns: ['category', 'is_active']),], uniqueConstraints: [new ORM\UniqueConstraint(name: 'uniq_hw_component_code', columns: ['code']),])]
#[ORM\HasLifecycleCallbacks]
class HardwareComponent
{
    #[ORM\Id]
    #[ORM\Column(type: 'guid', unique: true)]
    private string $id;

    #[ORM\Column(length: 40)]
    private string $code;

    #[ORM\Column(length: 150)]
    private string $name;

    #[ORM\Column(enumType: HardwareComponentCategory::class)]
    private HardwareComponentCategory $category;

    #[ORM\Column(name: 'manufacturer_name', length: 150, nullable: true)]
    private ?string $manufacturerName;

    #[ORM\Column(name: 'model_reference', length: 120, nullable: true)]
    private ?string $modelReference;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $description;

    #[ORM\Column(name: 'datasheet_url', length: 2048, nullable: true)]
    private ?string $datasheetUrl;

    #[ORM\Column(name: 'is_integrated_component')]
    private bool $integratedComponent;

    #[ORM\Column(name: 'is_active')]
    private bool $active;

    #[ORM\Column(name: 'created_at')]
    private DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'updated_at')]
    private DateTimeImmutable $updatedAt;

    /**
     * Creates a reusable component catalogue entry.
     *
     * A component is not tied to one specific hardware model. The same
     * component can have different connection profiles for different boards.
     */
    public function __construct(string $code, string $name, HardwareComponentCategory $category, ?string $manufacturerName = null, ?string $modelReference = null, ?string $description = null, ?string $datasheetUrl = null, bool $integratedComponent = false,) {

        $this->id = Uuid::v4()->toRfc4122();

        $this->code = self::normalizeCode($code);
        $this->name = self::normalizeName($name);
        $this->category = $category;
        $this->manufacturerName = self::normalizeOptionalText($manufacturerName, 150, 'Manufacturer name');
        $this->modelReference = self::normalizeOptionalText($modelReference, 120, 'Model reference');
        $this->description = self::normalizeDescription($description);
        $this->datasheetUrl = self::normalizeUrl($datasheetUrl);
        $this->integratedComponent = $integratedComponent;
        $this->active = true;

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

    public function getCategory(): HardwareComponentCategory
    {
        return $this->category;
    }

    public function getManufacturerName(): ?string
    {
        return $this->manufacturerName;
    }

    public function getModelReference(): ?string
    {
        return $this->modelReference;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function getDatasheetUrl(): ?string
    {
        return $this->datasheetUrl;
    }

    public function isIntegratedComponent(): bool
    {
        return $this->integratedComponent;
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
     * Updates the editable catalogue information.
     *
     * The component code remains immutable because it is the stable
     * identifier used to reference this catalogue entry.
     */
    public function updateDetails(string $name, HardwareComponentCategory $category, ?string $manufacturerName, ?string $modelReference, ?string $description, ?string $datasheetUrl, bool $integratedComponent,): void {

        $this->name = self::normalizeName($name);
        $this->category = $category;
        $this->manufacturerName = self::normalizeOptionalText($manufacturerName, 150, 'Manufacturer name');
        $this->modelReference = self::normalizeOptionalText($modelReference, 120, 'Model reference');
        $this->description = self::normalizeDescription($description);
        $this->datasheetUrl = self::normalizeUrl($datasheetUrl);
        $this->integratedComponent = $integratedComponent;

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

        if ($code === '' || strlen($code) > 40 || !preg_match('/^[A-Z][A-Z0-9_]*$/', $code)) {
            throw new InvalidArgumentException('The component code must start with a letter and contain only letters, numbers and underscores.');
        }

        return $code;
    }

    private static function normalizeName(string $name): string
    {
        $name = trim($name);

        if ($name === '' || mb_strlen($name) > 150) {
            throw new InvalidArgumentException('The component name must contain between 1 and 150 characters.');
        }

        return $name;
    }

    private static function normalizeOptionalText(?string $value, int $maximumLength, string $fieldName,): ?string {

        if ($value === null) {
            return null;
        }

        $value = trim($value);

        if ($value === '') {
            return null;
        }

        if (mb_strlen($value) > $maximumLength) {
            throw new InvalidArgumentException(sprintf('%s cannot exceed %d characters.', $fieldName, $maximumLength));
        }

        return $value;
    }

    private static function normalizeDescription(?string $description): ?string
    {
        if ($description === null) {
            return null;
        }

        $description = trim($description);

        return $description === '' ? null : $description;
    }

    /**
     * Accepts only absolute HTTP or HTTPS datasheet URLs.
     */
    private static function normalizeUrl(?string $url): ?string
    {
        if ($url === null || trim($url) === '') {
            return null;
        }

        $url = trim($url);

        if (mb_strlen($url) > 2048 || filter_var($url, FILTER_VALIDATE_URL) === false || !in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true)) {
            throw new InvalidArgumentException('The datasheet URL must be a valid HTTP or HTTPS URL.');
        }

        return $url;
    }
}
