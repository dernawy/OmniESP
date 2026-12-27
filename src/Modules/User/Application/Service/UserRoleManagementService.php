<?php

declare(strict_types=1);

namespace App\Modules\User\Application\Service;

use App\Modules\User\Application\Exception\UserRoleManagementException;
use App\Modules\User\Domain\Repository\UserRepositoryInterface;
use Doctrine\ORM\EntityManagerInterface;
use InvalidArgumentException;
use Throwable;

/**
 * Handles controlled administrator privilege modifications.
 *
 * This service deliberately supports only ROLE_ADMIN.
 * ROLE_SUPER_ADMIN is outside the scope of ordinary role management.
 */
final readonly class UserRoleManagementService
{
    public function __construct(private EntityManagerInterface $entityManager, private UserRepositoryInterface $userRepository,) {
    }

    /**
     * Grants or revokes ROLE_ADMIN for a specified user.
     *
     * @throws UserRoleManagementException If the operation is invalid.
     */
    public function setAdministratorPrivilege(string $targetUserId, string $currentAdministratorId, bool $enabled,): void {

        if ($targetUserId === $currentAdministratorId) {
            throw new UserRoleManagementException('You cannot modify your own administrator privileges.');
        }

        try {

            $this->entityManager->wrapInTransaction(function () use ($targetUserId, $currentAdministratorId, $enabled): void {

                // Lock and verify the administrator performing this operation.
                $actor = $this->userRepository->findByIdForUpdate($currentAdministratorId);

                if ($actor === null || !in_array('ROLE_SUPER_ADMIN', $actor->getRoles(), true)) {
                    throw new UserRoleManagementException('Super-administrator privileges are required.');
                }

                // Retrieve and lock the account whose privileges will be changed.
                $user = $this->userRepository->findByIdForUpdate($targetUserId);

                if ($user === null) {
                    throw new UserRoleManagementException('The requested user does not exist.');
                }

                // Protect super-administrator accounts from privilege modifications.
                if (in_array('ROLE_SUPER_ADMIN', $user->getRoles(), true)) {
                    throw new UserRoleManagementException('Super-administrator privileges cannot be modified through this operation.');
                }

                try {
                    $user->setAdministratorPrivilege($enabled);
                }
                catch (InvalidArgumentException $exception) {
                    throw new UserRoleManagementException($exception->getMessage(), previous: $exception);
                }

                $this->entityManager->flush();
            });
        }
        catch (UserRoleManagementException $exception) {
            throw $exception;
        }
        catch (Throwable $exception) {
            throw new UserRoleManagementException('The administrator privileges could not be updated.', previous: $exception);
        }
    }
}
