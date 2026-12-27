<?php

declare(strict_types=1);

namespace App\Modules\Project\Domain\ValueObject;

use InvalidArgumentException;

/**
 * Represents an optional, validated project description.
 *
 * An empty or whitespace-only description is normalized to null.
 * Descriptions are limited to 2,000 Unicode characters.
 */
final readonly class ProjectDescription
{
    private const MAX_LENGTH = 2000;

    private ?string $value;

    /**
     * Creates a validated project description.
     *
     * @param string|null $value The supplied description.
     *
     * @throws InvalidArgumentException When the description contains
     *                                  invalid UTF-8 or exceeds the limit.
     */
    public function __construct(?string $value)
    {
        $normalized = $value !== null ? trim($value) : null;

        if ($normalized === '') {
            $normalized = null;
        }

        if ($normalized !== null) {
            $length = preg_match_all('/./us', $normalized);

            if ($length === false) {
                throw new InvalidArgumentException('The project description contains invalid UTF-8 characters.');
            }

            if ($length > self::MAX_LENGTH) {
                throw new InvalidArgumentException(sprintf('The project description cannot exceed %d characters.', self::MAX_LENGTH));
            }
        }

        $this->value = $normalized;
    }

    /**
     * Returns the normalized description, or null when it is empty.
     */
    public function value(): ?string
    {
        return $this->value;
    }

    /**
     * Determines whether the description is empty.
     */
    public function isEmpty(): bool
    {
        return $this->value === null;
    }

    /**
     * Returns the description as a string.
     */
    public function __toString(): string
    {
        return $this->value ?? '';
    }
}
