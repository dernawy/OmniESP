<?php

declare(strict_types=1);

namespace App\Modules\User\Domain\Entity;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use InvalidArgumentException;
use Symfony\Component\Uid\Uuid;

/**
 * Represents a password-reset token issued to a user.
 *
 * Only the SHA-256 hash of the plaintext token is stored.
 * The plaintext token is sent to the user by email and must never
 * be persisted in the database.
 */
#[ORM\Entity]
#[ORM\Table(name: 'password_reset_tokens')]
#[ORM\Index(name: 'idx_password_reset_user', columns: ['user_id'])]
#[ORM\HasLifecycleCallbacks]
class PasswordResetToken
{
    /**
     * Unique identifier of the password-reset token.
     */
    #[ORM\Id]
    #[ORM\Column(type: 'guid', unique: true)]
    private string $id;

    /**
     * User associated with this reset token.
     */
    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private User $user;

    /**
     * SHA-256 hash of the plaintext reset token.
     */
    #[ORM\Column(name: 'token_hash', length: 64, unique: true)]
    private string $tokenHash;

    /**
     * Date and time after which the token cannot be used.
     */
    #[ORM\Column(name: 'expires_at', type: 'datetime_immutable')]
    private DateTimeImmutable $expiresAt;

    /**
     * Date and time when the token was created.
     */
    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private DateTimeImmutable $createdAt;

    /**
     * Date and time when the token was successfully used.
     */
    #[ORM\Column(name: 'used_at', type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $usedAt = null;

    /**
     * Date and time when the token was invalidated.
     */
    #[ORM\Column(name: 'invalidated_at', type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $invalidatedAt = null;

    /**
     * Creates a new password-reset token.
     *
     * @param User $user Account requesting password recovery.
     * @param string $tokenHash SHA-256 hash of the plaintext token.
     * @param DateTimeImmutable $expiresAt Token expiration date.
     */
    public function __construct(User $user, string $tokenHash, DateTimeImmutable $expiresAt) {
        if (!preg_match('/^[a-f0-9]{64}$/', $tokenHash)) {
            throw new InvalidArgumentException('The password-reset token hash must be a valid SHA-256 hexadecimal hash.');
        }

        if ($expiresAt <= new DateTimeImmutable()) {
            throw new InvalidArgumentException('The password-reset token expiration must be in the future.');
        }

        $this->id = Uuid::v4()->toRfc4122();
        $this->user = $user;
        $this->tokenHash = $tokenHash;
        $this->expiresAt = $expiresAt;
        $this->createdAt = new DateTimeImmutable();
    }

    /**
     * Returns the token identifier.
     */
    public function getId(): string
    {
        return $this->id;
    }

    /**
     * Returns the associated user.
     */
    public function getUser(): User
    {
        return $this->user;
    }

    /**
     * Returns the stored token hash.
     */
    public function getTokenHash(): string
    {
        return $this->tokenHash;
    }

    /**
     * Returns the expiration date.
     */
    public function getExpiresAt(): DateTimeImmutable
    {
        return $this->expiresAt;
    }

    /**
     * Returns the creation date.
     */
    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    /**
     * Returns the date when the token was used.
     */
    public function getUsedAt(): ?DateTimeImmutable
    {
        return $this->usedAt;
    }

    /**
     * Returns the date when the token was invalidated.
     */
    public function getInvalidatedAt(): ?DateTimeImmutable
    {
        return $this->invalidatedAt;
    }

    /**
     * Determines whether the token can still be used.
     */
    public function isUsable(): bool
    {
        $now = new DateTimeImmutable();

        return $this->usedAt === null && $this->invalidatedAt === null && $this->expiresAt > $now;
    }

    /**
     * Marks the token as successfully used.
     */
    public function markAsUsed(): void
    {
        if (!$this->isUsable()) {
            throw new InvalidArgumentException('This password-reset token cannot be used.');
        }

        $this->usedAt = new DateTimeImmutable();
    }

    /**
     * Invalidates the token so it can no longer be used.
     */
    public function invalidate(): void
    {
        if ($this->invalidatedAt === null && $this->usedAt === null) {
            $this->invalidatedAt = new DateTimeImmutable();
        }
    }
}
