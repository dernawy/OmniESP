<?php

declare(strict_types=1);

namespace App\Modules\User\Application\Service;

use App\Modules\User\Application\Exception\UserStatusChangeException;
use App\Modules\User\Domain\Entity\User;
use App\Modules\User\Domain\Repository\EmailVerificationTokenRepositoryInterface;
use App\Modules\User\Domain\Repository\PasswordResetTokenRepositoryInterface;
use App\Modules\User\Domain\Repository\EmailChangeTokenRepositoryInterface;
use App\Modules\User\Domain\Enum\UserStatus;
use App\Modules\User\Domain\Repository\UserRepositoryInterface;
use Doctrine\ORM\EntityManagerInterface;
use InvalidArgumentException;
use Throwable;

/**
 * Provides authorized application operations for user administration.
 *
 * Administrative controllers must use this service instead of
 * modifying account lifecycle properties directly.
 */
final readonly class UserAdministrationService
{
    public function __construct(private EntityManagerInterface $entityManager, private UserRepositoryInterface $userRepository, private PasswordResetTokenRepositoryInterface $passwordResetTokenRepository, private EmailChangeTokenRepositoryInterface $emailChangeTokenRepository, private readonly EmailVerificationTokenRepositoryInterface $emailVerificationTokenRepository,) {
    }

    /**
     * Changes a user's account status after verifying the administrator's
     * privileges and the target account's permissions.
     *
     * Security rules:
     * - The acting administrator must still have ROLE_ADMIN.
     * - Administrators cannot change their own account status.
     * - Ordinary administrators cannot modify other administrators.
     * - Only super administrators can modify administrator accounts.
     * - All checks and modifications occur inside one transaction.
     *
     * @throws UserStatusChangeException When the operation is unauthorized
     *                                   or the transition is invalid.
     */
    public function changeStatus(string $userId, string $administratorId, UserStatus $newStatus): void {

        if ($userId === $administratorId) {
            throw new UserStatusChangeException('You cannot change your own account status.');
        }

        try {

            $this->entityManager->wrapInTransaction(function () use ($userId, $administratorId, $newStatus): void {

                // Retrieve and lock the administrator performing the operation.
                $administrator = $this->userRepository->findByIdForUpdate($administratorId);

                if ($administrator === null || !in_array('ROLE_ADMIN', $administrator->getRoles(), true)) {
                    throw new UserStatusChangeException('Administrator privileges are required.');
                }

                // Retrieve and lock the target account.
                $user = $this->userRepository->findByIdForUpdate($userId);

                if ($user === null) {
                    throw new UserStatusChangeException('The requested user account does not exist.');
                }

                // Determine the privileges of the target account and the administrator.
                $targetIsAdministrator = in_array('ROLE_ADMIN', $user->getRoles(), true);

                $targetIsSuperAdministrator = in_array('ROLE_SUPER_ADMIN', $user->getRoles(), true);

                $actorIsSuperAdministrator = in_array('ROLE_SUPER_ADMIN', $administrator->getRoles(), true);

                // Only a super-administrator may modify an administrator account.
                if ($targetIsAdministrator && !$actorIsSuperAdministrator) {
                    throw new UserStatusChangeException('Only a super-administrator can modify another administrator account.');
                }

                // Super-administrator accounts are protected from status changes.
                if ($targetIsSuperAdministrator) {
                    throw new UserStatusChangeException('Super-administrator accounts cannot be modified through this operation.');
                }

                try {
                    $user->changeStatus($newStatus);
                }
                catch (InvalidArgumentException $exception) {
                    throw new UserStatusChangeException($exception->getMessage(), previous: $exception);
                }

                // Invalidate outstanding security tokens when access is revoked.
                if (in_array($newStatus, [UserStatus::SUSPENDED, UserStatus::DEACTIVATED], true)) {
                    $this->invalidateAccountSecurityTokens($user);
                }

                $this->entityManager->flush();
            });
        }
        catch (UserStatusChangeException $exception) {
            throw $exception;
        }
        catch (Throwable $exception) {
            throw new UserStatusChangeException('The account status could not be changed.', previous: $exception);
        }
    }

    /**
     * Invalidates all outstanding security tokens for an account.
     *
     * This prevents suspended or deactivated accounts from using
     * previously issued password-reset, email-change, or email-verification
     * links.
     */
    private function invalidateAccountSecurityTokens(User $user): void
    {
        // Invalidate outstanding password-reset tokens.
        foreach ($this->passwordResetTokenRepository->findUsableByUser($user) as $token) {
            $token->invalidate();
        }

        // Invalidate outstanding email-change tokens.
        foreach ($this->emailChangeTokenRepository->findUsableByUser($user) as $token) {
            $token->invalidate();
        }

        // Invalidate outstanding email-verification tokens.
        foreach ($this->emailVerificationTokenRepository->findUsableByUser($user) as $token) {
            $token->invalidate();
        }

        // Release any reserved email address.
        $user->cancelPendingEmailChange();
    }
}
