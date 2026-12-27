<?php

declare(strict_types=1);

namespace App\Tests\Modules\User\Unit\Application\Service;

use App\Modules\User\Application\Service\EmailVerificationService;
use App\Modules\User\Domain\Entity\EmailVerificationToken;
use App\Modules\User\Domain\Entity\User;
use App\Modules\User\Domain\Enum\UserStatus;
use App\Modules\User\Domain\Repository\EmailVerificationTokenRepositoryInterface;
use App\Modules\User\Domain\Repository\UserRepositoryInterface;
use DateTimeImmutable;
use Doctrine\DBAL\Exception;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Random\RandomException;

/**
 * Tests the application service responsible for issuing and verifying
 * email-verification tokens.
 *
 * These tests focus on application behavior and interactions with repository
 * and transaction dependencies. They do not require a real database.
 *
 * Database locking and transaction behavior will be tested separately
 * through integration tests.
 */
final class EmailVerificationServiceTest extends TestCase
{
    /**
     * Mocked Doctrine entity manager.
     *
     * Its transaction wrapper executes the supplied callback immediately,
     * allowing the service's transactional logic to be tested without
     * opening a real database transaction.
     */
    private EntityManagerInterface&MockObject $entityManager;

    /**
     * Mocked repository responsible for user persistence and lookup.
     */
    private UserRepositoryInterface&MockObject $userRepository;

    /**
     * Mocked repository responsible for verification-token persistence.
     */
    private EmailVerificationTokenRepositoryInterface&MockObject $tokenRepository;

    /**
     * Service under test.
     */
    private EmailVerificationService $service;

    /**
     * Initializes the mocked dependencies and the service before each test.
     *
     * The transaction mock invokes the callback with the mocked entity
     * manager, reproducing the callback behavior expected by the service.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->entityManager = $this->createMock(EntityManagerInterface::class);

        $entityManager = $this->entityManager;

        $this->entityManager->method('wrapInTransaction')->willReturnCallback(static function (callable $callback) use ($entityManager): mixed {return $callback($entityManager);});

        $this->userRepository = $this->createMock(UserRepositoryInterface::class);

        $this->tokenRepository = $this->createMock(EmailVerificationTokenRepositoryInterface::class);

        $this->service = new EmailVerificationService($this->entityManager, $this->userRepository, $this->tokenRepository);
    }

    /**
     * Creates a user in the pending-verification state.
     *
     * Keeping this construction in one helper ensures that individual tests
     * use consistent user data without repeating unrelated setup code.
     */
    private function createPendingUser(): User
    {
        return new User('John', 'Doe', 'john_doe', 'john@example.com', UserStatus::PENDING_VERIFICATION);
    }

    /**
     * Creates a verification token associated with a user.
     *
     * The default token is valid for 24 hours. Tests can provide a different
     * expiration date when testing expired-token behavior.
     */
    private function createToken(User $user, string $plainToken, ?DateTimeImmutable $expiresAt = null):EmailVerificationToken {
        return new EmailVerificationToken($user, hash('sha256', $plainToken), $expiresAt ?? new DateTimeImmutable('+24 hours'));
    }

    /**
     * Verifies that issuing a token returns a 64-character hexadecimal value.
     *
     * The returned value is the original token intended for delivery to
     * the account owner, not the hash stored in the database.
     */
    public function testIssueTokenReturnsA64CharacterHexadecimalToken(): void
    {
        $user = $this->createPendingUser();

        $this->userRepository
            ->expects(self::once())
            ->method('findByIdForUpdate')
            ->with($user->getId())
            ->willReturn($user);

        $this->tokenRepository
            ->expects(self::once())
            ->method('findUsableByUser')
            ->with($user)
            ->willReturn([]);

        $this->tokenRepository
            ->expects(self::once())
            ->method('save')
            ->with(self::isInstanceOf(EmailVerificationToken::class));

        try {
            $plainToken = $this->service->issueToken($user);
        } catch (Exception $e) {

        } catch (RandomException $e) {

        }

        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $plainToken);
    }

    /**
     * Verifies that only the SHA-256 hash of the issued token is persisted.
     *
     * This is an important security requirement: the original token must
     * never be stored in the database.
     */
    public function testIssueTokenPersistsOnlyTheTokenHash(): void
    {
        $user = $this->createPendingUser();

        $persistedToken = null;

        $this->userRepository
            ->method('findByIdForUpdate')
            ->willReturn($user);

        $this->tokenRepository
            ->method('findUsableByUser')
            ->with($user)
            ->willReturn([]);

        $this->tokenRepository
            ->expects(self::once())
            ->method('save')
            ->with(
                self::callback(
                    static function (EmailVerificationToken $token) use (&$persistedToken): bool {
                        $persistedToken = $token;

                        return true;
                    }
                )
            );


            $plainToken = $this->service->issueToken($user);


        self::assertInstanceOf(EmailVerificationToken::class, $persistedToken);
        self::assertSame(hash('sha256', $plainToken), $persistedToken->getTokenHash());
        self::assertNotSame($plainToken, $persistedToken->getTokenHash());
    }

    /**
     * Verifies that an issued token has the configured 24-hour lifetime.
     *
     * The comparison uses the token's creation and expiration timestamps
     * to avoid depending on the exact instant at which the test runs.
     */
    public function testIssueTokenExpiresAfter24Hours(): void
    {
        $user = $this->createPendingUser();

        $persistedToken = null;

        $this->userRepository
            ->method('findByIdForUpdate')
            ->willReturn($user);

        $this->tokenRepository
            ->method('findUsableByUser')
            ->with($user)
            ->willReturn([]);

        $this->tokenRepository
            ->expects(self::once())
            ->method('save')
            ->with(
                self::callback(
                    static function (EmailVerificationToken $token) use (&$persistedToken): bool {
                        $persistedToken = $token;

                        return true;
                    }
                )
            );

        try {
            $this->service->issueToken($user);
        } catch (Exception|RandomException $e) {

        }

        self::assertInstanceOf(EmailVerificationToken::class, $persistedToken);

        $lifetimeInSeconds = $persistedToken->getExpiresAt()->getTimestamp()
            - $persistedToken->getCreatedAt()->getTimestamp();

        self::assertSame(24 * 60 * 60, $lifetimeInSeconds);
    }

    /**
     * Verifies that issuing a replacement token invalidates previous
     * usable tokens belonging to the same user.
     */
    public function testIssueTokenInvalidatesPreviousUsableTokens(): void
    {
        $user = $this->createPendingUser();

        $previousToken = new EmailVerificationToken(
            $user,
            str_repeat('a', 64),
            new DateTimeImmutable('+48 hours')
        );

        $this->userRepository
            ->method('findByIdForUpdate')
            ->willReturn($user);

        $this->tokenRepository
            ->expects(self::once())
            ->method('findUsableByUser')
            ->with($user)
            ->willReturn([$previousToken]);

        $this->tokenRepository
            ->expects(self::once())
            ->method('save')
            ->with(self::isInstanceOf(EmailVerificationToken::class));

        try {
            $this->service->issueToken($user);
        } catch (Exception|RandomException $e) {

        }

        self::assertNotNull($previousToken->getInvalidatedAt());
    }

    /**
     * Verifies that an invalid token format is rejected immediately.
     *
     * Repository access is forbidden in this test because malformed input
     * should be rejected before any database lookup is attempted.
     */
    public function testVerifyTokenRejectsInvalidTokenFormat(): void
    {
        $this->userRepository->expects(self::never())->method('findByIdForUpdate');

        $this->tokenRepository->expects(self::never())->method('findByTokenHash');

        $this->tokenRepository->expects(self::never())->method('findByTokenHashForUpdate');

        self::assertFalse($this->service->verifyToken('invalid-token'));
    }

    /**
     * Verifies that a well-formed token not present in the repository
     * cannot verify an account.
     */
    public function testVerifyTokenReturnsFalseForUnknownToken(): void
    {
        $plainToken = str_repeat('a', 64);

        $this->tokenRepository->expects(self::once())->method('findByTokenHash')->with(hash('sha256', $plainToken))->willReturn(null);

        $this->userRepository->expects(self::never())->method('findByIdForUpdate');

        self::assertFalse($this->service->verifyToken($plainToken));
    }

    /**
     * Verifies that a valid token activates the account and records
     * the email-verification timestamp.
     *
     * The expected lookup sequence follows the locking policy:
     * identify the token, lock the user, then lock the token.
     */
    public function testVerifyTokenActivatesTheUser(): void
    {
        $user = $this->createPendingUser();

        $plainToken = str_repeat('b', 64);

        $token = $this->createToken($user, $plainToken);

        $this->tokenRepository->expects(self::once())->method('findByTokenHash')->with(hash('sha256', $plainToken))->willReturn($token);

        $this->userRepository->expects(self::once())->method('findByIdForUpdate')->with($user->getId())->willReturn($user);

        $this->tokenRepository->expects(self::once())->method('findByTokenHashForUpdate')->with(hash('sha256', $plainToken))->willReturn($token);

        $this->userRepository->expects(self::once())->method('save')->with($user, false);

        $result = $this->service->verifyToken($plainToken);

        self::assertTrue($result);
        self::assertSame(UserStatus::ACTIVE, $user->getStatus());
        self::assertNotNull($user->getEmailVerifiedAt());
        self::assertNotNull($token->getUsedAt());
    }

    /**
     * Verifies that a previously valid token cannot activate an account
     * after its expiration date has passed.
     *
     * The entity constructor correctly rejects tokens that are already
     * expired when created. To simulate a token that expired after
     * persistence, this test adjusts its expiration timestamp using
     * reflection. This is strictly a test fixture technique and does
     * not change production entity behavior.
     */
    public function testVerifyTokenRejectsExpiredToken(): void
    {
        $user = $this->createPendingUser();

        $plainToken = str_repeat('c', 64);

        /*
         * Create the token with a valid future expiration date first.
         * This respects the entity's constructor validation.
         */
        $token = $this->createToken($user, $plainToken, new DateTimeImmutable('+24 hours'));

        /*
         * Simulate the passage of time after the token was persisted.
         *
         * Reflection is used only because the expiration property is
         * intentionally immutable from the application's public API.
         */
        $expirationProperty = new \ReflectionProperty(EmailVerificationToken::class, 'expiresAt');

        $expirationProperty->setValue($token, new DateTimeImmutable('-1 hour'));

        $this->tokenRepository->method('findByTokenHash')->willReturn($token);

        $this->userRepository->method('findByIdForUpdate')->willReturn($user);

        $this->tokenRepository->method('findByTokenHashForUpdate')->willReturn($token);

        $this->userRepository->expects(self::never())->method('save');

        self::assertFalse($this->service->verifyToken($plainToken));

        self::assertSame(UserStatus::PENDING_VERIFICATION, $user->getStatus());

        self::assertNull($user->getEmailVerifiedAt());
    }

    /**
     * Verifies that a token which has already been consumed cannot be reused.
     */
    public function testVerifyTokenRejectsPreviouslyUsedToken(): void
    {
        $user = $this->createPendingUser();

        $plainToken = str_repeat('d', 64);

        $token = $this->createToken($user, $plainToken);

        $token->markAsUsed();

        $this->tokenRepository->method('findByTokenHash')->willReturn($token);

        $this->userRepository->method('findByIdForUpdate')->willReturn($user);

        $this->tokenRepository->method('findByTokenHashForUpdate')->willReturn($token);

        $this->userRepository->expects(self::never())->method('save');

        self::assertFalse($this->service->verifyToken($plainToken));

        self::assertSame(UserStatus::PENDING_VERIFICATION, $user->getStatus());
    }
}
