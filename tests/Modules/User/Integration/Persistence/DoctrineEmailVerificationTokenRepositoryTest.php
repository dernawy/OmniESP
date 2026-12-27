<?php

declare(strict_types=1);

namespace App\Tests\Modules\User\Integration\Persistence;

use App\Modules\User\Domain\Entity\EmailVerificationToken;
use App\Modules\User\Domain\Entity\User;
use App\Modules\User\Domain\Enum\UserStatus;
use App\Modules\User\Domain\Repository\EmailVerificationTokenRepositoryInterface;
use App\Modules\User\Domain\Repository\UserRepositoryInterface;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Integration tests for DoctrineEmailVerificationTokenRepository.
 *
 * These tests boot the real Symfony application and use the configured
 * Doctrine repositories against the isolated MariaDB test database.
 *
 * Every test runs inside a database transaction. The transaction is
 * rolled back after the test so that test records do not accumulate.
 *
 * The tests cover:
 * - Token persistence and retrieval by hash.
 * - Retrieval of usable tokens belonging to a user.
 * - Exclusion of used, invalidated, and expired tokens.
 * - Saving multiple tokens in one operation.
 * - Pessimistic locking inside a transaction.
 */
final class DoctrineEmailVerificationTokenRepositoryTest extends KernelTestCase
{
    /**
     * Doctrine entity manager connected to the test database.
     */
    private EntityManagerInterface $entityManager;

    /**
     * Database connection used to isolate each test in a transaction.
     */
    private Connection $connection;

    /**
     * Repository responsible for email verification token persistence.
     */
    private EmailVerificationTokenRepositoryInterface $tokenRepository;

    /**
     * Repository responsible for user persistence.
     */
    private UserRepositoryInterface $userRepository;

    /**
     * Boots Symfony and starts a database transaction before each test.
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

        $this->tokenRepository = $container->get(
            EmailVerificationTokenRepositoryInterface::class
        );

        $this->userRepository = $container->get(
            UserRepositoryInterface::class
        );

        $this->connection->beginTransaction();
    }

    /**
     * Rolls back database changes and clears Doctrine's identity map.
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
     * Creates and persists a unique test user.
     *
     * The user is created in the pending email-verification state because
     * verification tokens are issued during that stage of registration.
     *
     * @return User The persisted test user.
     */
    private function createPersistedUser(): User
    {
        $uniqueSuffix = bin2hex(random_bytes(6));

        $user = new User(
            'Integration',
            'Token Tester',
            'token_user_' . $uniqueSuffix,
            'token_user_' . $uniqueSuffix . '@example.com',
            UserStatus::PENDING_VERIFICATION
        );

        $this->userRepository->save($user);

        return $user;
    }

    /**
     * Generates a valid SHA-256 hash for a test token.
     *
     * The repository stores token hashes, never the original verification
     * token. This helper creates a hash without retaining a plain token.
     *
     * @return string A 64-character lowercase hexadecimal SHA-256 hash.
     */
    private function createTokenHash(): string
    {
        return hash('sha256', bin2hex(random_bytes(32)));
    }

    /**
     * Creates a token associated with a persisted test user.
     *
     * The token receives an expiration date one hour in the future so
     * that it is initially usable.
     *
     * @param User   $user      The user associated with the token.
     * @param string|null $tokenHash Optional token hash.
     *
     * @return EmailVerificationToken The newly created token.
     */
    private function createToken(
        User $user,
        ?string $tokenHash = null
    ): EmailVerificationToken {
        return new EmailVerificationToken(
            $user,
            $tokenHash ?? $this->createTokenHash(),
            new DateTimeImmutable('+1 hour')
        );
    }

    /**
     * Verifies that a token can be persisted and retrieved by its hash.
     */
    public function testTokenCanBePersistedAndRetrievedByHash(): void
    {
        $user = $this->createPersistedUser();
        $tokenHash = $this->createTokenHash();

        $token = $this->createToken($user, $tokenHash);

        $this->tokenRepository->save($token);

        $this->entityManager->clear();

        $retrievedToken = $this->tokenRepository->findByTokenHash(
            $tokenHash
        );

        self::assertInstanceOf(
            EmailVerificationToken::class,
            $retrievedToken
        );

        self::assertSame(
            $token->getId(),
            $retrievedToken->getId()
        );

        self::assertSame(
            $tokenHash,
            $retrievedToken->getTokenHash()
        );
    }

    /**
     * Verifies that an unknown token hash returns null.
     */
    public function testUnknownTokenHashReturnsNull(): void
    {
        $retrievedToken = $this->tokenRepository->findByTokenHash(
            $this->createTokenHash()
        );

        self::assertNull($retrievedToken);
    }

    /**
     * Verifies that usable tokens are returned only for their associated user.
     */
    public function testFindUsableByUserReturnsTheUsersUsableTokens(): void
    {
        $user = $this->createPersistedUser();

        $firstToken = $this->createToken($user);
        $secondToken = $this->createToken($user);

        $this->tokenRepository->saveMany([
            $firstToken,
            $secondToken,
        ]);

        $this->entityManager->clear();

        $retrievedUser = $this->userRepository->findById(
            $user->getId()
        );

        self::assertNotNull($retrievedUser);

        $usableTokens = $this->tokenRepository->findUsableByUser(
            $retrievedUser
        );

        self::assertCount(2, $usableTokens);

        $retrievedIds = array_map(
            static fn (EmailVerificationToken $token): string => $token->getId(),
            $usableTokens
        );

        self::assertContains($firstToken->getId(), $retrievedIds);
        self::assertContains($secondToken->getId(), $retrievedIds);
    }

    /**
     * Verifies that used tokens are excluded from usable-token results.
     */
    public function testFindUsableByUserExcludesUsedTokens(): void
    {
        $user = $this->createPersistedUser();

        $usableToken = $this->createToken($user);
        $usedToken = $this->createToken($user);

        $usedToken->markAsUsed(new DateTimeImmutable());

        $this->tokenRepository->saveMany([
            $usableToken,
            $usedToken,
        ]);

        $this->entityManager->clear();

        $retrievedUser = $this->userRepository->findById(
            $user->getId()
        );

        self::assertNotNull($retrievedUser);

        $usableTokens = $this->tokenRepository->findUsableByUser(
            $retrievedUser
        );

        self::assertCount(1, $usableTokens);
        self::assertSame(
            $usableToken->getId(),
            $usableTokens[0]->getId()
        );
    }

    /**
     * Verifies that invalidated tokens are excluded from usable-token results.
     */
    public function testFindUsableByUserExcludesInvalidatedTokens(): void
    {
        $user = $this->createPersistedUser();

        $usableToken = $this->createToken($user);
        $invalidatedToken = $this->createToken($user);

        $invalidatedToken->invalidate(new DateTimeImmutable());

        $this->tokenRepository->saveMany([
            $usableToken,
            $invalidatedToken,
        ]);

        $this->entityManager->clear();

        $retrievedUser = $this->userRepository->findById(
            $user->getId()
        );

        self::assertNotNull($retrievedUser);

        $usableTokens = $this->tokenRepository->findUsableByUser(
            $retrievedUser
        );

        self::assertCount(1, $usableTokens);
        self::assertSame(
            $usableToken->getId(),
            $usableTokens[0]->getId()
        );
    }

    /**
     * Verifies that expired tokens are excluded from usable-token results.
     *
     * The entity constructor correctly rejects an expiration date in the
     * past. Therefore, this test first creates a valid token and then
     * changes its expiration date through reflection to simulate a token
     * that expired after it was originally created.
     *
     * Reflection is used only to prepare this test fixture. Production
     * application code must not modify the expiration date this way.
     */
    public function testFindUsableByUserExcludesExpiredTokens(): void
    {
        $user = $this->createPersistedUser();

        $usableToken = $this->createToken($user);
        $expiredToken = $this->createToken($user);

        $expirationProperty = new \ReflectionProperty(
            EmailVerificationToken::class,
            'expiresAt'
        );

        $expirationProperty->setValue(
            $expiredToken,
            new DateTimeImmutable('-1 hour')
        );

        $this->tokenRepository->saveMany([
            $usableToken,
            $expiredToken,
        ]);

        $this->entityManager->clear();

        $retrievedUser = $this->userRepository->findById(
            $user->getId()
        );

        self::assertNotNull($retrievedUser);

        $usableTokens = $this->tokenRepository->findUsableByUser(
            $retrievedUser
        );

        self::assertCount(1, $usableTokens);
        self::assertSame(
            $usableToken->getId(),
            $usableTokens[0]->getId()
        );
    }

    /**
     * Verifies that saveMany persists several tokens in one repository call.
     */
    public function testSaveManyPersistsMultipleTokens(): void
    {
        $user = $this->createPersistedUser();

        $firstToken = $this->createToken($user);
        $secondToken = $this->createToken($user);
        $thirdToken = $this->createToken($user);

        $this->tokenRepository->saveMany([
            $firstToken,
            $secondToken,
            $thirdToken,
        ]);

        $this->entityManager->clear();

        self::assertNotNull(
            $this->tokenRepository->findByTokenHash(
                $firstToken->getTokenHash()
            )
        );

        self::assertNotNull(
            $this->tokenRepository->findByTokenHash(
                $secondToken->getTokenHash()
            )
        );

        self::assertNotNull(
            $this->tokenRepository->findByTokenHash(
                $thirdToken->getTokenHash()
            )
        );
    }

    /**
     * Verifies that a token can be locked inside an active transaction.
     *
     * The test transaction is started in setUp(). The repository must
     * successfully execute its pessimistic write-locking query.
     */
    public function testTokenCanBeLockedInsideTransaction(): void
    {
        $user = $this->createPersistedUser();

        $token = $this->createToken($user);

        $this->tokenRepository->save($token);

        $this->entityManager->clear();

        $lockedToken = $this->tokenRepository->findByTokenHashForUpdate(
            $token->getTokenHash()
        );

        self::assertNotNull($lockedToken);

        self::assertSame(
            $token->getId(),
            $lockedToken->getId()
        );
    }
}
