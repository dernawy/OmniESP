<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Domain\ValueObject;

use Symfony\Component\Uid\Uuid;

/**
 * Uniquely identifies one firmware generation attempt.
 *
 * Each retry receives a new identifier so its artifacts cannot be confused
 * with files produced by an earlier attempt.
 */
final readonly class FirmwareGenerationAttemptId
{
    public string $value;

    public function __construct(string $value)
    {
        $value = strtolower(trim($value));

        if (!Uuid::isValid($value)) {
            throw new \InvalidArgumentException('The firmware generation attempt identifier must be a valid UUID.');
        }

        $this->value = $value;
    }

    /**
     * Creates a new generation-attempt identifier.
     */
    public static function generate(): self
    {
        return new self(Uuid::v7()->toRfc4122());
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
