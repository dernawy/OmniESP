<?php

declare(strict_types=1);

namespace App\Modules\ProjectType\Domain\ValueObject;

use InvalidArgumentException;

/**
 * Represents an optional, validated project type description.
 */
final readonly class ProjectTypeDescription
{
    private const MAX_LENGTH = 2000;

    public ?string $value;

    public function __construct(?string $value)
    {
        $value = $value !== null ? trim($value) : null;

        if ($value === '') {
            $value = null;
        }

        if ($value !== null) {
            if (preg_match_all('/./us', $value, $matches) === false) {
                throw new InvalidArgumentException(
                    'Project type description must contain valid UTF-8 text.'
                );
            }

            if (count($matches[0]) > self::MAX_LENGTH) {
                throw new InvalidArgumentException(
                    sprintf(
                        'Project type description cannot exceed %d characters.',
                        self::MAX_LENGTH
                    )
                );
            }
        }

        $this->value = $value;
    }

    public function getValue(): ?string
    {
        return $this->value;
    }

    public function isEmpty(): bool
    {
        return $this->value === null;
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }
}
