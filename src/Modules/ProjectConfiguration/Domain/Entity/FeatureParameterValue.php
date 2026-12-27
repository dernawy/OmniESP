<?php

declare(strict_types=1);

namespace App\Modules\ProjectConfiguration\Domain\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

/**
 * Stores a project-specific value for a FeatureCatalog parameter.
 *
 * The parameter definition is referenced by UUID. Its data type and
 * validation rules remain owned by FeatureCatalog.
 *
 * This entity is managed through its ProjectFeatureConfiguration
 * aggregate.
 */
#[ORM\Entity]
#[ORM\Table(name: 'feature_parameter_value')]
#[ORM\Index(name: 'idx_feature_parameter_value_parameter', columns: ['parameter_definition_id'])]
#[ORM\UniqueConstraint(name: 'uniq_feature_parameter_value_configuration_parameter', columns: ['configuration_id', 'parameter_definition_id'])]
class FeatureParameterValue
{
    /**
     * Unique parameter value identifier.
     */
    #[ORM\Id]
    #[ORM\Column(type: 'guid')]
    private string $id;

    /**
     * Owning feature configuration.
     */
    #[ORM\ManyToOne(targetEntity: ProjectFeatureConfiguration::class, inversedBy: 'parameterValues')]
    #[ORM\JoinColumn(name: 'configuration_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private ProjectFeatureConfiguration $configuration;

    /**
     * UUID of the FeatureCatalog parameter definition.
     */
    #[ORM\Column(name: 'parameter_definition_id', type: 'guid')]
    private string $parameterDefinitionId;

    /**
     * Project-specific parameter value.
     *
     * Values are stored as JSON to support scalar and structured
     * configuration data.
     */
    #[ORM\Column(type: 'json', nullable: true)]
    private mixed $value = null;

    /**
     * Creation timestamp.
     */
    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    /**
     * Last modification timestamp.
     */
    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $updatedAt;

    /**
     * Creates a parameter value.
     *
     * @param ProjectFeatureConfiguration $configuration Owning aggregate.
     * @param string $parameterDefinitionId FeatureCatalog parameter UUID.
     * @param mixed $value JSON-compatible parameter value.
     *
     * @throws \InvalidArgumentException When the parameter UUID or value
     *                                   is invalid.
     */
    public function __construct(ProjectFeatureConfiguration $configuration, string $parameterDefinitionId, mixed $value = null) {

        $this->id = Uuid::v4()->toRfc4122();
        $this->configuration = $configuration;
        $this->parameterDefinitionId = self::normalizeUuid($parameterDefinitionId);

        $this->assertJsonCompatible($value);
        $this->value = $value;

        $now = new \DateTimeImmutable();

        $this->createdAt = $now;
        $this->updatedAt = $now;
    }

    /**
     * Returns the parameter value UUID.
     */
    public function getId(): string
    {
        return $this->id;
    }

    /**
     * Returns the owning configuration.
     */
    public function getConfiguration(): ProjectFeatureConfiguration
    {
        return $this->configuration;
    }

    /**
     * Returns the FeatureCatalog parameter definition UUID.
     */
    public function getParameterDefinitionId(): string
    {
        return $this->parameterDefinitionId;
    }

    /**
     * Returns the configured value.
     */
    public function getValue(): mixed
    {
        return $this->value;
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
     * Changes the configured value.
     *
     * The aggregate must be reopened as a draft before a value can
     * be changed.
     *
     * Data-type-specific validation is performed by the application
     * service using the FeatureCatalog parameter definition.
     *
     * @throws \DomainException When the aggregate is not editable.
     * @throws \InvalidArgumentException When the value is not JSON-compatible.
     */
    public function changeValue(mixed $value): void
    {
        $this->configuration->assertEditable();
        $this->assertJsonCompatible($value);

        if ($this->value === $value) {
            return;
        }

        $this->value = $value;
        $this->touch();
        $this->configuration->recordChildChange();
    }

    /**
     * Validates that a value can safely be represented as JSON.
     *
     * Objects and resources are rejected so that persisted values
     * cannot depend on arbitrary PHP object serialization.
     *
     * @throws \InvalidArgumentException When the value is not compatible.
     */
    private function assertJsonCompatible(mixed $value): void
    {
        if (!$this->isJsonCompatible($value)) {
            throw new \InvalidArgumentException('The parameter value must contain only JSON-compatible data.');
        }

        try {
            json_encode($value, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
        }
        catch (\JsonException $exception) {
            throw new \InvalidArgumentException('The parameter value cannot be encoded as JSON.', previous: $exception);
        }
    }

    /**
     * Recursively checks supported JSON value types.
     *
     * @param mixed $value Value to inspect.
     */
    private function isJsonCompatible(mixed $value): bool
    {
        if ($value === null || is_string($value) || is_bool($value) || is_int($value)) {
            return true;
        }

        if (is_float($value)) {
            return is_finite($value);
        }

        if (!is_array($value)) {
            return false;
        }

        foreach ($value as $key => $item) {

            if (!is_int($key) && !is_string($key)) {
                return false;
            }

            if (!$this->isJsonCompatible($item)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Normalizes and validates a UUID.
     *
     * @throws \InvalidArgumentException When the UUID is invalid.
     */
    private static function normalizeUuid(string $value): string
    {
        $value = trim($value);

        if (!Uuid::isValid($value)) {
            throw new \InvalidArgumentException('The parameter definition identifier must be a valid UUID.');
        }

        return Uuid::fromString($value)->toRfc4122();
    }

    /**
     * Updates the modification timestamp.
     */
    private function touch(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }
}
