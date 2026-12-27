<?php

declare(strict_types=1);

namespace App\Modules\Library\Domain\ValueObject;

use InvalidArgumentException;

final readonly class LibraryName
{
    private const MAX_LENGTH = 120;

    private string $value;

    public function __construct(string $value)
    {
        $normalized = trim($value);

        $length = preg_match_all('/./us', $normalized);

        if ($length === false) {
            throw new InvalidArgumentException('The library name contains invalid UTF-8 characters.');
        }

        if ($length < 1 || $length > self::MAX_LENGTH) {
            throw new InvalidArgumentException(sprintf('The library name must contain between 1 and %d characters.', self::MAX_LENGTH,));
        }

        if (preg_match('/[\x00-\x1F\x7F]/u', $normalized) === 1) {
            throw new InvalidArgumentException('The library name cannot contain control characters.');
        }

        $this->value = $normalized;
    }

    public function value(): string
    {
        return $this->value;
    }

    public function equals(self $other): bool
    {
        return mb_strtolower($this->value) === mb_strtolower($other->value);
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
