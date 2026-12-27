<?php

declare(strict_types=1);

namespace App\Modules\User\Infrastructure\Persistence\Doctrine;

use App\Modules\User\Domain\Entity\User;
use App\Modules\User\Domain\Repository\UserRepositoryInterface;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use LogicException;

/**
 * Doctrine implementation of the User repository.
 *
 * Centralizes user persistence and lookup operations.
 * All email, username, and login-identifier comparisons are
 * case-insensitive and use normalized values.
 */
final class DoctrineUserRepository implements UserRepositoryInterface
{
    public function __construct(private readonly EntityManagerInterface $entityManager,) {
    }

    /**
     * Finds a user by their UUID.
     */
    public function findById(string $id): ?User
    {
        return $this->entityManager->getRepository(User::class)->find($id);
    }

    /**
     * Finds a user using their normalized email address.
     */
    public function findByEmail(string $email): ?User
    {
        return $this->entityManager
            ->getRepository(User::class)
            ->createQueryBuilder('u')
            ->where('LOWER(u.email) = :email')
            ->setParameter('email', mb_strtolower(trim($email)))
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Finds a user using their normalized username.
     */
    public function findByUsername(string $username): ?User
    {
        return $this->entityManager
            ->getRepository(User::class)
            ->createQueryBuilder('u')
            ->where('LOWER(u.username) = :username')
            ->setParameter('username', mb_strtolower(trim($username)))
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Finds an account using either its email address or username.
     *
     * Used by the authentication provider.
     */
    public function findByLoginIdentifier(string $identifier): ?User
    {
        $identifier = mb_strtolower(trim($identifier));

        return $this->entityManager
            ->getRepository(User::class)
            ->createQueryBuilder('u')
            ->where('LOWER(u.email) = :identifier')
            ->orWhere('LOWER(u.username) = :identifier')
            ->setParameter('identifier', $identifier)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Checks whether an email address is already registered.
     */
    public function existsByEmail(string $email): bool
    {
        return $this->countUsersByField('email', mb_strtolower(trim($email)),) > 0;
    }

    /**
     * Checks whether a username is already registered.
     */
    public function existsByUsername(string $username): bool
    {
        return $this->countUsersByField('username', mb_strtolower(trim($username)),) > 0;
    }

    /**
     * Checks whether an email address is reserved by a pending
     * email-change request.
     */
    public function existsByPendingEmail(string $email): bool
    {
        return $this->entityManager
                ->getRepository(User::class)
                ->createQueryBuilder('u')
                ->select('COUNT(u.id)')
                ->where('LOWER(u.pendingEmail) = :email')
                ->setParameter('email', mb_strtolower(trim($email)))
                ->getQuery()
                ->getSingleScalarResult() > 0;
    }

    /**
     * Retrieves a user while acquiring a pessimistic write lock.
     *
     * This method must only be called inside an active database
     * transaction. It prevents concurrent operations from modifying
     * the same account simultaneously.
     */
    public function findByIdForUpdate(string $id): ?User
    {
        if (!$this->entityManager->getConnection()->isTransactionActive()) {
            throw new LogicException(
                'A transaction must be active before locking a user.',
            );
        }

        return $this->entityManager
            ->getRepository(User::class)
            ->createQueryBuilder('u')
            ->where('u.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->getOneOrNullResult();
    }

    /**
     * Persists a user and immediately flushes the changes.
     */
    public function save(User $user): void
    {
        $this->entityManager->persist($user);
        $this->entityManager->flush();
    }

    /**
     * Removes a user and immediately flushes the deletion.
     */
    public function remove(User $user): void
    {
        $this->entityManager->remove($user);
        $this->entityManager->flush();
    }

    /**
     * Counts users matching a supported database field.
     *
     * The field is restricted internally to prevent arbitrary
     * DQL field injection.
     */
    private function countUsersByField(string $field, string $value): int
    {
        if (!in_array($field, ['email', 'username'], true)) {
            throw new LogicException('Unsupported user lookup field.');
        }

        return (int) $this->entityManager
            ->getRepository(User::class)
            ->createQueryBuilder('u')
            ->select('COUNT(u.id)')
            ->where(sprintf('LOWER(u.%s) = :value', $field))
            ->setParameter('value', $value)
            ->getQuery()
            ->getSingleScalarResult();
    }
}
