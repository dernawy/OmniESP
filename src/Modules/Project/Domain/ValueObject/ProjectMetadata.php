<?php

declare(strict_types=1);

namespace App\Modules\Project\Domain\ValueObject;

use InvalidArgumentException;
use JsonException;

/**
 * Represents validated, JSON-compatible project metadata.
 *
 * Metadata is intended for supplementary project information. Core project
 * properties, lifecycle state, device relationships, and feature
 * configurations must not be stored here.
 *
 * Constraints:
 * - The root value must be an associative array.
 * - Values must be JSON-compatible scalar values, null, or nested arrays.
 * - Maximum nesting depth: 8 levels.
 * - Maximum encoded JSON size: 16 KB.
 * - Objects, resources, and unsupported PHP values are rejected.
 */
final readonly class ProjectMetadata
{
    private const MAX_DEPTH = 8;

    private const MAX_SIZE_BYTES = 16384;

    /**
     * @var array<string, mixed>
     */
    private array $data;

    /**
     * Creates validated project metadata.
     *
     * @param array<string, mixed> $data Metadata entries.
     *
     * @throws InvalidArgumentException When metadata is invalid or exceeds
     *                                  the configured limits.
     */
    public function __construct(array $data = [])
    {
        foreach ($data as $key => $value) {
            if (!is_string($key) || trim($key) === '') {
                throw new InvalidArgumentException('Project metadata keys must be non-empty strings.');
            }

            if (strlen($key) > 100) {
                throw new InvalidArgumentException('Project metadata keys cannot exceed 100 bytes.');
            }

            $this->assertJsonCompatible($value, 1);
        }

        try {
            $encoded = json_encode($data, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Project metadata cannot be encoded as valid JSON.', previous: $exception);
        }

        if (strlen($encoded) > self::MAX_SIZE_BYTES) {
            throw new InvalidArgumentException(sprintf('Project metadata cannot exceed %d bytes when encoded as JSON.', self::MAX_SIZE_BYTES));
        }

        $this->data = $data;
    }

    /**
     * Returns all metadata entries.
     *
     * The returned array is a value copy; modifying it does not mutate
     * this value object.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->data;
    }

    /**
     * Returns a metadata value when the key exists.
     *
     * @param string $key The metadata key.
     *
     * @return mixed The stored value, or null when the key does not exist.
     */
    public function get(string $key): mixed
    {
        return $this->data[$key] ?? null;
    }

    /**
     * Determines whether a metadata key exists.
     *
     * This distinguishes an absent key from a key explicitly containing null.
     *
     * @param string $key The metadata key.
     */
    public function has(string $key): bool
    {
        return array_key_exists($key, $this->data);
    }

    /**
     * Creates a new metadata value object with one entry added or replaced.
     *
     * The original instance remains unchanged.
     *
     * @param string $key   The metadata key.
     * @param mixed  $value The JSON-compatible value.
     */
    public function with(string $key, mixed $value): self
    {
        $updated = $this->data;
        $updated[$key] = $value;

        return new self($updated);
    }

    /**
     * Creates a new metadata value object without the specified entry.
     *
     * The original instance remains unchanged.
     *
     * @param string $key The metadata key to remove.
     */
    public function without(string $key): self
    {
        $updated = $this->data;
        unset($updated[$key]);

        return new self($updated);
    }

    /**
     * Recursively verifies that a value can safely be represented as JSON.
     *
     * @param mixed $value The value being inspected.
     * @param int   $depth Current nesting depth.
     *
     * @throws InvalidArgumentException When an unsupported value or excessive
     *                                  nesting depth is encountered.
     */
    private function assertJsonCompatible(mixed $value, int $depth): void
    {
        if ($depth > self::MAX_DEPTH) {
            throw new InvalidArgumentException(sprintf('Project metadata cannot exceed %d nesting levels.', self::MAX_DEPTH));
        }

        if ($value === null || is_string($value) || is_int($value) || is_float($value) || is_bool($value)) {
            if (is_float($value) && !is_finite($value)) {
                throw new InvalidArgumentException('Project metadata cannot contain infinite or NaN numbers.');
            }

            return;
        }

        if (!is_array($value)) {
            throw new InvalidArgumentException('Project metadata values must contain only JSON-compatible data.');
        }

        foreach ($value as $nestedValue) {
            $this->assertJsonCompatible($nestedValue, $depth + 1);
        }
    }
}
