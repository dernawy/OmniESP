<?php

declare(strict_types=1);

namespace App\Modules\Project\Infrastructure\Validation;

use App\Modules\Project\Application\Contract\ProjectOwnerReferenceValidatorInterface;
use App\Modules\User\Domain\Repository\UserRepositoryInterface;
use DomainException;

/**
 * Validates that a user account is eligible to own projects.
 */
final class ProjectOwnerReferenceValidator implements ProjectOwnerReferenceValidatorInterface
{
    public function __construct(private readonly UserRepositoryInterface $userRepository) {
    }

    /**
     * Ensures that the referenced owner exists and has an active account.
     *
     * @throws DomainException When the user does not exist or cannot authenticate.
     */
    public function assertCanOwnProjects(string $userId): void
    {
        $user = $this->userRepository->findById($userId);

        if ($user === null || !$user->canAuthenticate()) {
            throw new DomainException('The account is not eligible to own projects.');
        }
    }

    public function lockOwnerForProjectCreation(string $userId): void
    {
        $user = $this->userRepository->findByIdForUpdate($userId);
        if ($user === null || !$user->canAuthenticate()) throw new DomainException('The account is not eligible to own projects.');
    }
}
