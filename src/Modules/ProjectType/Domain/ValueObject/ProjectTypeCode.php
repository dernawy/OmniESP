<?php

declare(strict_types=1);

namespace App\Modules\ProjectType\Domain\ValueObject;

use InvalidArgumentException;

/**
 * Represents a validated, immutable project type identifier.
 */
final readonly class ProjectTypeCode
{
    private const MAX_LENGTH = 64;

    public string $value;

    public function __construct(string $value)
    {
        $value = strtolower(trim($value));

        if (
            $value === ''
            || strlen($value) > self::MAX_LENGTH
            || preg_match('/^[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/', $value) !== 1
        ) {
            throw new InvalidArgumentException(
                'Project type code must be a lowercase slug containing letters, numbers and single hyphens, and must start with a letter.'
            );
        }

        $this->value = $value;
    }

    public function getValue(): string
    {
        return $this->value;
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
