<?php

declare(strict_types=1);

namespace App\Tests\Modules\User\Integration\Application\Service;

use App\Modules\User\Application\Service\EmailVerificationService;
use App\Modules\User\Domain\Entity\EmailVerificationToken;
use App\Modules\User\Domain\Entity\User;
use App\Modules\User\Domain\Enum\UserStatus;
use App\Modules\User\Domain\Repository\EmailVerificationTokenRepositoryInterface;
use App\Modules\User\Domain\Repository\UserRepositoryInterface;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use ReflectionProperty;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Integration tests for the complete email verification workflow.
 *
 * Unlike the service unit tests, these tests use:
 * - The real Symfony dependency injection container.
 * - The real EmailVerificationService.
 * - The real Doctrine repositories.
 * - The actual MariaDB test database.
 *
 * Every test is executed inside an outer database transaction.
 * The transaction is rolled back after the test to prevent test
 * records from accumulating.
 *
 * The service itself also manages its own transactions. The database
 * connection is configured with savepoint support so that the service's
 * transactions can safely run inside the test transaction.
 */
final class EmailVerificationServiceIntegrationTest extends KernelTestCase
{
    /**
     * Doctrine entity manager connected to the test database.
     */
    private EntityManagerInterface $entityManager;

    /**
     * Database connection used to isolate each test.
     */
    private Connection $connection;

    /**
     * Real email verification application service.
     */
    private EmailVerificationService $emailVerificationService;

    /**
     * Real user repository.
     */
    private UserRepositoryInterface $userRepository;

    /**
     * Real email verification token repository.
     */
    private EmailVerificationTokenRepositoryInterface $tokenRepository;

    /**
     * Boots Symfony, retrieves the real services, and starts a transaction.
     */
    protected function setUp(): void
    {
        parent::setUp();

        self::bootKernel();

        $container = static::getContainer();

        $this->entityManager = $container->get(
            EntityManagerInterface::class
        );

        $this->connection = $this->entityManager->getConnection();

        $this->emailVerificationService = $container->get(
            EmailVerificationService::class
        );

        $this->userRepository = $container->get(
            UserRepositoryInterface::class
        );

        $this->tokenRepository = $container->get(
            EmailVerificationTokenRepositoryInterface::class
        );

        // The outer transaction isolates this test from other tests.
        $this->connection->beginTransaction();
    }

    /**
     * Rolls back all test database changes and clears Doctrine's identity map.
     */
    protected function tearDown(): void
    {
        if (
            isset($this->connection)
            && $this->connection->isTransactionActive()
        ) {
            $this->connection->rollBack();
        }

        if (
            isset($this->entityManager)
            && $this->entityManager->isOpen()
        ) {
            $this->entityManager->clear();
        }

        parent::tearDown();
    }

    /**
     * Creates and persists a unique user awaiting email verification.
     *
     * The unique suffix prevents username and email collisions between
     * tests and repeated PHPUnit executions.
     *
     * @return User The persisted user.
     */
    private function createPendingUser(): User
    {
        $uniqueSuffix = bin2hex(random_bytes(6));

        $user = new User(
            'Verification',
            'Integration Tester',
            'verify_' . $uniqueSuffix,
            'verify_' . $uniqueSuffix . '@example.com',
            UserStatus::PENDING_VERIFICATION
        );

        $this->userRepository->save($user);

        return $user;
    }

    /**
     * Verifies that issuing a token stores its hash rather than its
     * original plain-text value.
     *
     * The plain token is returned to the caller for delivery to the user.
     * Only its SHA-256 hash must be persisted in the database.
     */
    public function testIssueTokenPersistsOnlyTheTokenHash(): void
    {
        $user = $this->createPendingUser();

        $plainToken = $this->emailVerificationService->issueToken($user);

        self::assertMatchesRegularExpression(
            '/^[a-f0-9]{64}$/D',
            $plainToken
        );

        $expectedHash = hash('sha256', $plainToken);

        $this->entityManager->clear();

        $persistedToken = $this->tokenRepository->findByTokenHash(
            $expectedHash
        );

        self::assertInstanceOf(
            EmailVerificationToken::class,
            $persistedToken
        );

        self::assertSame(
            $expectedHash,
            $persistedToken->getTokenHash()
        );

        // The original plain token must not be stored as the token hash.
        self::assertNotSame(
            $plainToken,
            $persistedToken->getTokenHash()
        );
    }

    /**
     * Verifies that issuing a replacement token invalidates the previous
     * usable token for the same user.
     *
     * This protects the account from having several simultaneously
     * usable verification links.
     */
    public function testIssuingNewTokenInvalidatesPreviousToken(): void
    {
        $user = $this->createPendingUser();

        $firstPlainToken = $this->emailVerificationService->issueToken($user);

        $firstHash = hash('sha256', $firstPlainToken);

        // Reload the user to ensure the next operation uses persisted data.
        $this->entityManager->clear();

        $reloadedUser = $this->userRepository->findById($user->getId());

        self::assertNotNull($reloadedUser);

        $secondPlainToken = $this->emailVerificationService->issueToken(
            $reloadedUser
        );

        $secondHash = hash('sha256', $secondPlainToken);

        $this->entityManager->clear();

        $firstToken = $this->tokenRepository->findByTokenHash($firstHash);
        $secondToken = $this->tokenRepository->findByTokenHash($secondHash);

        self::assertNotNull($firstToken);
        self::assertNotNull($secondToken);

        self::assertNotNull(
            $firstToken->getInvalidatedAt(),
            'The previous token should have been invalidated.'
        );

        self::assertNull(
            $secondToken->getInvalidatedAt(),
            'The replacement token should remain valid.'
        );

        self::assertNull($secondToken->getUsedAt());
    }

    /**
     * Verifies that a valid token activates its associated user.
     *
     * A successful verification must:
     * - Mark the token as used.
     * - Record the user's email verification timestamp.
     * - Change the account status to ACTIVE.
     */
    public function testValidTokenActivatesUserAndMarksTokenAsUsed(): void
    {
        $user = $this->createPendingUser();

        $plainToken = $this->emailVerificationService->issueToken($user);

        $tokenHash = hash('sha256', $plainToken);

        $result = $this->emailVerificationService->verifyToken($plainToken);

        self::assertTrue($result);

        $this->entityManager->clear();

        $verifiedUser = $this->userRepository->findById($user->getId());

        $verifiedToken = $this->tokenRepository->findByTokenHash($tokenHash);

        self::assertNotNull($verifiedUser);
        self::assertNotNull($verifiedToken);

        self::assertSame(
            UserStatus::ACTIVE,
            $verifiedUser->getStatus()
        );

        self::assertNotNull(
            $verifiedUser->getEmailVerifiedAt()
        );

        self::assertNotNull(
            $verifiedToken->getUsedAt()
        );

        self::assertNull(
            $verifiedToken->getInvalidatedAt()
        );
    }

    /**
     * Verifies that a successfully used token cannot activate an account
     * a second time.
     *
     * Verification tokens must be single-use. A repeated request using
     * the same token must return false.
     */
    public function testVerifiedTokenCannotBeUsedTwice(): void
    {
        $user = $this->createPendingUser();

        $plainToken = $this->emailVerificationService->issueToken($user);

        $firstResult = $this->emailVerificationService->verifyToken(
            $plainToken
        );

        self::assertTrue($firstResult);

        $secondResult = $this->emailVerificationService->verifyToken(
            $plainToken
        );

        self::assertFalse($secondResult);
    }

    /**
     * Verifies that an expired token cannot verify an email address.
     *
     * The token entity constructor correctly rejects an expiration date
     * in the past. Therefore, this test creates a valid token and then
     * modifies its expiration date to simulate a token that expired later.
     *
     * Reflection is used exclusively to prepare the test fixture.
     * Production code must not modify token expiration this way.
     */
    public function testExpiredTokenCannotVerifyUser(): void
    {
        $user = $this->createPendingUser();

        $plainToken = $this->emailVerificationService->issueToken($user);

        $tokenHash = hash('sha256', $plainToken);

        $token = $this->tokenRepository->findByTokenHash($tokenHash);

        self::assertNotNull($token);

        $expirationProperty = new ReflectionProperty(
            EmailVerificationToken::class,
            'expiresAt'
        );

        $expirationProperty->setValue(
            $token,
            new DateTimeImmutable('-1 hour')
        );

        $result = $this->emailVerificationService->verifyToken(
            $plainToken
        );

        self::assertFalse($result);

        $this->entityManager->clear();

        $unchangedUser = $this->userRepository->findById($user->getId());

        self::assertNotNull($unchangedUser);

        self::assertSame(
            UserStatus::PENDING_VERIFICATION,
            $unchangedUser->getStatus()
        );

        self::assertNull(
            $unchangedUser->getEmailVerifiedAt()
        );
    }

    /**
     * Verifies that an unknown token cannot verify an account.
     */
    public function testUnknownTokenCannotVerifyUser(): void
    {
        $user = $this->createPendingUser();

        $unknownToken = bin2hex(random_bytes(32));

        $result = $this->emailVerificationService->verifyToken(
            $unknownToken
        );

        self::assertFalse($result);

        $this->entityManager->clear();

        $unchangedUser = $this->userRepository->findById($user->getId());

        self::assertNotNull($unchangedUser);

        self::assertSame(
            UserStatus::PENDING_VERIFICATION,
            $unchangedUser->getStatus()
        );

        self::assertNull(
            $unchangedUser->getEmailVerifiedAt()
        );
    }
}
