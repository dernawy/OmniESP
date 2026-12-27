<?php

declare(strict_types=1);

namespace App\Modules\FeatureCatalog\Domain\Entity;

use App\Modules\FeatureCatalog\Domain\Enum\FeatureLifecycleStatus;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use InvalidArgumentException;
use Symfony\Component\Uid\Uuid;

/**
 * Represents a reusable functional capability in the OmniESP catalog.
 *
 * A feature definition describes what a project can implement without
 * storing project-specific configuration, hardware assignments or
 * firmware implementation details.
 *
 * Examples include Internet Radio, MP3 Player, Sensor Acquisition,
 * Display Management and Network Connectivity.
 *
 * Configuration parameter definitions and implementation providers
 * are managed by their respective FeatureCatalog entities.
 *
 * Security and integrity considerations:
 * - Feature codes are stable, normalized identifiers.
 * - Feature names and descriptions are validated.
 * - Only active categories can receive new feature definitions.
 * - Lifecycle transitions are explicitly controlled.
 * - Archived features cannot be reactivated through ordinary activation.
 * - Metadata must be JSON-compatible.
 */
#[ORM\Entity]
#[ORM\Table(name: 'feature_definition')]
#[ORM\Index(name: 'idx_feature_definition_category_status', columns: ['category_id', 'lifecycle_status'])]
#[ORM\Index(name: 'idx_feature_definition_status', columns: ['lifecycle_status'])]
#[ORM\UniqueConstraint(name: 'uniq_feature_definition_code', columns: ['code'])]
#[ORM\HasLifecycleCallbacks]
class FeatureDefinition
{
    /**
     * Unique feature identifier.
     */
    #[ORM\Id]
    #[ORM\Column(type: 'guid', unique: true)]
    private string $id;

    /**
     * Stable feature code used by application logic and integrations.
     */
    #[ORM\Column(length: 100)]
    private string $code;

    /**
     * Human-readable feature name.
     */
    #[ORM\Column(length: 180)]
    private string $name;

    /**
     * Functional description of the feature.
     */
    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $description = null;

    /**
     * Category organizing this feature in the catalog.
     */
    #[ORM\ManyToOne(targetEntity: FeatureCategory::class, inversedBy: 'featureDefinitions')]
    #[ORM\JoinColumn(name: 'category_id', referencedColumnName: 'id', nullable: false, onDelete: 'RESTRICT')]
    private FeatureCategory $category;

    /**
     * Current lifecycle state of the feature.
     */
    #[ORM\Column(name: 'lifecycle_status', type: 'string', length: 20, enumType: FeatureLifecycleStatus::class)]
    private FeatureLifecycleStatus $lifecycleStatus;

    /**
     * Version number of the feature configuration schema.
     *
     * This version is independent from the overall feature definition
     * and will be used by configuration schema evolution workflows.
     */
    #[ORM\Column(name: 'configuration_schema_version', type: 'integer')]
    private int $configurationSchemaVersion = 1;

    /**
     * Extensible catalog metadata.
     *
     * This field must contain JSON-compatible values only. It is not
     * intended to replace typed domain properties or parameter definitions.
     *
     * @var array<string, mixed>
     */
    #[ORM\Column(type: 'json')]
    private array $metadata = [];

    /**
     * Date and time when the feature was created.
     */
    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private DateTimeImmutable $createdAt;

    /**
     * Date and time when the feature was last modified.
     */
    #[ORM\Column(name: 'updated_at', type: 'datetime_immutable')]
    private DateTimeImmutable $updatedAt;

    /**
     * Creates a feature definition.
     *
     * New feature definitions always start in DRAFT status.
     *
     * @param string $code Stable feature identifier.
     * @param string $name Human-readable feature name.
     * @param FeatureCategory $category Owning catalog category.
     * @param string|null $description Functional description.
     * @param array<string, mixed> $metadata Additional JSON-compatible metadata.
     *
     * @throws InvalidArgumentException If supplied values are invalid
     *                                  or the category is inactive.
     */
    public function __construct(string $code, string $name, FeatureCategory $category, ?string $description = null, array $metadata = [],) {

        if (!$category->isActive()) {
            throw new InvalidArgumentException('An inactive category cannot receive new feature definitions.');
        }

        $this->id = Uuid::v4()->toRfc4122();

        $this->code = self::normalizeCode($code);
        $this->name = self::normalizeName($name);
        $this->description = self::normalizeDescription($description);
        $this->lifecycleStatus = FeatureLifecycleStatus::DRAFT;
        $this->configurationSchemaVersion = 1;
        $this->metadata = self::validateMetadata($metadata);

        $this->category = $category;
        $this->category->addFeatureDefinition($this);

        $now = new DateTimeImmutable();

        $this->createdAt = $now;
        $this->updatedAt = $now;
    }

    /**
     * Returns the unique feature identifier.
     */
    public function getId(): string
    {
        return $this->id;
    }

    /**
     * Returns the stable feature code.
     */
    public function getCode(): string
    {
        return $this->code;
    }

    /**
     * Returns the human-readable feature name.
     */
    public function getName(): string
    {
        return $this->name;
    }

    /**
     * Returns the feature description.
     */
    public function getDescription(): ?string
    {
        return $this->description;
    }

    /**
     * Returns the category organizing this feature.
     */
    public function getCategory(): FeatureCategory
    {
        return $this->category;
    }

    /**
     * Returns the current lifecycle status.
     */
    public function getLifecycleStatus(): FeatureLifecycleStatus
    {
        return $this->lifecycleStatus;
    }

    /**
     * Returns the configuration schema version.
     */
    public function getConfigurationSchemaVersion(): int
    {
        return $this->configurationSchemaVersion;
    }

    /**
     * Returns the feature metadata.
     *
     * @return array<string, mixed>
     */
    public function getMetadata(): array
    {
        return $this->metadata;
    }

    /**
     * Returns the feature creation timestamp.
     */
    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    /**
     * Returns the feature modification timestamp.
     */
    public function getUpdatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /**
     * Indicates whether this feature can be selected for new projects.
     */
    public function isSelectable(): bool
    {
        return $this->lifecycleStatus->isSelectable() && $this->category->isActive();
    }

    /**
     * Changes the human-readable feature name.
     */
    public function rename(string $name): void
    {
        $normalizedName = self::normalizeName($name);

        if ($this->name !== $normalizedName) {
            $this->name = $normalizedName;
            $this->touch();
        }
    }

    /**
     * Updates the functional feature description.
     */
    public function updateDescription(?string $description): void
    {
        $normalizedDescription = self::normalizeDescription($description);

        if ($this->description !== $normalizedDescription) {
            $this->description = $normalizedDescription;
            $this->touch();
        }
    }

    /**
     * Changes the feature category.
     *
     * The feature cannot be moved to an inactive category.
     */
    public function changeCategory(FeatureCategory $category): void
    {
        if (!$category->isActive()) {
            throw new InvalidArgumentException('A feature cannot be assigned to an inactive category.');
        }

        if ($this->category === $category) {
            return;
        }

        $this->category->removeFeatureDefinition($this);

        $this->category = $category;
        $this->category->addFeatureDefinition($this);

        $this->touch();
    }

    /**
     * Activates the feature for new project configurations.
     *
     * Archived features cannot be reactivated through this operation.
     */
    public function activate(): void
    {
        if ($this->lifecycleStatus === FeatureLifecycleStatus::ARCHIVED) {
            throw new InvalidArgumentException('An archived feature cannot be reactivated.');
        }

        if (!$this->category->isActive()) {
            throw new InvalidArgumentException('A feature cannot be activated while its category is inactive.');
        }

        if ($this->lifecycleStatus === FeatureLifecycleStatus::ACTIVE) {
            return;
        }

        $this->lifecycleStatus = FeatureLifecycleStatus::ACTIVE;
        $this->touch();
    }

    /**
     * Deprecates the feature without deleting its historical definition.
     *
     * Deprecated features remain identifiable for existing project
     * configurations but cannot be selected for new configurations.
     */
    public function deprecate(): void
    {
        if ($this->lifecycleStatus === FeatureLifecycleStatus::ARCHIVED) {
            throw new InvalidArgumentException('An archived feature cannot be deprecated.');
        }

        if ($this->lifecycleStatus === FeatureLifecycleStatus::DEPRECATED) {
            return;
        }

        $this->lifecycleStatus = FeatureLifecycleStatus::DEPRECATED;
        $this->touch();
    }

    /**
     * Archives the feature permanently through normal lifecycle operations.
     */
    public function archive(): void
    {
        if ($this->lifecycleStatus === FeatureLifecycleStatus::ARCHIVED) {
            return;
        }

        $this->lifecycleStatus = FeatureLifecycleStatus::ARCHIVED;
        $this->touch();
    }

    /**
     * Returns the feature to draft status.
     *
     * This operation is not permitted for archived features.
     */
    public function returnToDraft(): void
    {
        if ($this->lifecycleStatus === FeatureLifecycleStatus::ARCHIVED) {
            throw new InvalidArgumentException('An archived feature cannot return to draft status.');
        }

        if ($this->lifecycleStatus === FeatureLifecycleStatus::DRAFT) {
            return;
        }

        $this->lifecycleStatus = FeatureLifecycleStatus::DRAFT;
        $this->touch();
    }

    /**
     * Increments the configuration schema version.
     *
     * This operation should be called when the feature's configuration
     * contract changes in a way that requires a new schema version.
     */
    public function incrementConfigurationSchemaVersion(): void
    {
        if ($this->configurationSchemaVersion >= 2147483647) {
            throw new InvalidArgumentException('The configuration schema version has reached its maximum value.');
        }

        ++$this->configurationSchemaVersion;
        $this->touch();
    }

    /**
     * Replaces the complete metadata collection.
     *
     * @param array<string, mixed> $metadata JSON-compatible metadata.
     */
    public function replaceMetadata(array $metadata): void
    {
        $metadata = self::validateMetadata($metadata);

        if ($this->metadata !== $metadata) {
            $this->metadata = $metadata;
            $this->touch();
        }
    }

    /**
     * Normalizes and validates a feature code.
     */
    private static function normalizeCode(string $code): string
    {
        $code = strtoupper(trim($code));

        if ($code === '' || mb_strlen($code) > 100 || preg_match('/^[A-Z][A-Z0-9_]*$/', $code) !== 1) {
            throw new InvalidArgumentException('Feature code must start with a letter and contain only letters, numbers and underscores, with a maximum of 100 characters.');
        }

        return $code;
    }

    /**
     * Normalizes and validates a feature name.
     */
    private static function normalizeName(string $name): string
    {
        $name = trim($name);

        if ($name === '' || mb_strlen($name) > 180) {
            throw new InvalidArgumentException('Feature name must contain between 1 and 180 characters.');
        }

        return $name;
    }

    /**
     * Normalizes an optional feature description.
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

        if (mb_strlen($description) > 20000) {
            throw new InvalidArgumentException('Feature description cannot exceed 20000 characters.');
        }

        return $description;
    }

    /**
     * Validates that metadata can be safely serialized as JSON.
     *
     * @param array<string, mixed> $metadata Metadata to validate.
     *
     * @return array<string, mixed> Validated metadata.
     *
     * @throws InvalidArgumentException If metadata contains unsupported
     *                                  values or cannot be JSON-encoded.
     */
    private static function validateMetadata(array $metadata): array
    {
        try {
            json_encode($metadata, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        catch (\JsonException $exception) {
            throw new InvalidArgumentException('Feature metadata must contain JSON-compatible values.', previous: $exception);
        }

        return $metadata;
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
