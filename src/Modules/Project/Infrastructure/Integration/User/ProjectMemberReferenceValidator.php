<?php

declare(strict_types=1);

namespace App\Modules\Project\Infrastructure\Integration\User;

use App\Modules\Project\Application\Contract\ProjectMemberReferenceValidatorInterface;
use App\Modules\User\Domain\Repository\UserRepositoryInterface;
use DomainException;

/**
 * Validates user accounts before adding them to project memberships.
 */
final readonly class ProjectMemberReferenceValidator implements ProjectMemberReferenceValidatorInterface
{
    public function __construct(private UserRepositoryInterface $userRepository,) {
    }

    /**
     * Ensures that a user exists and has an active account.
     *
     * @throws DomainException When the user does not exist or is inactive.
     */
    public function assertEligibleForProjectMembership(string $userId): void
    {
        $userId = strtolower(trim($userId));

        if (!\Symfony\Component\Uid\Uuid::isValid($userId)) {
            throw new DomainException('Invalid user identifier.');
        }

        $user = $this->userRepository->findById($userId);

        if ($user === null) {
            throw new DomainException(sprintf('User "%s" does not exist.', $userId));
        }

        if (!$user->canAuthenticate()) {
            throw new DomainException(sprintf('User "%s" does not have an active account and cannot join projects.', $userId));
        }
    }
}
