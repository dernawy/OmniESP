<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Domain\ValueObject;

use InvalidArgumentException;

/**
 * Immutable semantic version for a firmware release.
 */
final readonly class FirmwareVersion
{
    public string $value;

    /**
     * @throws InvalidArgumentException When the version is invalid.
     */
    public function __construct(string $value)
    {
        $value = trim($value);

        $pattern = '/^(0|[1-9]\d*)\.(0|[1-9]\d*)\.(0|[1-9]\d*)' . '(?:-([0-9A-Za-z-]+(?:\.[0-9A-Za-z-]+)*))?' . '(?:\+([0-9A-Za-z-]+(?:\.[0-9A-Za-z-]+)*))?$/D';

        if (preg_match($pattern, $value) !== 1) {
            throw new InvalidArgumentException('Firmware version must follow semantic versioning.');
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
