<?php

declare(strict_types=1);

namespace App\Modules\ProjectType\Domain\ValueObject;

use InvalidArgumentException;

/**
 * Represents a validated project type display name.
 */
final readonly class ProjectTypeName
{
    private const MAX_LENGTH = 120;

    public string $value;

    public function __construct(string $value)
    {
        $value = trim($value);

        if ($value === '') {
            throw new InvalidArgumentException(
                'Project type name cannot be empty.'
            );
        }

        if (preg_match_all('/./us', $value, $matches) === false) {
            throw new InvalidArgumentException(
                'Project type name must contain valid UTF-8 text.'
            );
        }

        if (count($matches[0]) > self::MAX_LENGTH) {
            throw new InvalidArgumentException(
                sprintf(
                    'Project type name cannot exceed %d characters.',
                    self::MAX_LENGTH
                )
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
