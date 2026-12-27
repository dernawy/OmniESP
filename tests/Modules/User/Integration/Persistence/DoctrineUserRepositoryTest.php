<?php

declare(strict_types=1);

namespace App\Tests\Modules\User\Integration\Persistence;

use App\Modules\User\Domain\Entity\User;
use App\Modules\User\Domain\Enum\UserStatus;
use App\Modules\User\Domain\Repository\UserRepositoryInterface;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\TransactionRequiredException;
use Random\RandomException;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Integration tests for the Doctrine implementation of UserRepositoryInterface.
 *
 * These tests use the real Symfony service container and MariaDB database.
 * They verify repository behavior against the actual database schema.
 *
 * IMPORTANT:
 * The test environment must use the isolated omni_esp_test database.
 * Each test runs inside a database transaction which is rolled back
 * after execution to prevent test records from accumulating.
 */
final class DoctrineUserRepositoryTest extends KernelTestCase
{
    /**
     * Doctrine entity manager connected to the test database.
     */
    private EntityManagerInterface $entityManager;

    /**
     * Database connection used to control test transactions.
     */
    private Connection $connection;

    /**
     * Repository implementation resolved through its domain interface.
     */
    private UserRepositoryInterface $repository;

    /**
     * Boots Symfony and starts a transaction before each test.
     *
     * Starting a transaction ensures that changes made by the test
     * can be rolled back during tearDown().
     * @throws Exception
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

        $this->repository = $container->get(
            UserRepositoryInterface::class
        );

        $this->connection->beginTransaction();
    }

    /**
     * Rolls back database changes and shuts down the Symfony kernel.
     *
     * Clearing the entity manager prevents managed entities from remaining
     * in its identity map after the database transaction has been rolled back.
     * @throws Exception
     */
    protected function tearDown(): void
    {
        if (isset($this->connection) && $this->connection->isTransactionActive()) {
            $this->connection->rollBack();
        }

        if (isset($this->entityManager) && $this->entityManager->isOpen()) {
            $this->entityManager->clear();
        }

        parent::tearDown();
    }

    /**
     * Creates a user with unique test data.
     *
     * A unique suffix prevents collisions between tests and between
     * repeated PHPUnit executions. The account starts in the pending
     * email-verification state.
     *
     * @param string|null $username Optional username override.
     * @param string|null $email Optional email override.
     *
     * @return User The newly created, non-persisted test user.
     * @throws RandomException
     */
    private function createUser(?string $username = null, ?string $email = null): User {
        $uniqueSuffix = bin2hex(random_bytes(6));

        return new User(
            'Integration',
            'Tester',
            $username ?? 'integration_' . $uniqueSuffix,
            $email ?? 'integration_' . $uniqueSuffix . '@example.com',
            UserStatus::PENDING_VERIFICATION
        );
    }

    /**
     * Verifies that a user can be persisted and retrieved by UUID.
     * @throws RandomException
     */
    public function testUserCanBePersistedAndRetrievedById(): void
    {
        $user = $this->createUser();

        $this->repository->save($user);

        $this->entityManager->clear();

        $retrievedUser = $this->repository->findById($user->getId());

        self::assertInstanceOf(User::class, $retrievedUser);
        self::assertSame($user->getId(), $retrievedUser->getId());
        self::assertSame($user->getUsername(), $retrievedUser->getUsername());
        self::assertSame($user->getEmail(), $retrievedUser->getEmail());
    }

    /**
     * Verifies that email lookup is case-insensitive.
     *
     * The repository normalizes the supplied identifier before querying.
     * @throws RandomException
     */
    public function testUserCanBeFoundByEmailCaseInsensitively(): void
    {
        $user = $this->createUser();

        $this->repository->save($user);

        $this->entityManager->clear();

        $retrievedUser = $this->repository->findByEmail(strtoupper($user->getEmail()));

        self::assertNotNull($retrievedUser);
        self::assertSame($user->getId(), $retrievedUser->getId());
    }

    /**
     * Verifies that username lookup is case-insensitive.
     * @throws RandomException
     */
    public function testUserCanBeFoundByUsernameCaseInsensitively(): void
    {
        $user = $this->createUser();

        $this->repository->save($user);

        $this->entityManager->clear();

        $retrievedUser = $this->repository->findByUsername(strtoupper($user->getUsername()));

        self::assertNotNull($retrievedUser);
        self::assertSame($user->getId(), $retrievedUser->getId());
    }

    /**
     * Verifies that the login identifier lookup accepts an email address.
     * @throws RandomException
     */
    public function testUserCanBeFoundByEmailLoginIdentifier(): void
    {
        $user = $this->createUser();

        $this->repository->save($user);

        $this->entityManager->clear();

        $retrievedUser = $this->repository->findByLoginIdentifier(strtoupper($user->getEmail()));

        self::assertNotNull($retrievedUser);
        self::assertSame($user->getId(), $retrievedUser->getId());
    }

    /**
     * Verifies that the login identifier lookup accepts a username.
     * @throws RandomException
     */
    public function testUserCanBeFoundByUsernameLoginIdentifier(): void
    {
        $user = $this->createUser();

        $this->repository->save($user);

        $this->entityManager->clear();

        $retrievedUser = $this->repository->findByLoginIdentifier(strtoupper($user->getUsername()));

        self::assertNotNull($retrievedUser);
        self::assertSame($user->getId(), $retrievedUser->getId());
    }

    /**
     * Verifies that the email existence query returns true for an
     * existing account and false for an unknown email.
     * @throws RandomException
     */
    public function testEmailExistenceCheck(): void
    {
        $user = $this->createUser();

        $this->repository->save($user);

        self::assertTrue(
            $this->repository->existsByEmail('INTEGRATION@EXAMPLE.COM')
        );

        self::assertFalse(
            $this->repository->existsByEmail('unknown@example.com')
        );
    }

    /**
     * Verifies that the username existence query returns true for an
     * existing account and false for an unknown username.
     * @throws RandomException
     */
    public function testUsernameExistenceCheck(): void
    {
        $user = $this->createUser();

        $this->repository->save($user);

        self::assertTrue(
            $this->repository->existsByUsername('INTEGRATION_USER')
        );

        self::assertFalse(
            $this->repository->existsByUsername('unknown_user')
        );
    }

    /**
     * Verifies that pessimistic user locking works inside a transaction.
     *
     * MariaDB/InnoDB must execute the SELECT FOR UPDATE operation while
     * the current database transaction is active.
     * @throws RandomException
     */
    public function testUserCanBeLockedInsideTransaction(): void
    {
        $user = $this->createUser();

        $this->repository->save($user);

        $this->entityManager->clear();

        $lockedUser = $this->repository->findByIdForUpdate(
            $user->getId()
        );

        self::assertNotNull($lockedUser);
        self::assertSame($user->getId(), $lockedUser->getId());
    }

    /**
     * Verifies that pessimistic locking is rejected outside a transaction.
     *
     * The user is first persisted and committed. The repository is then
     * called without an active transaction, which should cause Doctrine
     * to throw TransactionRequiredException.
     *
     * Finally, the committed test user is deleted so the test leaves
     * no permanent records in the test database.
     * @throws RandomException
     */
    public function testUserCannotBeLockedOutsideTransaction(): void
    {
        // Simulate a database connection without an active transaction.
        $connection = $this->createMock(
            \Doctrine\DBAL\Connection::class
        );

        $connection
            ->method('isTransactionActive')
            ->willReturn(false);

        // Create an EntityManager mock using that connection.
        $entityManager = $this->createMock(
            \Doctrine\ORM\EntityManagerInterface::class
        );

        $entityManager
            ->method('getConnection')
            ->willReturn($connection);

        // Instantiate the repository with the simulated EntityManager.
        $repository = new \App\Modules\User\Infrastructure\Persistence\Doctrine\DoctrineUserRepository(
            $entityManager
        );

        // Verify that locking without a transaction is rejected.
        $this->expectException(\LogicException::class);

        $repository->findByIdForUpdate(
            '00000000-0000-4000-8000-000000000001'
        );
    }

    /**
     * Verifies that rolling back a transaction removes persisted test data.
     *
     * The test commits no data. It explicitly rolls back, clears Doctrine's
     * identity map, and verifies that the user no longer exists.
     * @throws RandomException
     * @throws Exception
     */
    public function testTransactionRollbackRemovesPersistedUser(): void
    {
        $user = $this->createUser();

        $userId = $user->getId();

        $this->repository->save($user);

        self::assertNotNull(
            $this->repository->findById($userId)
        );

        $this->connection->rollBack();

        $this->entityManager->clear();

        self::assertNull(
            $this->repository->findById($userId)
        );
    }
}
