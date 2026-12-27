<?php

declare(strict_types=1);

namespace App\Modules\FeatureCatalog\Domain\ValueObject;

use InvalidArgumentException;
use JsonException;

/**
 * Holds additional descriptive metadata for a feature provider.
 *
 * The metadata is intentionally independent of firmware generation.
 * It can describe implementation capabilities, limitations, references,
 * library information, or other catalog-level details.
 *
 * The metadata must be JSON-compatible and is stored as an associative
 * array so that the catalog has a predictable object-like structure.
 */
final readonly class FeatureProviderMetadata
{
    /**
     * Maximum serialized metadata size, in bytes.
     */
    private const MAXIMUM_SIZE_BYTES = 16384;

    /**
     * Maximum supported nested array depth.
     */
    private const MAXIMUM_DEPTH = 8;

    /**
     * @param array<string, mixed> $values
     */
    public function __construct(private array $values = []) {

        $this->assertValidMetadata($this->values, 0);

        try {
            $json = json_encode($this->values, JSON_THROW_ON_ERROR);
        }
        catch (JsonException $exception) {
            throw new InvalidArgumentException('Provider metadata must contain valid JSON-compatible values.', previous: $exception);
        }

        if (strlen($json) > self::MAXIMUM_SIZE_BYTES) {
            throw new InvalidArgumentException(sprintf('Provider metadata cannot exceed %d bytes.', self::MAXIMUM_SIZE_BYTES));
        }
    }

    /**
     * Returns the metadata as an associative array.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->values;
    }

    /**
     * Determines whether the metadata contains no entries.
     */
    public function isEmpty(): bool
    {
        return $this->values === [];
    }

    /**
     * Validates metadata recursively.
     *
     * Only null, booleans, integers, finite floats, strings, and arrays
     * containing these values are accepted.
     *
     * Objects and resources are rejected to prevent accidental persistence
     * of arbitrary PHP objects or runtime-specific values.
     *
     * @param array<mixed> $values
     *
     * @throws InvalidArgumentException When a value is unsupported.
     */
    private function assertValidMetadata(array $values, int $depth): void {

        if ($depth > self::MAXIMUM_DEPTH) {
            throw new InvalidArgumentException('Provider metadata exceeds the maximum nesting depth.');
        }

        foreach ($values as $key => $value) {
            if (!is_string($key)) {
                throw new InvalidArgumentException('Provider metadata must use string keys.');
            }

            if (trim($key) === '') {
                throw new InvalidArgumentException('Provider metadata keys cannot be empty.');
            }

            if (is_array($value)) {
                $this->assertValidMetadata($value, $depth + 1);

                continue;
            }

            if ($value === null || is_bool($value) || is_int($value) || is_string($value)) {
                continue;
            }

            if (is_float($value) && is_finite($value)) {
                continue;
            }

            throw new InvalidArgumentException(sprintf('Unsupported provider metadata value for key "%s".', $key));
        }
    }
}
