<?php

declare(strict_types=1);

namespace App\Modules\Project\Domain\ValueObject;

use InvalidArgumentException;

/**
 * Represents a validated project name.
 *
 * Project names are trimmed before validation and storage.
 * The maximum length is measured in Unicode characters rather than bytes.
 */
final readonly class ProjectName
{
    private const MIN_LENGTH = 1;

    private const MAX_LENGTH = 120;

    private string $value;

    /**
     * Creates a validated project name.
     *
     * @param string $value The supplied project name.
     *
     * @throws InvalidArgumentException When the name is empty or too long.
     */
    public function __construct(string $value)
    {
        $normalized = trim($value);

        $length = preg_match_all('/./us', $normalized);

        if ($length === false) {
            throw new InvalidArgumentException('The project name contains invalid UTF-8 characters.');
        }

        if ($length < self::MIN_LENGTH || $length > self::MAX_LENGTH) {
            throw new InvalidArgumentException(sprintf('The project name must contain between %d and %d characters.', self::MIN_LENGTH, self::MAX_LENGTH));
        }

        $this->value = $normalized;
    }

    /**
     * Returns the normalized project name.
     */
    public function value(): string
    {
        return $this->value;
    }

    /**
     * Compares this name with another project name.
     */
    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }

    /**
     * Returns the project name as a string.
     */
    public function __toString(): string
    {
        return $this->value;
    }
}
