<?php

declare(strict_types=1);

namespace App\Modules\Project\Application\Service;

use App\Modules\Project\Application\Contract\ProjectInvitationAccountValidatorInterface;
use App\Modules\Project\Application\DTO\ProjectInvitationResult;
use App\Modules\Project\Domain\Entity\ProjectInvitation;
use App\Modules\Project\Domain\Entity\ProjectMember;
use App\Modules\Project\Domain\Repository\ProjectInvitationRepositoryInterface;
use App\Modules\Project\Domain\Repository\ProjectMemberRepositoryInterface;
use App\Modules\Project\Domain\Repository\ProjectRepositoryInterface;
use DomainException;
use Random\RandomException;
use App\Modules\Project\Application\Contract\ProjectTransactionInterface;

/**
 * Coordinates project invitation creation, acceptance, and revocation.
 *
 * Invitation tokens are generated using cryptographically secure randomness.
 * Only their SHA-256 hashes are persisted.
 */
final readonly class ProjectInvitationManagementService
{
    private const TOKEN_BYTES = 32;
    private const EXPIRY_DAYS = 7;

    public function __construct(
        private ProjectTransactionInterface $transaction, private ProjectRepositoryInterface $projectRepository, private ProjectInvitationRepositoryInterface $invitationRepository, private ProjectMemberRepositoryInterface $memberRepository, private ProjectAccessAuthorizationService $authorizationService, private ProjectInvitationAccountValidatorInterface $accountValidator,) {
    }

    /**
     * Creates an invitation for a project.
     *
     * @param string $projectId Project UUID.
     * @param string $actorId Authenticated inviter UUID.
     * @param string $email Invitee email address.
     * @param \App\Modules\Project\Domain\Enum\ProjectMemberRole $role Offered role.
     *
     * @return ProjectInvitationResult Invitation and one-time raw token.
     *
     * @throws DomainException If access is denied, the project is missing,
     * @throws \DateMalformedStringException
     * @throws RandomException
     *                         or a pending invitation already exists.
     */
    public function invite(string $projectId, string $actorId, string $email, \App\Modules\Project\Domain\Enum\ProjectMemberRole $role,): ProjectInvitationResult {

        $this->authorizationService->assertCanManageMembers($projectId, $actorId,);

        $email = mb_strtolower(trim($email));

        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 254) {
            throw new DomainException('The invitation email address is invalid.');
        }

        $project = $this->projectRepository->findById($projectId);

        if ($project === null) {
            throw new DomainException('The requested project does not exist.');
        }

        if ($this->invitationRepository->findPendingByProjectAndEmail($projectId, $email,) !== null) {
            throw new DomainException('A pending invitation already exists for this email address.');
        }

        $rawToken = bin2hex(random_bytes(self::TOKEN_BYTES));
        $tokenHash = hash('sha256', $rawToken);

        $invitation = new ProjectInvitation($project, $email, $actorId, $role, $tokenHash, new \DateTimeImmutable(sprintf('+%d days', self::EXPIRY_DAYS)),);

        $this->invitationRepository->save($invitation);

        return new ProjectInvitationResult($invitation, $rawToken);
    }

    /**
     * Accepts a project invitation for the authenticated user.
     *
     * @param string $rawToken One-time invitation token.
     * @param string $userId Authenticated user's UUID.
     * @param string $verifiedEmail Verified email obtained from User integration.
     *
     * @return ProjectMember The created or reactivated membership.
     *
     * @throws DomainException If the token is invalid, expired, already used,
     *                         or the account cannot accept the invitation.
     */
    public function accept(string $rawToken, string $userId, string $verifiedEmail,): ProjectMember {

        if (!preg_match('/^[a-f0-9]{64}$/', $rawToken)) {
            throw new DomainException('The invitation token is invalid.');
        }

        $tokenHash = hash('sha256', $rawToken);

        return $this->transaction->transactional(function () use ($tokenHash, $userId, $verifiedEmail,): ProjectMember {

            $invitation = $this->invitationRepository->findByTokenHashForUpdate($tokenHash);

            if ($invitation === null) {
                throw new DomainException('The invitation is invalid or no longer available.');
            }

            $this->accountValidator->assertCanAcceptInvitation($userId, $verifiedEmail,);

            $invitation->accept($userId, $verifiedEmail);

            $project = $this->projectRepository->findById($invitation->getProjectId(),);

            if ($project === null) {
                throw new DomainException('The invited project no longer exists.');
            }

            $normalizedUserId = strtolower(trim($userId));

            if (strtolower($project->getOwnerId()) === $normalizedUserId) {
                throw new DomainException('The project owner cannot accept a regular membership invitation.');
            }

            $existingMembership = $this->memberRepository->findByProjectAndUser($invitation->getProjectId(), $normalizedUserId,);

            if ($existingMembership !== null) {

                if ($existingMembership->isActive()) {
                    throw new DomainException('You are already an active member of this project.');
                }

                $existingMembership->changeRole($invitation->getRole());
                $existingMembership->reactivate();

                $member = $existingMembership;
            }
            else
            {
                $member = new ProjectMember($project, $normalizedUserId, $invitation->getRole(),);
            }

            $this->invitationRepository->save($invitation);
            $this->memberRepository->save($member);

            return $member;
        });
    }

    /**
     * Revokes a pending invitation.
     *
     * @param string $projectId Project UUID.
     * @param string $actorId Authenticated actor UUID.
     * @param string $invitationId Invitation UUID.
     *
     * @throws DomainException If access is denied or the invitation does
     *                         not belong to the requested project.
     */
    public function revoke(string $projectId, string $actorId, string $invitationId,): void {

        $this->authorizationService->assertCanManageMembers($projectId, $actorId,);

        $invitation = $this->invitationRepository->findById($invitationId);

        if ($invitation === null || $invitation->getProjectId() !== $projectId) {
            throw new DomainException('The requested invitation does not exist.');
        }

        $invitation->revoke();

        $this->invitationRepository->save($invitation);
    }
}
