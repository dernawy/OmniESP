<?php

declare(strict_types=1);

namespace App\Modules\User\Domain\Repository;

use App\Modules\User\Domain\Entity\User;

/**
 * Defines the persistence operations required by the User module.
 *
 * This interface isolates the User module's application and domain
 * logic from the underlying persistence technology.
 *
 * The Doctrine implementation is responsible for executing these
 * operations against the database.
 *
 * Application services should depend on this interface rather than
 * directly depending on Doctrine repositories or entity managers.
 */
interface UserRepositoryInterface
{
    /**
     * Finds a user by their UUID.
     *
     * @param string $id User UUID in RFC 4122 textual representation.
     *
     * @return User|null Matching user, or null if no user exists.
     */
    public function findById(string $id): ?User;

    /**
     * Finds a user using their normalized email address.
     *
     * @param string $email Email address to search for.
     *
     * @return User|null Matching user, or null if not found.
     */
    public function findByEmail(string $email): ?User;

    /**
     * Finds a user using their normalized username.
     *
     * @param string $username Username to search for.
     *
     * @return User|null Matching user, or null if not found.
     */
    public function findByUsername(string $username): ?User;

    /**
     * Resolves a login identifier as either an email or username.
     *
     * The identifier is trimmed and normalized to lowercase.
     *
     * @param string $identifier Email address or username.
     *
     * @return User|null Matching user, or null if not found.
     */
    public function findByLoginIdentifier(string $identifier): ?User;

    /**
     * Checks whether an email address is already registered.
     *
     * @param string $email Email address to check.
     *
     * @return bool True if the email address already exists.
     */
    public function existsByEmail(string $email): bool;

    /**
     * Checks whether a username is already registered.
     *
     * @param string $username Username to check.
     *
     * @return bool True if the username already exists.
     */
    public function existsByUsername(string $username): bool;

    /**
     * Persists a user entity.
     *
     * When flush is true, changes are immediately synchronized
     * with the database.
     *
     * When flush is false, the caller is responsible for flushing
     * the entity manager later.
     *
     * @param User $user User entity to persist.
     *
     * @return void
     */
    public function save(User $user): void;

    /**
     * Removes a user entity.
     *
     * The caller must ensure that removal is permitted by the
     * account lifecycle and platform retention policies.
     *
     * @param User $user User entity to remove.
     *
     * @return void
     */
    public function remove(User $user): void;

    /**
     * Finds a user by UUID and locks the database row for exclusive access.
     *
     * This method must be called inside an active database transaction.
     * It is used to serialize operations that replace a user's verification
     * tokens and prevent concurrent issuance of multiple valid tokens.
     *
     * @param string $id UUID of the user.
     *
     * @return User|null The matching user, or null.
     */
    public function findByIdForUpdate(string $id): ?User;

    /**
     * Checks whether a pending email address is already associated
     * with another user account.
     *
     * @param string $email The normalized email address.
     *
     * @return bool True when another user has this pending email.
     */
    public function existsByPendingEmail(string $email): bool;
}
