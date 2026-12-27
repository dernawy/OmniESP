<?php

declare(strict_types=1);

namespace App\Modules\Security\Infrastructure\Authentication\Provider;

use App\Modules\User\Domain\Entity\User;
use App\Modules\User\Domain\Repository\UserRepositoryInterface;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;

/**
 * Loads platform users for Symfony Security authentication.
 *
 * This provider belongs to the Security module because retrieving an
 * authenticated user is part of the platform's authentication process.
 *
 * Responsibilities:
 *
 * - Retrieve a user using an email address or username.
 * - Delegate persistence access to the User module repository contract.
 * - Prevent accounts that are not ACTIVE from authenticating.
 * - Reload an authenticated user from persistent storage when required.
 * - Confirm that this provider supports the platform User entity.
 *
 * Architectural boundaries:
 *
 * - This class does not execute Doctrine queries directly.
 * - This class does not create or modify user accounts.
 * - This class does not verify passwords. Symfony's authenticator and
 *   password hasher handle password verification.
 * - The User module remains responsible for user data and persistence.
 *
 * Security behavior:
 *
 * Accounts that are missing or not ACTIVE are rejected using the same
 * UserNotFoundException type. This avoids exposing account existence
 * through the provider's authentication result.
 */
final class PlatformUserProvider implements UserProviderInterface
{
    /**
     * Creates the platform user provider.
     *
     * The repository interface is injected rather than a concrete Doctrine
     * repository, preserving the dependency direction between modules.
     *
     * @param UserRepositoryInterface $userRepository
     *        Provides access to persisted platform users.
     */
    public function __construct(
        private readonly UserRepositoryInterface $userRepository
    ) {
    }

    /**
     * Loads a user using an email address or username.
     *
     * The repository is responsible for normalizing the identifier and
     * locating the corresponding account.
     *
     * Only ACTIVE accounts are returned to Symfony Security.
     *
     * @param string $identifier
     *        The email address or username submitted during authentication.
     *
     * @return UserInterface
     *         The matching active platform user.
     *
     * @throws UserNotFoundException
     *         If the account does not exist or is not allowed to authenticate.
     */
    public function loadUserByIdentifier(string $identifier): UserInterface
    {
        $user = $this->userRepository->findByLoginIdentifier($identifier);

        if ($user === null || !$user->canAuthenticate()) {
            throw new UserNotFoundException(
                'The requested user account could not be authenticated.'
            );
        }

        return $user;
    }

    /**
     * Refreshes a user from persistent storage.
     *
     * Symfony may call this method when it needs to reload the user stored
     * in the security token, for example during a subsequent request.
     *
     * The user is retrieved again by its stable UUID. The account's current
     * status is checked so that a suspended or deactivated account cannot
     * continue using an existing authenticated session.
     *
     * @param UserInterface $user
     *        The user instance currently held by Symfony Security.
     *
     * @return UserInterface
     *         The refreshed active user instance.
     *
     * @throws UnsupportedUserException
     *         If the supplied object is not an instance of the platform User.
     *
     * @throws UserNotFoundException
     *         If the account no longer exists or is not ACTIVE.
     */
    public function refreshUser(UserInterface $user): UserInterface
    {
        if (!$user instanceof User) {
            throw new UnsupportedUserException(
                sprintf(
                    'Instances of "%s" are not supported by this user provider.',
                    get_debug_type($user)
                )
            );
        }

        $refreshedUser = $this->userRepository->findById($user->getId());

        if (
            $refreshedUser === null
            || !$refreshedUser->canAuthenticate()
        ) {
            throw new UserNotFoundException(
                'The requested user account could not be authenticated.'
            );
        }

        return $refreshedUser;
    }

    /**
     * Determines whether this provider supports the supplied user class.
     *
     * Symfony uses this method when refreshing users from the security
     * session. The provider supports the platform User class and classes
     * derived from it.
     *
     * @param string $class
     *        The fully qualified class name Symfony wants to check.
     *
     * @return bool
     *         True when the class is the platform User class or a subclass;
     *         false otherwise.
     */
    public function supportsClass(string $class): bool
    {
        return is_a($class, User::class, true);
    }
}
