<?php

declare(strict_types=1);

namespace App\Modules\Project\Domain\ValueObject;

use InvalidArgumentException;
use JsonException;

/**
 * Represents immutable data describing one project revision change.
 *
 * The values are stored as JSON-compatible data so the change history
 * remains independent of Doctrine and other infrastructure services.
 */
final readonly class ProjectRevisionChangeData
{
    private const MAX_SIZE_BYTES = 65536;

    /**
     * @param array<string,mixed>|null $before Previous value.
     * @param array<string,mixed>|null $after  New value.
     */
    public function __construct(private ?array $before = null, private ?array $after = null) {

        $this->assertCompatible($this->before);
        $this->assertCompatible($this->after);

        try {
            $encoded = json_encode(['before' => $before, 'after' => $after,], JSON_THROW_ON_ERROR);
        }
        catch (JsonException $exception) {
            throw new InvalidArgumentException('Revision change data must contain JSON-compatible values.', previous: $exception);
        }

        if (strlen($encoded) > self::MAX_SIZE_BYTES) {
            throw new InvalidArgumentException('Revision change data cannot exceed 64 KB.');
        }
    }

    /**
     * Ensures that change data contains only JSON-compatible values.
     *
     * @throws InvalidArgumentException When unsupported values are encountered.
     */
    private function assertCompatible(mixed $value, int $depth = 1): void
    {
        if ($depth > 8) {
            throw new InvalidArgumentException('Revision change data cannot exceed 8 nesting levels.');
        }

        if ($value === null || is_string($value) || is_int($value) || is_bool($value)) {
            return;
        }

        if (is_float($value)) {
            if (!is_finite($value)) {
                throw new InvalidArgumentException('Revision change data cannot contain infinite or NaN numbers.');
            }

            return;
        }

        if (!is_array($value)) {
            throw new InvalidArgumentException('Revision change data must contain JSON-compatible values only.');
        }

        foreach ($value as $nestedValue) {
            $this->assertCompatible($nestedValue, $depth + 1);
        }
    }

    /**
     * Returns the value before the change.
     *
     * @return array<string,mixed>|null
     */
    public function getBefore(): ?array
    {
        return $this->before;
    }

    /**
     * Returns the value after the change.
     *
     * @return array<string,mixed>|null
     */
    public function getAfter(): ?array
    {
        return $this->after;
    }

    /**
     * Returns the complete change data as an array.
     *
     * @return array{before: array<string,mixed>|null, after: array<string,mixed>|null}
     */
    public function toArray(): array
    {
        return [
            'before' => $this->before,
            'after' => $this->after,
        ];
    }
}
