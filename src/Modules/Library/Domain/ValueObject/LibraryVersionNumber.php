<?php

declare(strict_types=1);

namespace App\Modules\Library\Domain\ValueObject;

use InvalidArgumentException;

final readonly class LibraryVersionNumber
{
    private const MAX_LENGTH = 64;

    private string $value;

    public function __construct(string $value)
    {
        $normalized = trim($value);

        if ($normalized === '' || strlen($normalized) > self::MAX_LENGTH || preg_match('/^[A-Za-z0-9][A-Za-z0-9._+-]*$/D', $normalized) !== 1 || $normalized === '.' || $normalized === '..') {
            throw new InvalidArgumentException('The library version must be 1–64 characters and contain only letters, numbers, dots, underscores, plus signs or hyphens.',);
        }

        $this->value = $normalized;
    }

    public function value(): string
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
