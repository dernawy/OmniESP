<?php

declare(strict_types=1);

namespace App\Modules\Project\Infrastructure\Integration\User;

use App\Modules\Project\Application\Contract\ProjectInvitationAccountValidatorInterface;
use App\Modules\User\Domain\Repository\UserRepositoryInterface;
use DomainException;

/**
 * Validates user accounts before accepting project invitations.
 */
final readonly class ProjectInvitationAccountValidator implements ProjectInvitationAccountValidatorInterface
{
    public function __construct(private UserRepositoryInterface $userRepository,) {
    }

    /**
     * Ensures that an invitation can be accepted by the specified account.
     *
     * The account must exist, have the invitation email address,
     * have a verified email and be active.
     *
     * @throws DomainException When the account is missing, inactive,
     *                         or its email is not verified or does not match.
     */
    public function assertCanAcceptInvitation(string $userId, string $verifiedEmail): void {

        $userId = strtolower(trim($userId));
        $verifiedEmail = strtolower(trim($verifiedEmail));

        if ($userId === '' || $verifiedEmail === '') {
            throw new DomainException('A valid user identifier and verified email are required.');
        }

        $user = $this->userRepository->findById($userId);

        if ($user === null) {
            throw new DomainException(sprintf('User "%s" does not exist.', $userId));
        }

        if ($user->getEmail() !== $verifiedEmail) {
            throw new DomainException('The invitation email does not match the user account email.');
        }

        if ($user->getEmailVerifiedAt() === null) {
            throw new DomainException('The user must verify their email before accepting an invitation.');
        }

        if (!$user->canAuthenticate()) {
            throw new DomainException('The user account is not active and cannot accept invitations.');
        }
    }
}
