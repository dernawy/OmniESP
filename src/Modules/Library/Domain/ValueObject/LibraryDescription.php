<?php

declare(strict_types=1);

namespace App\Modules\Library\Domain\ValueObject;

use InvalidArgumentException;

final readonly class LibraryDescription
{
    private const MAX_LENGTH = 2000;

    private string $value;

    public function __construct(string $value)
    {
        $normalized = trim($value);

        $length = preg_match_all('/./us', $normalized);

        if ($length === false) {
            throw new InvalidArgumentException('The library description contains invalid UTF-8 characters.');
        }

        if ($length > self::MAX_LENGTH) {
            throw new InvalidArgumentException(sprintf('The library description cannot exceed %d characters.', self::MAX_LENGTH,));
        }

        if (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', $normalized) === 1) {
            throw new InvalidArgumentException('The library description contains invalid control characters.');
        }

        $this->value = $normalized;
    }

    public function value(): string
    {
        return $this->value;
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
