<?php

declare(strict_types=1);

namespace App\Modules\FeatureCatalog\Domain\Entity;

use App\Modules\FeatureCatalog\Domain\Enum\FeatureProviderType;
use App\Modules\FeatureCatalog\Domain\Enum\FeatureSupportLevel;
use App\Modules\FeatureCatalog\Domain\ValueObject\FeatureProviderMetadata;
use Doctrine\ORM\Mapping as ORM;
use InvalidArgumentException;

/**
 * Describes an implementation provider for a feature on a target platform.
 *
 * A feature can have multiple providers, for example different libraries
 * or frameworks that implement the same feature on the same platform.
 *
 * Platform, framework, and toolchain identifiers are stored as catalog
 * identifiers rather than Doctrine relationships. This avoids coupling
 * FeatureCatalog persistence to PlatformCatalog entities.
 *
 * This entity contains descriptive implementation metadata only.
 * It does not execute or generate firmware.
 */
#[ORM\Entity]
#[ORM\Table(name: 'feature_provider')]
#[ORM\Index(name: 'idx_feature_provider_platform', columns: ['platform_code'])]
#[ORM\Index(name: 'idx_feature_provider_support', columns: ['support_level'])]
#[ORM\Index(name: 'idx_feature_provider_feature_platform', columns: ['feature_definition_id', 'platform_code'])]
#[ORM\Index(name: 'idx_feature_provider_enabled', columns: ['is_enabled'])]
#[ORM\UniqueConstraint(name: 'uniq_feature_provider_feature_code', columns: ['feature_definition_id', 'code'])]
class FeatureProvider
{
    /**
     * Database-generated identifier.
     */
    #[ORM\Id]
    #[ORM\Column(type: 'guid')]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: 'doctrine.uuid_generator')]
    private ?string $id = null;

    /**
     * Feature implemented by this provider.
     */
    #[ORM\ManyToOne(targetEntity: FeatureDefinition::class)]
    #[ORM\JoinColumn(name: 'feature_definition_id', referencedColumnName: 'id', nullable: false, onDelete: 'RESTRICT')]
    private FeatureDefinition $featureDefinition;

    /**
     * Unique provider code within its feature.
     */
    #[ORM\Column(type: 'string', length: 100)]
    private string $code;

    /**
     * Human-readable provider name.
     */
    #[ORM\Column(type: 'string', length: 150)]
    private string $name;

    /**
     * Optional provider description.
     */
    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $description = null;

    /**
     * General implementation approach.
     */
    #[ORM\Column(name: 'provider_type', type: 'string', length: 20, enumType: FeatureProviderType::class)]
    private FeatureProviderType $providerType;

    /**
     * Target platform identifier owned by PlatformCatalog.
     *
     * This is an identifier reference, not a Doctrine association.
     */
    #[ORM\Column(name: 'platform_code', type: 'string', length: 100)]
    private string $platformCode;

    /**
     * Optional framework name or identifier.
     */
    #[ORM\Column(name: 'framework_name', type: 'string', length: 150, nullable: true)]
    private ?string $frameworkName = null;

    /**
     * Optional toolchain name or identifier.
     */
    #[ORM\Column(name: 'toolchain_name', type: 'string', length: 150, nullable: true)]
    private ?string $toolchainName = null;

    /**
     * Optional library or implementation version constraint.
     *
     * This is descriptive metadata. Build is responsible for interpreting
     * version constraints when it resolves actual build dependencies.
     */
    #[ORM\Column(name: 'version_constraint', type: 'string', length: 100, nullable: true)]
    private ?string $versionConstraint = null;

    /**
     * Provider maturity and availability level.
     */
    #[ORM\Column(name: 'support_level', type: 'string', length: 20, enumType: FeatureSupportLevel::class)]
    private FeatureSupportLevel $supportLevel;

    /**
     * Additional JSON-compatible implementation metadata.
     *
     * @var array<string, mixed>
     */
    #[ORM\Column(type: 'json')]
    private array $metadata = [];

    /**
     * Indicates whether the provider is available for new use.
     */
    #[ORM\Column(name: 'is_enabled', type: 'boolean')]
    private bool $isEnabled = true;

    /**
     * Creation timestamp.
     */
    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    /**
     * Last modification timestamp.
     */
    #[ORM\Column(name: 'updated_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $updatedAt;

    /**
     * Creates a feature provider.
     *
     * @throws InvalidArgumentException When any supplied value is invalid.
     */
    public function __construct(FeatureDefinition $featureDefinition, string $code, string $name, FeatureProviderType $providerType, string $platformCode, FeatureSupportLevel $supportLevel = FeatureSupportLevel::CATALOGUED, ?string $description = null, ?string $frameworkName = null, ?string $toolchainName = null, ?string $versionConstraint = null, ?FeatureProviderMetadata $metadata = null) {

        $this->featureDefinition = $featureDefinition;
        $this->providerType = $providerType;
        $this->supportLevel = $supportLevel;

        $this->changeCode($code);
        $this->rename($name);
        $this->changePlatformCode($platformCode);
        $this->changeDescription($description);
        $this->changeFrameworkName($frameworkName);
        $this->changeToolchainName($toolchainName);
        $this->changeVersionConstraint($versionConstraint);
        $this->changeMetadata($metadata ?? new FeatureProviderMetadata());

        $now = new \DateTimeImmutable();

        $this->createdAt = $now;
        $this->updatedAt = $now;
    }

    /**
     * Returns the provider identifier.
     */
    public function getId(): ?string
    {
        return $this->id;
    }

    /**
     * Returns the feature implemented by this provider.
     */
    public function getFeatureDefinition(): FeatureDefinition
    {
        return $this->featureDefinition;
    }

    /**
     * Returns the provider code.
     */
    public function getCode(): string
    {
        return $this->code;
    }

    /**
     * Returns the provider name.
     */
    public function getName(): string
    {
        return $this->name;
    }

    /**
     * Returns the provider description.
     */
    public function getDescription(): ?string
    {
        return $this->description;
    }

    /**
     * Returns the provider type.
     */
    public function getProviderType(): FeatureProviderType
    {
        return $this->providerType;
    }

    /**
     * Returns the target platform code.
     */
    public function getPlatformCode(): string
    {
        return $this->platformCode;
    }

    /**
     * Returns the optional framework name.
     */
    public function getFrameworkName(): ?string
    {
        return $this->frameworkName;
    }

    /**
     * Returns the optional toolchain name.
     */
    public function getToolchainName(): ?string
    {
        return $this->toolchainName;
    }

    /**
     * Returns the optional implementation version constraint.
     */
    public function getVersionConstraint(): ?string
    {
        return $this->versionConstraint;
    }

    /**
     * Returns the support level.
     */
    public function getSupportLevel(): FeatureSupportLevel
    {
        return $this->supportLevel;
    }

    /**
     * Returns additional provider metadata.
     *
     * @return array<string, mixed>
     */
    public function getMetadata(): array
    {
        return $this->metadata;
    }

    /**
     * Returns whether the provider is enabled.
     */
    public function isEnabled(): bool
    {
        return $this->isEnabled;
    }

    /**
     * Returns the creation timestamp.
     */
    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    /**
     * Returns the last modification timestamp.
     */
    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /**
     * Changes the provider code.
     *
     * Codes are normalized to uppercase and use underscores as separators.
     *
     * @throws InvalidArgumentException When the code is invalid.
     */
    public function changeCode(string $code): void
    {
        $code = strtoupper(trim($code));

        if (!preg_match('/^[A-Z][A-Z0-9_]{1,99}$/', $code)) {
            throw new InvalidArgumentException('Provider codes must start with a letter and contain only uppercase letters, numbers, and underscores.');
        }

        if (($this->code ?? null) === $code) {
            return;
        }

        $this->code = $code;
        $this->touch();
    }

    /**
     * Changes the provider name.
     *
     * @throws InvalidArgumentException When the name is invalid.
     */
    public function rename(string $name): void
    {
        $name = trim($name);

        if ($name === '' || mb_strlen($name) > 150) {
            throw new InvalidArgumentException('Provider names must contain between 1 and 150 characters.');
        }

        if (($this->name ?? null) === $name) {
            return;
        }

        $this->name = $name;
        $this->touch();
    }

    /**
     * Changes the target platform identifier.
     *
     * The platform must be registered and validated by PlatformCatalog
     * in the application layer before this method is called.
     *
     * @throws InvalidArgumentException When the identifier is invalid.
     */
    public function changePlatformCode(string $platformCode): void
    {
        $platformCode = strtoupper(trim($platformCode));

        if (!preg_match('/^[A-Z][A-Z0-9_]{1,99}$/', $platformCode)) {
            throw new InvalidArgumentException('Platform codes must start with a letter and contain only uppercase letters, numbers, and underscores.');
        }

        if (($this->platformCode ?? null) === $platformCode) {
            return;
        }

        $this->platformCode = $platformCode;
        $this->touch();
    }

    /**
     * Changes the optional description.
     *
     * @throws InvalidArgumentException When the description is too long.
     */
    public function changeDescription(?string $description): void
    {
        $description = $this->normalizeOptionalText($description);

        if ($description !== null && mb_strlen($description) > 5000) {
            throw new InvalidArgumentException('Provider descriptions cannot exceed 5000 characters.');
        }

        if ($this->description === $description) {
            return;
        }

        $this->description = $description;
        $this->touch();
    }

    /**
     * Changes the optional framework name.
     */
    public function changeFrameworkName(?string $frameworkName): void
    {
        $this->frameworkName = $this->validateOptionalIdentifier($frameworkName, 'Framework names');

        $this->touch();
    }

    /**
     * Changes the optional toolchain name.
     */
    public function changeToolchainName(?string $toolchainName): void
    {
        $this->toolchainName = $this->validateOptionalIdentifier($toolchainName, 'Toolchain names');

        $this->touch();
    }

    /**
     * Changes the optional version constraint.
     *
     * The value is stored as descriptive metadata. It is not interpreted
     * or executed by this entity.
     */
    public function changeVersionConstraint(?string $versionConstraint): void
    {
        $versionConstraint = $this->normalizeOptionalText($versionConstraint);

        if ($versionConstraint !== null && mb_strlen($versionConstraint) > 100) {
            throw new InvalidArgumentException('Version constraints cannot exceed 100 characters.');
        }

        if ($this->versionConstraint === $versionConstraint) {
            return;
        }

        $this->versionConstraint = $versionConstraint;
        $this->touch();
    }

    /**
     * Changes the provider support level.
     */
    public function changeSupportLevel(FeatureSupportLevel $supportLevel): void
    {
        if ($this->supportLevel === $supportLevel) {
            return;
        }

        $this->supportLevel = $supportLevel;
        $this->touch();
    }

    /**
     * Replaces the provider metadata.
     */
    public function changeMetadata(FeatureProviderMetadata $metadata): void
    {
        $values = $metadata->toArray();

        if ($this->metadata === $values) {
            return;
        }

        $this->metadata = $values;
        $this->touch();
    }

    /**
     * Enables the provider for new use.
     */
    public function enable(): void
    {
        if ($this->isEnabled) {
            return;
        }

        $this->isEnabled = true;
        $this->touch();
    }

    /**
     * Disables the provider for new use without deleting its history.
     */
    public function disable(): void
    {
        if (!$this->isEnabled) {
            return;
        }

        $this->isEnabled = false;
        $this->touch();
    }

    /**
     * Normalizes optional text by trimming whitespace.
     */
    private function normalizeOptionalText(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }

    /**
     * Validates an optional framework or toolchain identifier.
     *
     * These are descriptive names and may contain spaces, dots,
     * hyphens, underscores, and version labels.
     *
     * @throws InvalidArgumentException When the value is too long.
     */
    private function validateOptionalIdentifier(?string $value, string $label): ?string {

        $value = $this->normalizeOptionalText($value);

        if ($value !== null && mb_strlen($value) > 150) {
            throw new InvalidArgumentException(sprintf('%s cannot exceed 150 characters.', $label));
        }

        return $value;
    }

    /**
     * Updates the modification timestamp.
     */
    private function touch(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }
}
