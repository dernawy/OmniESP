<?php

declare(strict_types=1);

namespace App\Modules\FeatureCatalog\Domain\Entity;

use App\Modules\FeatureCatalog\Domain\Enum\FeatureParameterDataType;
use App\Modules\FeatureCatalog\Domain\ValueObject\FeatureParameterValidationRules;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use InvalidArgumentException;
use JsonException;
use Symfony\Component\Uid\Uuid;

/**
 * Defines one configurable parameter belonging to a feature definition.
 *
 * This entity describes the configuration contract, not a value selected
 * for an individual project. Project-specific values belong to the
 * ProjectConfiguration module.
 *
 * Parameter definitions support:
 * - typed values;
 * - required and optional parameters;
 * - validated default values;
 * - numeric, textual and collection constraints;
 * - enumeration options;
 * - measurement units;
 * - progressive disclosure through advanced parameters.
 *
 * Security and integrity considerations:
 * - Parameter codes are unique within their feature.
 * - Values are checked against their declared data type.
 * - Enumeration values are checked using strict comparison.
 * - Validation constraints are checked before persistence.
 * - JSON values must be serializable.
 * - Parameter definitions are not coupled to project assignments.
 */
#[ORM\Entity]
#[ORM\Table(name: 'feature_parameter_definition')]
#[ORM\Index(name: 'idx_feature_parameter_feature_position', columns: ['feature_id', 'position'])]
#[ORM\Index(name: 'idx_feature_parameter_advanced', columns: ['feature_id', 'is_advanced'])]
#[ORM\UniqueConstraint(name: 'uniq_feature_parameter_code', columns: ['feature_id', 'code'])]
#[ORM\HasLifecycleCallbacks]
class FeatureParameterDefinition
{
    /**
     * Unique parameter identifier.
     */
    #[ORM\Id]
    #[ORM\Column(type: 'guid', unique: true)]
    private string $id;

    /**
     * Feature owning this parameter definition.
     */
    #[ORM\ManyToOne(targetEntity: FeatureDefinition::class)]
    #[ORM\JoinColumn(name: 'feature_id', referencedColumnName: 'id', nullable: false, onDelete: 'RESTRICT')]
    private FeatureDefinition $feature;

    /**
     * Stable parameter code within its feature.
     */
    #[ORM\Column(length: 100)]
    private string $code;

    /**
     * Human-readable parameter name.
     */
    #[ORM\Column(length: 160)]
    private string $name;

    /**
     * Optional parameter description.
     */
    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $description = null;

    /**
     * Declared parameter data type.
     */
    #[ORM\Column(name: 'data_type', type: 'string', length: 20, enumType: FeatureParameterDataType::class)]
    private FeatureParameterDataType $dataType;

    /**
     * Indicates whether a project configuration must supply a value.
     */
    #[ORM\Column(name: 'is_required', type: 'boolean')]
    private bool $isRequired;

    /**
     * Optional default value.
     *
     * @var mixed
     */
    #[ORM\Column(name: 'default_value', type: 'json', nullable: true)]
    private mixed $defaultValue = null;

    /**
     * Structured validation constraints.
     *
     * @var array<string, int|float|string>
     */
    #[ORM\Column(name: 'validation_rules', type: 'json')]
    private array $validationRules = [];

    /**
     * Permitted values for enumeration parameters.
     *
     * @var list<string|int|float|bool>|null
     */
    #[ORM\Column(name: 'allowed_values', type: 'json', nullable: true)]
    private ?array $allowedValues = null;

    /**
     * Optional measurement or display unit.
     */
    #[ORM\Column(length: 40, nullable: true)]
    private ?string $unit = null;

    /**
     * Display position within the feature configuration.
     */
    #[ORM\Column(type: 'integer')]
    private int $position;

    /**
     * Indicates whether this parameter belongs to advanced configuration.
     */
    #[ORM\Column(name: 'is_advanced', type: 'boolean')]
    private bool $isAdvanced;

    /**
     * Date and time when the parameter was created.
     */
    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private DateTimeImmutable $createdAt;

    /**
     * Date and time when the parameter was last modified.
     */
    #[ORM\Column(name: 'updated_at', type: 'datetime_immutable')]
    private DateTimeImmutable $updatedAt;

    /**
     * Creates a feature parameter definition.
     *
     * @param FeatureDefinition $feature Owning feature definition.
     * @param string $code Stable parameter code.
     * @param string $name Human-readable parameter name.
     * @param FeatureParameterDataType $dataType Declared value type.
     * @param bool $isRequired Whether a value is mandatory.
     * @param mixed $defaultValue Optional default value.
     * @param array<string, mixed> $validationRules Validation constraints.
     * @param list<string|int|float|bool>|null $allowedValues Enumeration options.
     * @param string|null $description Parameter description.
     * @param string|null $unit Measurement or display unit.
     * @param int $position Display order.
     * @param bool $isAdvanced Whether this is an advanced setting.
     *
     * @throws InvalidArgumentException If any definition or default value
     *                                  is invalid.
     */
    public function __construct(FeatureDefinition $feature, string $code, string $name, FeatureParameterDataType $dataType, bool $isRequired = false, mixed $defaultValue = null, array $validationRules = [], ?array $allowedValues = null, ?string $description = null, ?string $unit = null, int $position = 0, bool $isAdvanced = false,) {

        $this->id = Uuid::v4()->toRfc4122();

        $this->feature = $feature;
        $this->code = self::normalizeCode($code);
        $this->name = self::normalizeName($name);
        $this->description = self::normalizeDescription($description);
        $this->dataType = $dataType;
        $this->isRequired = $isRequired;
        $this->position = self::validatePosition($position);
        $this->isAdvanced = $isAdvanced;
        $this->unit = self::normalizeUnit($unit);

        $this->validationRules = FeatureParameterValidationRules::fromArray($validationRules, $dataType)->toArray();

        $this->allowedValues = self::normalizeAllowedValues($allowedValues, $dataType);

        self::assertJsonCompatible($defaultValue);

        $this->defaultValue = $defaultValue;

        if ($defaultValue !== null) {
            $this->validateValue($defaultValue);
        }

        $now = new DateTimeImmutable();

        $this->createdAt = $now;
        $this->updatedAt = $now;
    }

    /**
     * Returns the unique parameter identifier.
     */
    public function getId(): string
    {
        return $this->id;
    }

    /**
     * Returns the owning feature definition.
     */
    public function getFeature(): FeatureDefinition
    {
        return $this->feature;
    }

    /**
     * Returns the stable parameter code.
     */
    public function getCode(): string
    {
        return $this->code;
    }

    /**
     * Returns the human-readable parameter name.
     */
    public function getName(): string
    {
        return $this->name;
    }

    /**
     * Returns the parameter description.
     */
    public function getDescription(): ?string
    {
        return $this->description;
    }

    /**
     * Returns the declared data type.
     */
    public function getDataType(): FeatureParameterDataType
    {
        return $this->dataType;
    }

    /**
     * Indicates whether a project configuration must provide a value.
     */
    public function isRequired(): bool
    {
        return $this->isRequired;
    }

    /**
     * Returns the optional default value.
     */
    public function getDefaultValue(): mixed
    {
        return $this->defaultValue;
    }

    /**
     * Returns the normalized validation constraints.
     *
     * @return array<string, int|float|string>
     */
    public function getValidationRules(): array
    {
        return $this->validationRules;
    }

    /**
     * Returns the permitted enumeration values.
     *
     * @return list<string|int|float|bool>|null
     */
    public function getAllowedValues(): ?array
    {
        return $this->allowedValues;
    }

    /**
     * Returns the optional parameter unit.
     */
    public function getUnit(): ?string
    {
        return $this->unit;
    }

    /**
     * Returns the display position.
     */
    public function getPosition(): int
    {
        return $this->position;
    }

    /**
     * Indicates whether this parameter belongs to advanced configuration.
     */
    public function isAdvanced(): bool
    {
        return $this->isAdvanced;
    }

    /**
     * Returns the creation timestamp.
     */
    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    /**
     * Returns the modification timestamp.
     */
    public function getUpdatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /**
     * Validates a candidate project configuration value.
     *
     * A null value is accepted only when the parameter is optional or has
     * a default value. This method does not persist project configuration.
     *
     * @param mixed $value Candidate configuration value.
     *
     * @throws InvalidArgumentException If the value is missing or invalid.
     */
    public function validateValue(mixed $value): void
    {
        if ($value === null) {
            if ($this->isRequired && $this->defaultValue === null) {
                throw new InvalidArgumentException(sprintf('Parameter "%s" requires a value.', $this->code));
            }

            return;
        }

        switch ($this->dataType) {
            case FeatureParameterDataType::BOOLEAN:
                if (!is_bool($value)) {
                    throw new InvalidArgumentException(sprintf('Parameter "%s" must be a boolean.', $this->code));
                }
                break;

            case FeatureParameterDataType::ENUM:
                if (!in_array($value, $this->allowedValues ?? [], true)) {
                    throw new InvalidArgumentException(sprintf('Parameter "%s" contains an unsupported enumeration value.', $this->code));
                }
                break;

            case FeatureParameterDataType::INTEGER:
            case FeatureParameterDataType::DECIMAL:
            case FeatureParameterDataType::STRING:
            case FeatureParameterDataType::URL:
            case FeatureParameterDataType::JSON:
                FeatureParameterValidationRules::fromArray($this->validationRules, $this->dataType)->validate($value);
                break;
        }
    }

    /**
     * Renames the parameter.
     */
    public function rename(string $name): void
    {
        $name = self::normalizeName($name);

        if ($this->name !== $name) {
            $this->name = $name;
            $this->touch();
        }
    }

    /**
     * Updates the parameter description.
     */
    public function updateDescription(?string $description): void
    {
        $description = self::normalizeDescription($description);

        if ($this->description !== $description) {
            $this->description = $description;
            $this->touch();
        }
    }

    /**
     * Changes whether the parameter is required.
     *
     * A required parameter may have no default, in which case the
     * project configuration must explicitly supply a value.
     */
    public function changeRequiredness(bool $isRequired): void
    {
        if ($this->isRequired !== $isRequired) {
            $this->isRequired = $isRequired;
            $this->touch();
        }
    }

    /**
     * Changes the default value after validating it against this definition.
     *
     * @param mixed $defaultValue New default value, or null to remove it.
     */
    public function changeDefaultValue(mixed $defaultValue): void
    {
        self::assertJsonCompatible($defaultValue);

        if ($defaultValue !== null) {
            $this->validateValueAgainstDefinition($defaultValue);
        }

        if ($this->defaultValue !== $defaultValue) {
            $this->defaultValue = $defaultValue;
            $this->touch();
        }
    }

    /**
     * Replaces the validation constraints.
     *
     * The current default value must remain valid under the new constraints.
     *
     * @param array<string, mixed> $validationRules New constraints.
     */
    public function changeValidationRules(array $validationRules): void
    {
        $normalizedRules = FeatureParameterValidationRules::fromArray($validationRules, $this->dataType)->toArray();

        if ($this->defaultValue !== null) {
            FeatureParameterValidationRules::fromArray($normalizedRules, $this->dataType)->validate($this->defaultValue);
        }

        if ($this->validationRules !== $normalizedRules) {
            $this->validationRules = $normalizedRules;
            $this->touch();
        }
    }

    /**
     * Replaces the permitted enumeration values.
     *
     * The current default value must remain a permitted value.
     *
     * @param list<string|int|float|bool>|null $allowedValues New options.
     */
    public function changeAllowedValues(?array $allowedValues): void
    {
        $normalizedValues = self::normalizeAllowedValues($allowedValues, $this->dataType);

        if ($this->defaultValue !== null && !in_array($this->defaultValue, $normalizedValues ?? [], true)) {
            throw new InvalidArgumentException('The current default value is not included in the new allowed values.');
        }

        if ($this->allowedValues !== $normalizedValues) {
            $this->allowedValues = $normalizedValues;
            $this->touch();
        }
    }

    /**
     * Changes the parameter unit.
     */
    public function changeUnit(?string $unit): void
    {
        $unit = self::normalizeUnit($unit);

        if ($this->unit !== $unit) {
            $this->unit = $unit;
            $this->touch();
        }
    }

    /**
     * Changes the display position.
     */
    public function changePosition(int $position): void
    {
        $position = self::validatePosition($position);

        if ($this->position !== $position) {
            $this->position = $position;
            $this->touch();
        }
    }

    /**
     * Changes whether the parameter is displayed as advanced configuration.
     */
    public function changeAdvancedStatus(bool $isAdvanced): void
    {
        if ($this->isAdvanced !== $isAdvanced) {
            $this->isAdvanced = $isAdvanced;
            $this->touch();
        }
    }

    /**
     * Validates a value without applying requiredness fallback behavior.
     *
     * This is used when changing a default value, because a default must
     * itself be valid even when the parameter is optional.
     */
    private function validateValueAgainstDefinition(mixed $value): void
    {
        if ($value === null) {
            return;
        }

        switch ($this->dataType) {
            case FeatureParameterDataType::BOOLEAN:
                if (!is_bool($value)) {
                    throw new InvalidArgumentException('The default value must be a boolean.');
                }
                break;

            case FeatureParameterDataType::ENUM:
                if (!in_array($value, $this->allowedValues ?? [], true)) {
                    throw new InvalidArgumentException('The default value must be one of the permitted enumeration values.');
                }
                break;

            case FeatureParameterDataType::INTEGER:
            case FeatureParameterDataType::DECIMAL:
            case FeatureParameterDataType::STRING:
            case FeatureParameterDataType::URL:
            case FeatureParameterDataType::JSON:
                FeatureParameterValidationRules::fromArray($this->validationRules, $this->dataType)->validate($value);
                break;
        }
    }

    /**
     * Normalizes and validates a parameter code.
     */
    private static function normalizeCode(string $code): string
    {
        $code = strtoupper(trim($code));

        if ($code === '' || mb_strlen($code) > 100 || preg_match('/^[A-Z][A-Z0-9_]*$/', $code) !== 1) {
            throw new InvalidArgumentException('Parameter code must start with a letter and contain only letters, numbers and underscores, with a maximum of 100 characters.');
        }

        return $code;
    }

    /**
     * Normalizes and validates a parameter name.
     */
    private static function normalizeName(string $name): string
    {
        $name = trim($name);

        if ($name === '' || mb_strlen($name) > 160) {
            throw new InvalidArgumentException('Parameter name must contain between 1 and 160 characters.');
        }

        return $name;
    }

    /**
     * Normalizes an optional parameter description.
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
            throw new InvalidArgumentException('Parameter description cannot exceed 10000 characters.');
        }

        return $description;
    }

    /**
     * Normalizes an optional measurement or display unit.
     */
    private static function normalizeUnit(?string $unit): ?string
    {
        if ($unit === null) {
            return null;
        }

        $unit = trim($unit);

        if ($unit === '') {
            return null;
        }

        if (mb_strlen($unit) > 40) {
            throw new InvalidArgumentException('Parameter unit cannot exceed 40 characters.');
        }

        return $unit;
    }

    /**
     * Validates the enumeration options for the declared parameter type.
     *
     * Enumeration options are restricted to scalar values so they can
     * be represented consistently in forms and configuration documents.
     *
     * @param list<string|int|float|bool>|null $allowedValues Options.
     *
     * @return list<string|int|float|bool>|null Normalized options.
     */
    private static function normalizeAllowedValues(
        ?array $allowedValues,
        FeatureParameterDataType $dataType,
    ): ?array {
        if ($dataType !== FeatureParameterDataType::ENUM) {
            if ($allowedValues !== null) {
                throw new InvalidArgumentException('Allowed values can only be defined for enumeration parameters.');
            }

            return null;
        }

        if ($allowedValues == null || $allowedValues === []) {
            throw new InvalidArgumentException('Enumeration parameters must define at least one allowed value.');
        }

        $normalized = [];

        foreach ($allowedValues as $value) {
            if (!is_string($value) && !is_int($value) && !is_float($value) && !is_bool($value)) {
                throw new InvalidArgumentException('Enumeration options must be strings, integers, decimals or booleans.');
            }

            if (is_float($value) && !is_finite($value)) {
                throw new InvalidArgumentException('Enumeration decimal options must be finite.');
            }

            if (in_array($value, $normalized, true)) {
                throw new InvalidArgumentException('Enumeration options cannot contain duplicate values.');
            }

            $normalized[] = $value;
        }

        return $normalized;
    }

    /**
     * Validates that a value can be represented by Doctrine's JSON type.
     *
     * @param mixed $value Value to validate.
     */
    private static function assertJsonCompatible(mixed $value): void
    {
        if ($value === null) {
            return;
        }

        try {
            json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        catch (JsonException $exception) {
            throw new InvalidArgumentException('Parameter values must be JSON-compatible.', previous: $exception);
        }
    }

    /**
     * Validates the parameter display position.
     */
    private static function validatePosition(int $position): int
    {
        if ($position < 0) {
            throw new InvalidArgumentException('Parameter position cannot be negative.');
        }

        return $position;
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
