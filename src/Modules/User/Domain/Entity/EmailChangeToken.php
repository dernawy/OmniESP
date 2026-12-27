<?php

declare(strict_types=1);

namespace App\Modules\User\Domain\Entity;

use DateTimeImmutable;
use Symfony\Component\Uid\Uuid;
use Doctrine\ORM\Mapping as ORM;
use InvalidArgumentException;

/**
 * Represents a single-use token for verifying an email-address change.
 *
 * Only the SHA-256 hash of the plaintext token is stored.
 * The plaintext token is delivered to the proposed email address.
 *
 * A token becomes unusable when it expires, is used, or is invalidated.
 */
#[ORM\Entity]
#[ORM\Table(name: 'email_change_tokens')]
#[ORM\Index(name: 'IDX_EMAIL_CHANGE_USER', columns: ['user_id'])]
class EmailChangeToken
{
    /**
     * Unique identifier of the email-change token.
     */
    #[ORM\Id]
    #[ORM\Column(type: 'guid')]
    private string $id;

    /**
     * User requesting the email-address change.
     */
    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private User $user;

    /**
     * SHA-256 hash of the plaintext verification token.
     */
    #[ORM\Column(length: 64, unique: true)]
    private string $tokenHash;

    /**
     * Email address that must be verified.
     */
    #[ORM\Column(length: 180)]
    private string $pendingEmail;

    /**
     * Date and time when the token expires.
     */
    #[ORM\Column]
    private DateTimeImmutable $expiresAt;

    /**
     * Date and time when the token was created.
     */
    #[ORM\Column]
    private DateTimeImmutable $createdAt;

    /**
     * Date and time when the token was successfully used.
     */
    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $usedAt = null;

    /**
     * Date and time when the token was invalidated.
     */
    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $invalidatedAt = null;

    /**
     * Creates a new email-change verification token.
     *
     * @param User $user The account requesting the email change.
     * @param string $tokenHash The SHA-256 token hash.
     * @param string $pendingEmail The proposed email address.
     * @param DateTimeImmutable $expiresAt The expiration date.
     */
    public function __construct(User $user, string $tokenHash, string $pendingEmail, DateTimeImmutable $expiresAt) {

        if (!preg_match('/^[a-f0-9]{64}$/', $tokenHash)) {
            throw new InvalidArgumentException('The email-change token hash must be a valid SHA-256 hash.');
        }

        $normalizedEmail = mb_strtolower(trim($pendingEmail));

        if (!filter_var($normalizedEmail, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('The pending email address is invalid.');
        }

        if ($normalizedEmail === $user->getEmail()) {
            throw new InvalidArgumentException('The new email address must differ from the current email.');
        }

        if ($expiresAt <= new DateTimeImmutable()) {
            throw new InvalidArgumentException('The token expiration date must be in the future.');
        }

        $this->id = Uuid::v4()->toRfc4122();
        $this->user = $user;
        $this->tokenHash = $tokenHash;
        $this->pendingEmail = $normalizedEmail;
        $this->expiresAt = $expiresAt;
        $this->createdAt = new DateTimeImmutable();
    }

    /**
     * Checks whether the token can still be used.
     */
    public function isUsable(): bool
    {
        return $this->usedAt === null && $this->invalidatedAt === null && $this->expiresAt > new DateTimeImmutable();
    }

    /**
     * Marks the token as successfully used.
     */
    public function markAsUsed(): void
    {
        if (!$this->isUsable()) {
            throw new InvalidArgumentException('This email-change token is no longer usable.');
        }

        $this->usedAt = new DateTimeImmutable();
    }

    /**
     * Invalidates the token so it cannot be used again.
     */
    public function invalidate(): void
    {
        if ($this->usedAt === null && $this->invalidatedAt === null) {
            $this->invalidatedAt = new DateTimeImmutable();
        }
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
     * Returns the email address awaiting verification.
     */
    public function getPendingEmail(): string
    {
        return $this->pendingEmail;
    }

    /**
     * Returns the token expiration date.
     */
    public function getExpiresAt(): DateTimeImmutable
    {
        return $this->expiresAt;
    }

    /**
     * Returns the token creation date.
     */
    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    /**
     * Returns the token usage date.
     */
    public function getUsedAt(): ?DateTimeImmutable
    {
        return $this->usedAt;
    }

    /**
     * Returns the token invalidation date.
     */
    public function getInvalidatedAt(): ?DateTimeImmutable
    {
        return $this->invalidatedAt;
    }
}
