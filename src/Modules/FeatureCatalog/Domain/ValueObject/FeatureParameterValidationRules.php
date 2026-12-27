<?php

declare(strict_types=1);

namespace App\Modules\FeatureCatalog\Domain\ValueObject;

use App\Modules\FeatureCatalog\Domain\Enum\FeatureParameterDataType;
use InvalidArgumentException;
use JsonException;

/**
 * Represents validated constraints for a feature configuration parameter.
 *
 * The value object is immutable from the caller's perspective. It validates
 * both the structure of the constraints and parameter values against them.
 *
 * Supported constraints:
 * - minimum and maximum for numeric values;
 * - minLength and maxLength for strings and URLs;
 * - pattern for strings;
 * - minItems and maxItems for JSON arrays.
 *
 * Unknown constraints are rejected to prevent silently ignored validation
 * rules and inconsistent configuration behavior.
 */
final class FeatureParameterValidationRules
{
    /**
     * The normalized validation constraints.
     *
     * @var array<string, int|float|string>
     */
    private array $rules;

    /**
     * Creates a validated set of parameter constraints.
     *
     * @param array<string, mixed> $rules Raw validation constraints.
     * @param FeatureParameterDataType $dataType Parameter data type.
     *
     * @throws InvalidArgumentException If a constraint is unknown,
     *                                  incompatible or invalid.
     */
    public function __construct(array $rules, private readonly FeatureParameterDataType $dataType,) {
        $this->rules = self::normalizeRules($rules, $dataType);
    }

    /**
     * Creates the value object from a persisted or submitted array.
     *
     * @param array<string, mixed> $rules Validation constraints.
     */
    public static function fromArray(array $rules, FeatureParameterDataType $dataType,): self {

        return new self($rules, $dataType);
    }

    /**
     * Returns the normalized validation constraints.
     *
     * @return array<string, int|float|string>
     */
    public function toArray(): array
    {
        return $this->rules;
    }

    /**
     * Validates a non-null value against the configured constraints.
     *
     * Required-value handling is intentionally performed by the owning
     * parameter definition, because requiredness is a separate property.
     *
     * @param mixed $value Value to validate.
     *
     * @throws InvalidArgumentException If the value violates a constraint.
     */
    public function validate(mixed $value): void
    {
        if ($value === null) {
            return;
        }

        switch ($this->dataType) {
            case FeatureParameterDataType::INTEGER:
            case FeatureParameterDataType::DECIMAL:
                $this->validateNumericValue($value);
                break;

            case FeatureParameterDataType::STRING:
                $this->validateStringValue($value);
                break;

            case FeatureParameterDataType::URL:
                $this->validateUrlValue($value);
                break;

            case FeatureParameterDataType::JSON:
                $this->validateJsonValue($value);
                break;

            case FeatureParameterDataType::BOOLEAN:
            case FeatureParameterDataType::ENUM:
                // Type and enumeration membership are checked by the
                // owning FeatureParameterDefinition entity.
                break;
        }
    }

    /**
     * Normalizes and validates the rule definitions.
     *
     * @param array<string, mixed> $rules Raw constraints.
     *
     * @return array<string, int|float|string> Normalized constraints.
     */
    private static function normalizeRules(array $rules, FeatureParameterDataType $dataType,): array {

        $allowedRules = match ($dataType) {
            FeatureParameterDataType::INTEGER,
            FeatureParameterDataType::DECIMAL => ['minimum', 'maximum'],

            FeatureParameterDataType::STRING => [
                'minLength',
                'maxLength',
                'pattern',
            ],

            FeatureParameterDataType::URL => [
                'minLength',
                'maxLength',
            ],

            FeatureParameterDataType::JSON => [
                'minItems',
                'maxItems',
            ],

            FeatureParameterDataType::BOOLEAN,
            FeatureParameterDataType::ENUM => [],
        };

        foreach ($rules as $key => $value) {
            if (!is_string($key) || !in_array($key, $allowedRules, true)) {
                throw new InvalidArgumentException(sprintf('Validation constraint "%s" is not supported for parameter type "%s".', (string) $key, $dataType->value));
            }

            if (in_array($key, ['minimum', 'maximum'], true)) {
                if (!is_int($value) && !is_float($value)) {
                    throw new InvalidArgumentException(sprintf('Constraint "%s" must be numeric.', $key));
                }

                if (!is_finite((float) $value)) {
                    throw new InvalidArgumentException(sprintf('Constraint "%s" must be finite.', $key));
                }

                $rules[$key] = $value;
                continue;
            }

            if (in_array($key, ['minLength', 'maxLength', 'minItems', 'maxItems'], true)) {
                if (!is_int($value) || $value < 0) {
                    throw new InvalidArgumentException(sprintf('Constraint "%s" must be a non-negative integer.', $key));
                }

                $rules[$key] = $value;
                continue;
            }

            if ($key === 'pattern') {
                if (!is_string($value) || $value === '' || strlen($value) > 500) {
                    throw new InvalidArgumentException('The pattern constraint must be a non-empty string of at most 500 characters.');
                }

                if (@preg_match($value, '') === false) {
                    throw new InvalidArgumentException('The pattern constraint must be a valid PHP regular expression.');
                }

                $rules[$key] = $value;
            }
        }

        self::validateRange($rules, 'minimum', 'maximum');
        self::validateRange($rules, 'minLength', 'maxLength');
        self::validateRange($rules, 'minItems', 'maxItems');

        return $rules;
    }

    /**
     * Ensures that a configured minimum does not exceed its maximum.
     *
     * @param array<string, int|float|string> $rules Constraints.
     */
    private static function validateRange(array $rules, string $minimumKey, string $maximumKey,): void {

        if (isset($rules[$minimumKey], $rules[$maximumKey]) && $rules[$minimumKey] > $rules[$maximumKey]) {
            throw new InvalidArgumentException(sprintf('Constraint "%s" cannot exceed "%s".', $minimumKey, $maximumKey));
        }
    }

    /**
     * Validates an integer or decimal value.
     */
    private function validateNumericValue(mixed $value): void
    {
        if ($this->dataType === FeatureParameterDataType::INTEGER) {
            if (!is_int($value)) {
                throw new InvalidArgumentException('The parameter value must be an integer.');
            }
        }
        elseif (!is_int($value) && !is_float($value))
        {
            throw new InvalidArgumentException('The parameter value must be numeric.');
        }

        if (is_float($value) && !is_finite($value)) {
            throw new InvalidArgumentException('The parameter value must be finite.');
        }

        if (isset($this->rules['minimum']) && $value < $this->rules['minimum']) {
            throw new InvalidArgumentException('The parameter value is below its minimum.');
        }

        if (isset($this->rules['maximum']) && $value > $this->rules['maximum']) {throw new InvalidArgumentException('The parameter value exceeds its maximum.');
        }
    }

    /**
     * Validates a string value and its configured constraints.
     */
    private function validateStringValue(mixed $value): void
    {
        if (!is_string($value)) {
            throw new InvalidArgumentException('The parameter value must be a string.');
        }

        $length = mb_strlen($value);

        if (isset($this->rules['minLength']) && $length < $this->rules['minLength']) {
            throw new InvalidArgumentException('The parameter value is shorter than the minimum length.');
        }

        if (isset($this->rules['maxLength']) && $length > $this->rules['maxLength']) {throw new InvalidArgumentException('The parameter value exceeds the maximum length.');
        }

        if (isset($this->rules['pattern']) && preg_match($this->rules['pattern'], $value) !== 1) {
            throw new InvalidArgumentException('The parameter value does not match the required pattern.');
        }
    }

    /**
     * Validates an HTTP or HTTPS URL and its configured length constraints.
     */
    private function validateUrlValue(mixed $value): void
    {
        if (!is_string($value)) {
            throw new InvalidArgumentException('The parameter value must be a URL string.');
        }

        $value = trim($value);
        $parts = parse_url($value);

        if ($value === '' || filter_var($value, FILTER_VALIDATE_URL) === false || !is_array($parts) || !isset($parts['scheme'], $parts['host']) || !in_array(strtolower($parts['scheme']), ['http', 'https'], true)) {
            throw new InvalidArgumentException('The parameter value must be a valid HTTP or HTTPS URL.');
        }

        $length = mb_strlen($value);

        if (isset($this->rules['minLength']) && $length < $this->rules['minLength']) {
            throw new InvalidArgumentException('The URL is shorter than the minimum length.');
        }

        if (isset($this->rules['maxLength']) && $length > $this->rules['maxLength']) {
            throw new InvalidArgumentException('The URL exceeds the maximum length.');
        }
    }

    /**
     * Validates a JSON-compatible array and its item-count constraints.
     *
     * @throws InvalidArgumentException If the value is not an array
     *                                  or cannot be JSON-encoded.
     */
    private function validateJsonValue(mixed $value): void
    {
        if (!is_array($value)) {
            throw new InvalidArgumentException('The parameter value must be an array for JSON configuration.');
        }

        try {
            json_encode($value, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('The parameter value must contain JSON-compatible data.', previous: $exception);
        }

        $count = count($value);

        if (isset($this->rules['minItems']) && $count < $this->rules['minItems']) {
            throw new InvalidArgumentException('The JSON array contains fewer items than required.');
        }

        if (isset($this->rules['maxItems']) && $count > $this->rules['maxItems']) {
            throw new InvalidArgumentException('The JSON array contains more items than allowed.');
        }
    }
}
