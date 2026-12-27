<?php

declare(strict_types=1);

namespace App\Modules\Project\Domain\ValueObject;

use InvalidArgumentException;

/**
 * Represents the stable code identifying a project type.
 *
 * Project type definitions belong to the project-type catalog. This value
 * object only validates and normalizes the reference used by the Project
 * module.
 *
 * Examples:
 * - internet-radio
 * - mp3-player
 * - sensor-acquisition
 * - other
 */
final readonly class ProjectTypeCode
{
    private const MAX_LENGTH = 64;

    private string $value;

    /**
     * Creates a validated project type code.
     *
     * Codes are normalized to lowercase and must use lowercase letters,
     * digits, and single hyphen-separated segments.
     *
     * @param string $value The supplied project type code.
     *
     * @throws InvalidArgumentException When the code is invalid.
     */
    public function __construct(string $value)
    {
        $normalized = strtolower(trim($value));

        if ($normalized === '' || strlen($normalized) > self::MAX_LENGTH || preg_match('/^[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/D', $normalized) !== 1) {
            throw new InvalidArgumentException('The project type code must be a valid lowercase slug containing ' . 'letters, digits, and hyphen-separated segments.');
        }

        $this->value = $normalized;
    }

    /**
     * Returns the normalized project type code.
     */
    public function value(): string
    {
        return $this->value;
    }

    /**
     * Compares this code with another project type code.
     */
    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }

    /**
     * Returns the project type code as a string.
     */
    public function __toString(): string
    {
        return $this->value;
    }
}
