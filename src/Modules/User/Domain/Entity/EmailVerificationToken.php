<?php

declare(strict_types=1);

namespace App\Modules\User\Domain\Entity;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use InvalidArgumentException;
use Symfony\Component\Uid\Uuid;

/**
 * Represents a single email verification token issued to a user.
 *
 * This entity belongs to the User module and manages the persistence
 * lifecycle of email verification tokens.
 *
 * Security rules:
 * - Only a cryptographic hash of the original token is persisted.
 * - The original token must never be stored in this entity or database.
 * - Tokens have an explicit expiration timestamp.
 * - A token can be used only once.
 * - Previously issued tokens can be invalidated.
 *
 * Token generation, email delivery and verification orchestration
 * belong to application services, not this persistence entity.
 */
#[ORM\Entity]
#[ORM\Table(name: 'email_verification_tokens')]
#[ORM\Index(
    name: 'IDX_EMAIL_VERIFICATION_EXPIRATION',
    columns: ['expires_at']
)]
class EmailVerificationToken
{
    /**
     * Unique identifier of this verification-token record.
     *
     * UUID v4 is generated when the entity is instantiated.
     */
    #[ORM\Id]
    #[ORM\Column(type: 'guid', length: 36)]
    private string $id;

    /**
     * User account associated with this verification token.
     *
     * Multiple historical tokens may belong to the same user.
     * This allows previous tokens to remain recorded as invalidated
     * instead of being silently overwritten.
     */
    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private User $user;

    /**
     * SHA-256 hexadecimal hash of the original verification token.
     *
     * The original token is never persisted.
     * SHA-256 produces a 64-character hexadecimal representation.
     */
    #[ORM\Column(length: 64, unique: true)]
    private string $tokenHash;

    /**
     * Date and time after which the token can no longer be used.
     */
    #[ORM\Column]
    private DateTimeImmutable $expiresAt;

    /**
     * Date and time when this token record was created.
     */
    #[ORM\Column]
    private DateTimeImmutable $createdAt;

    /**
     * Date and time when the token was successfully consumed.
     *
     * Null means that the token has not been used.
     */
    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $usedAt = null;

    /**
     * Date and time when the token was invalidated.
     *
     * Null means that the token has not been explicitly invalidated.
     */
    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $invalidatedAt = null;

    /**
     * Creates a new email verification token record.
     *
     * The caller is responsible for generating a cryptographically
     * secure original token and passing only its SHA-256 hash here.
     *
     * @param User $user User account requesting email verification.
     * @param string $tokenHash SHA-256 hexadecimal hash of the token.
     * @param DateTimeImmutable $expiresAt Token expiration timestamp.
     *
     * @throws InvalidArgumentException If the supplied hash is not
     *                                  a 64-character hexadecimal SHA-256 hash.
     */
    public function __construct(User $user, string $tokenHash, DateTimeImmutable $expiresAt) {
        if (!preg_match('/^[a-f0-9]{64}$/', $tokenHash)) {
            throw new InvalidArgumentException('The verification token hash must be a 64-character lowercase SHA-256 hexadecimal string.');
        }

        if ($expiresAt <= new DateTimeImmutable()) {
            throw new InvalidArgumentException('The verification token expiration must be in the future.');
        }

        $this->id = Uuid::v4()->toRfc4122();
        $this->user = $user;
        $this->tokenHash = $tokenHash;
        $this->expiresAt = $expiresAt;
        $this->createdAt = new DateTimeImmutable();
    }

    /**
     * Returns the token record UUID.
     *
     * @return string UUID in RFC 4122 textual representation.
     */
    public function getId(): string
    {
        return $this->id;
    }

    /**
     * Returns the user associated with this verification token.
     *
     * @return User Associated user account.
     */
    public function getUser(): User
    {
        return $this->user;
    }

    /**
     * Returns the stored SHA-256 token hash.
     *
     * This value is safe to retrieve for repository and application
     * logic, but must never be included in user-facing responses,
     * application logs or verification emails.
     *
     * @return string SHA-256 hexadecimal token hash.
     */
    public function getTokenHash(): string
    {
        return $this->tokenHash;
    }

    /**
     * Returns the token expiration timestamp.
     *
     * @return DateTimeImmutable Expiration timestamp.
     */
    public function getExpiresAt(): DateTimeImmutable
    {
        return $this->expiresAt;
    }

    /**
     * Returns the token creation timestamp.
     *
     * @return DateTimeImmutable Creation timestamp.
     */
    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    /**
     * Returns the token consumption timestamp.
     *
     * @return DateTimeImmutable|null Consumption timestamp,
     *                                or null if not used.
     */
    public function getUsedAt(): ?DateTimeImmutable
    {
        return $this->usedAt;
    }

    /**
     * Returns the token invalidation timestamp.
     *
     * @return DateTimeImmutable|null Invalidation timestamp,
     *                                or null if not invalidated.
     */
    public function getInvalidatedAt(): ?DateTimeImmutable
    {
        return $this->invalidatedAt;
    }

    /**
     * Determines whether the token can currently be consumed.
     *
     * A token is usable only when:
     * - It has not already been used.
     * - It has not been invalidated.
     * - Its expiration timestamp is later than the supplied time.
     *
     * @param DateTimeImmutable|null $at Time at which usability is checked.
     *                                   The current time is used by default.
     *
     * @return bool True if the token is usable; otherwise false.
     */
    public function isUsable(?DateTimeImmutable $at = null): bool
    {
        $currentTime = $at ?? new DateTimeImmutable();

        return $this->usedAt === null
            && $this->invalidatedAt === null
            && $this->expiresAt > $currentTime;
    }

    /**
     * Marks the token as successfully consumed.
     *
     * The application service must first verify that the token is usable.
     * This method also checks usability to prevent accidental reuse.
     *
     * @param DateTimeImmutable|null $usedAt Consumption timestamp.
     *                                      The current time is used by default.
     *
     * @return self Current entity instance.
     *
     * @throws InvalidArgumentException If the token is expired,
     *                                  invalidated or already consumed.
     */
    public function markAsUsed(?DateTimeImmutable $usedAt = null): self
    {
        $timestamp = $usedAt ?? new DateTimeImmutable();

        if (!$this->isUsable($timestamp)) {
            throw new InvalidArgumentException(
                'An expired, invalidated or previously used verification token cannot be consumed.'
            );
        }

        $this->usedAt = $timestamp;

        return $this;
    }

    /**
     * Invalidates the token so it cannot be used for verification.
     *
     * This is used when issuing a replacement token or when an
     * application workflow explicitly revokes an outstanding token.
     *
     * A consumed token remains consumed; invalidation does not
     * overwrite its consumption timestamp.
     *
     * @param DateTimeImmutable|null $invalidatedAt Invalidation timestamp.
     *                                             The current time is used by default.
     *
     * @return self Current entity instance.
     */
    public function invalidate(?DateTimeImmutable $invalidatedAt = null): self {
        if ($this->usedAt === null && $this->invalidatedAt === null) {
            $this->invalidatedAt = $invalidatedAt ?? new DateTimeImmutable();
        }

        return $this;
    }
}
