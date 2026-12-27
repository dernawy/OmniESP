<?php

declare(strict_types=1);

namespace App\Modules\Device\Domain\ValueObject;

use InvalidArgumentException;

/**
 * Represents a validated logical device name.
 */
final readonly class DeviceName
{
    public const MAX_LENGTH = 120;

    public string $value;

    /**
     * @throws InvalidArgumentException When the name is empty or too long.
     */
    public function __construct(string $value)
    {
        $value = trim($value);

        if ($value === '') {
            throw new InvalidArgumentException(
                'Device name cannot be empty.'
            );
        }

        $length = preg_match_all('/./us', $value);

        if ($length === false) {
            throw new InvalidArgumentException(
                'Device name must contain valid UTF-8 text.'
            );
        }

        if ($length > self::MAX_LENGTH) {
            throw new InvalidArgumentException(
                sprintf(
                    'Device name cannot exceed %d characters.',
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
