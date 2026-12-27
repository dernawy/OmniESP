<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Domain\ValueObject;

/**
 * Represents the time-limited ownership of a generation attempt.
 *
 * A worker must renew its lease while it is generating source files.
 */
final readonly class FirmwareGenerationLease
{
    public function __construct(public FirmwareGenerationAttemptId $attemptId, public \DateTimeImmutable $expiresAt,) {
    }

    /**
     * Determines whether the lease has expired.
     */
    public function isExpired(?\DateTimeImmutable $now = null): bool {

        $now ??= new \DateTimeImmutable();

        return $this->expiresAt <= $now;
    }

    /**
     * Returns a new lease expiration time.
     *
     * @throws \InvalidArgumentException When the duration is invalid.
     * @throws \DateMalformedStringException
     */
    public function renew(int $durationSeconds, ?\DateTimeImmutable $now = null): self {

        if ($durationSeconds < 30 || $durationSeconds > 3600) {
            throw new \InvalidArgumentException('A generation lease must last between 30 and 3600 seconds.');
        }

        $now ??= new \DateTimeImmutable();

        return new self($this->attemptId, $now->modify(sprintf('+%d seconds', $durationSeconds)));
    }
}
