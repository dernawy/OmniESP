<?php

declare(strict_types=1);

namespace App\Modules\FeatureCatalog\Domain\Entity;

use App\Modules\FeatureCatalog\Domain\Enum\FeatureParameterDataType;
use InvalidArgumentException;

/**
 * Defines and applies validation constraints for feature parameter values.
 *
 * This value object centralizes the validation rules associated with a
 * FeatureParameterDefinition. It supports type-specific constraints while
 * keeping parameter validation independent from the presentation layer.
 *
 * Supported constraints:
 * - Numeric minimum and maximum values.
 * - String minimum and maximum lengths.
 * - Regular expression patterns.
 * - URL maximum length and HTTP/HTTPS protocol restrictions.
 * - JSON array minimum and maximum item counts.
 *
 * Rules are stored as a JSON-compatible associative array so they can be
 * persisted through Doctrine's JSON mapping.
 */
final readonly class FeatureParameterValidationRules
{
    /**
     * Maximum accepted length for a regular expression.
     */
    private const MAX_PATTERN_LENGTH = 512;

    /**
     * Maximum accepted string or URL length when no smaller limit is defined.
     */
    private const MAX_STRING_LENGTH = 65535;

    /**
     * Maximum accepted JSON array item count.
     */
    private const MAX_ARRAY_ITEMS = 10000;

    /**
     * Creates the validation rules value object.
     *
     * @param array<string, mixed> $rules
     *
     * @throws InvalidArgumentException If the supplied rules are invalid.
     */
    public function __construct(private array $rules, private FeatureParameterDataType $dataType,) {
        $this->validateRulesStructure();
    }

    /**
     * Creates validation rules from a persisted associative array.
     *
     * @param array<string, mixed> $rules
     */
    public static function fromArray(array $rules, FeatureParameterDataType $dataType,): self {
        return new self($rules, $dataType);
    }

    /**
     * Returns the rules as a JSON-compatible associative array.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->rules;
    }

    /**
     * Validates a parameter value against the configured rules.
     *
     * The parameter data type determines which constraints are applicable.
     * Type validation itself is performed by FeatureParameterDefinition;
     * this method validates the additional constraints associated with it.
     *
     * @param mixed $value Value to validate.
     */
    public function validate(mixed $value): void
    {
        if ($value === null) {
            return;
        }

        match ($this->dataType) {
            FeatureParameterDataType::INTEGER,
            FeatureParameterDataType::DECIMAL => $this->validateNumericValue($value),

            FeatureParameterDataType::STRING => $this->validateStringValue($value),

            FeatureParameterDataType::URL => $this->validateUrlValue($value),

            FeatureParameterDataType::JSON => $this->validateJsonValue($value),

            FeatureParameterDataType::BOOLEAN,
            FeatureParameterDataType::ENUM => null,
        };
    }

    /**
     * Validates numeric minimum and maximum constraints.
     *
     * @param mixed $value
     *
     * @throws InvalidArgumentException If the numeric value is invalid.
     */
    private function validateNumericValue(mixed $value): void
    {
        if (!is_int($value) && !is_float($value)) {
            throw new InvalidArgumentException('The parameter value must be numeric.');
        }

        if (is_float($value) && !is_finite($value)) {
            throw new InvalidArgumentException('The parameter value must be a finite number.');
        }

        if (isset($this->rules['min']) && $value < $this->rules['min']) {
            throw new InvalidArgumentException(sprintf('The parameter value must be greater than or equal to %s.', (string) $this->rules['min'],));
        }

        if (isset($this->rules['max']) && $value > $this->rules['max']) {
            throw new InvalidArgumentException(
                sprintf('The parameter value must be less than or equal to %s.', (string) $this->rules['max'],)
            );
        }
    }

    /**
     * Validates string length and regular expression constraints.
     *
     * @param mixed $value
     *
     * @throws InvalidArgumentException If the string violates a rule.
     */
    private function validateStringValue(mixed $value): void
    {
        if (!is_string($value)) {
            throw new InvalidArgumentException('The parameter value must be a string.');
        }

        $this->validateStringLength($value);

        $this->validatePattern($value);
    }

    /**
     * Validates URL syntax, protocol and configured length.
     *
     * Only HTTP and HTTPS URLs are accepted. This is a format-level check,
     * not protection against server-side request forgery (SSRF). Any code
     * that fetches a configured URL must independently validate DNS
     * resolution, destination IP addresses, redirects and network access.
     *
     * @param mixed $value
     *
     * @throws InvalidArgumentException If the URL is invalid.
     */
    private function validateUrlValue(mixed $value): void
    {
        if (!is_string($value) || $value === '') {
            throw new InvalidArgumentException('The parameter value must be a non-empty URL string.');
        }

        $this->validateStringLength($value);

        if (filter_var($value, FILTER_VALIDATE_URL) === false) {
            throw new InvalidArgumentException('The parameter value must be a valid URL.');
        }

        $scheme = strtolower((string) parse_url($value, PHP_URL_SCHEME));

        if (!in_array($scheme, ['http', 'https'], true)) {
            throw new InvalidArgumentException('Only HTTP and HTTPS URLs are allowed.');
        }

        if (parse_url($value, PHP_URL_HOST) === null) {
            throw new InvalidArgumentException('The URL must contain a host.');
        }
    }

    /**
     * Validates JSON-compatible values and optional array item constraints.
     *
     * @param mixed $value
     *
     * @throws InvalidArgumentException If the JSON value is invalid.
     */
    private function validateJsonValue(mixed $value): void
    {
        $this->assertJsonCompatible($value);

        if (!is_array($value)) {
            return;
        }

        $itemCount = count($value);

        if (isset($this->rules['minItems']) && $itemCount < $this->rules['minItems']) {
            throw new InvalidArgumentException(
                sprintf('The JSON array must contain at least %d items.', $this->rules['minItems'],)
            );
        }

        if (isset($this->rules['maxItems']) && $itemCount > $this->rules['maxItems']) {
            throw new InvalidArgumentException(
                sprintf('The JSON array must contain no more than %d items.', $this->rules['maxItems'],)
            );
        }
    }

    /**
     * Validates a string against configured length constraints.
     *
     * @throws InvalidArgumentException If the string length is invalid.
     */
    private function validateStringLength(string $value): void
    {
        $length = mb_strlen($value);

        $minimum = $this->rules['minLength'] ?? null;
        $maximum = $this->rules['maxLength'] ?? self::MAX_STRING_LENGTH;

        if ($minimum !== null && $length < $minimum) {
            throw new InvalidArgumentException(sprintf('The parameter value must contain at least %d characters.', $minimum,));
        }

        if ($length > $maximum) {
            throw new InvalidArgumentException(sprintf('The parameter value must contain no more than %d characters.', $maximum,));
        }
    }

    /**
     * Applies the optional regular expression constraint.
     *
     * @throws InvalidArgumentException If the pattern does not match.
     */
    private function validatePattern(string $value): void
    {
        $pattern = $this->rules['pattern'] ?? null;

        if ($pattern === null) {
            return;
        }

        $result = preg_match($pattern, $value);

        if ($result === false) {
            throw new InvalidArgumentException('The configured validation pattern could not be evaluated.');
        }

        if ($result !== 1) {
            throw new InvalidArgumentException('The parameter value does not match the required format.');
        }
    }

    /**
     * Recursively verifies that a value can be safely represented as JSON.
     *
     * @param mixed $value
     *
     * @throws InvalidArgumentException If an unsupported value is encountered.
     */
    private function assertJsonCompatible(mixed $value): void
    {
        if ($value === null || is_string($value) || is_bool($value) || is_int($value)) {
            return;
        }

        if (is_float($value)) {

            if (!is_finite($value)) {

                throw new InvalidArgumentException('JSON numeric values must be finite.');
            }

            return;
        }

        if (!is_array($value)) {
            throw new InvalidArgumentException('The parameter value contains an unsupported JSON value.');
        }

        foreach ($value as $item) {
            $this->assertJsonCompatible($item);
        }
    }

    /**
     * Validates the structure and supported keys of the rules array.
     *
     * @throws InvalidArgumentException If a rule is unknown or malformed.
     */
    private function validateRulesStructure(): void
    {
        $allowedKeys = ['min', 'max', 'minLength', 'maxLength', 'pattern', 'minItems', 'maxItems',];

        foreach ($this->rules as $key => $value) {

            if (!in_array($key, $allowedKeys, true)) {
                throw new InvalidArgumentException(sprintf('Unsupported validation rule "%s".', $key));
            }

            if (in_array($key, ['min', 'max'], true)) {

                if ((!is_int($value) && !is_float($value)) || (is_float($value) && !is_finite($value))) {
                    throw new InvalidArgumentException(sprintf('Validation rule "%s" must be a finite number.', $key));
                }

                continue;
            }

            if (in_array($key, ['minLength', 'maxLength', 'minItems', 'maxItems'], true,)) {

                $maximum = in_array($key, ['minItems', 'maxItems'], true) ? self::MAX_ARRAY_ITEMS : self::MAX_STRING_LENGTH;

                if (!is_int($value) || $value < 0 || $value > $maximum) {
                    throw new InvalidArgumentException(sprintf('Validation rule "%s" must be an integer between 0 and %d.', $key, $maximum));
                }

                continue;
            }

            if ($key === 'pattern') {
                if (!is_string($value) || $value === '' || mb_strlen($value) > self::MAX_PATTERN_LENGTH || @preg_match($value, '') === false) {
                    throw new InvalidArgumentException('The validation pattern must be a valid regular expression of acceptable length.');
                }
            }
        }

        if (isset($this->rules['min'], $this->rules['max']) && $this->rules['min'] > $this->rules['max']) {
            throw new InvalidArgumentException('The numeric minimum cannot exceed the numeric maximum.');
        }

        if (isset($this->rules['minLength'], $this->rules['maxLength']) && $this->rules['minLength'] > $this->rules['maxLength']) {
            throw new InvalidArgumentException('The minimum string length cannot exceed the maximum string length.');
        }

        if (isset($this->rules['minItems'], $this->rules['maxItems']) && $this->rules['minItems'] > $this->rules['maxItems']) {
            throw new InvalidArgumentException('The minimum item count cannot exceed the maximum item count.');
        }
    }
}
