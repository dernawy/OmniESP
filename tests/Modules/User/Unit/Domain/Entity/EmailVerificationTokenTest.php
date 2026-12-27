<?php

declare(strict_types=1);

namespace App\Tests\Modules\User\Unit\Domain\Entity;

use App\Modules\User\Domain\Entity\EmailVerificationToken;
use App\Modules\User\Domain\Entity\User;
use App\Modules\User\Domain\Enum\UserStatus;
use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * Tests the domain behavior and security rules of EmailVerificationToken.
 *
 * These tests verify token creation, hash validation, expiration,
 * single-use behavior, and invalidation.
 *
 * No database connection or repository is required because the tests
 * exercise the entity directly.
 */
final class EmailVerificationTokenTest extends TestCase
{
    /**
     * Creates a valid user to associate with a verification token.
     *
     * The user does not need to be persisted for these domain unit tests.
     */
    private function createUser(): User
    {
        return new User('John', 'Doe', 'john_doe', 'john@example.com', UserStatus::PENDING_VERIFICATION);
    }

    /**
     * Creates a token with a valid SHA-256 hash and future expiration.
     *
     * Individual tests can supply another expiration date when required.
     */
    private function createToken(?DateTimeImmutable $expiresAt = null): EmailVerificationToken {
        return new EmailVerificationToken($this->createUser(), hash('sha256', 'test-verification-token'), $expiresAt ?? new DateTimeImmutable('+24 hours'));
    }

    /**
     * Verifies that a new token receives a valid UUID identifier.
     */
    public function testTokenReceivesAUuidIdentifier(): void
    {
        $token = $this->createToken();

        self::assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $token->getId());
    }

    /**
     * Verifies that the token retains its associated user.
     */
    public function testTokenRetainsItsAssociatedUser(): void
    {
        $user = $this->createUser();

        $token = new EmailVerificationToken($user, hash('sha256', 'test-token'), new DateTimeImmutable('+24 hours'));

        self::assertSame($user, $token->getUser());
    }

    /**
     * Verifies that a valid lowercase SHA-256 hash is accepted.
     */
    public function testTokenAcceptsAValidSha256Hash(): void
    {
        $hash = hash('sha256', 'test-token');

        $token = new EmailVerificationToken($this->createUser(), $hash, new DateTimeImmutable('+24 hours'));

        self::assertSame($hash, $token->getTokenHash());
        self::assertSame(64, strlen($token->getTokenHash()));
    }

    /**
     * Verifies that malformed token hashes are rejected.
     */
    public function testTokenRejectsAnInvalidHash(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new EmailVerificationToken($this->createUser(), 'not-a-valid-sha256-hash', new DateTimeImmutable('+24 hours'));
    }

    /**
     * Verifies that a token cannot be created with an expiration
     * date that is already in the past.
     */
    public function testTokenRejectsAnExpirationDateInThePast(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new EmailVerificationToken($this->createUser(), hash('sha256', 'test-token'), new DateTimeImmutable('-1 hour'));
    }

    /**
     * Verifies that a newly created token is usable before expiration.
     */
    public function testNewTokenIsUsableBeforeExpiration(): void
    {
        $token = $this->createToken(new DateTimeImmutable('+24 hours'));

        self::assertTrue($token->isUsable(new DateTimeImmutable()));

        self::assertNull($token->getUsedAt());
        self::assertNull($token->getInvalidatedAt());
    }

    /**
     * Verifies that a token is unusable when the supplied time
     * is later than its expiration date.
     *
     * Supplying the comparison time explicitly makes the test deterministic
     * without modifying the entity's expiration property.
     */
    public function testTokenIsUnusableAfterExpiration(): void
    {
        $token = $this->createToken(new DateTimeImmutable('+1 hour'));

        self::assertFalse($token->isUsable(new DateTimeImmutable('+2 hours')));
    }

    /**
     * Verifies that marking a token as used records the supplied timestamp
     * and prevents subsequent use.
     */
    public function testMarkingTokenAsUsedPreventsFurtherUse(): void
    {
        $token = $this->createToken();

        $usedAt = new DateTimeImmutable();

        $token->markAsUsed($usedAt);

        self::assertSame($usedAt, $token->getUsedAt());
        self::assertFalse($token->isUsable());
    }

    /**
     * Verifies that invalidating a token records the supplied timestamp
     * and prevents subsequent use.
     */
    public function testInvalidatingTokenPreventsFurtherUse(): void
    {
        $token = $this->createToken();

        $invalidatedAt = new DateTimeImmutable();

        $token->invalidate($invalidatedAt);

        self::assertSame($invalidatedAt, $token->getInvalidatedAt());

        self::assertFalse($token->isUsable());
    }
}
