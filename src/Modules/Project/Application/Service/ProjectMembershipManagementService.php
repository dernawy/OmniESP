<?php

declare(strict_types=1);

namespace App\Modules\Project\Application\Service;

use App\Modules\Project\Application\Contract\ProjectMemberReferenceValidatorInterface;
use App\Modules\Project\Domain\Entity\ProjectMember;
use App\Modules\Project\Domain\Enum\ProjectMemberRole;
use App\Modules\Project\Domain\Repository\ProjectMemberRepositoryInterface;
use App\Modules\Project\Domain\Repository\ProjectRepositoryInterface;
use DomainException;
use Symfony\Component\Uid\Uuid;

/**
 * Coordinates project membership operations.
 *
 * This service is responsible for:
 * - adding members;
 * - changing membership roles;
 * - revoking memberships;
 * - reactivating memberships.
 *
 * Authorization is checked before every operation. Persistence is delegated
 * to the Project module's membership repository.
 */
final readonly class ProjectMembershipManagementService
{
    /**
     * Creates the membership management service.
     *
     * @param ProjectRepositoryInterface $projectRepository
     *        Repository used to verify project existence.
     * @param ProjectMemberRepositoryInterface $memberRepository
     *        Repository used to manage membership records.
     * @param ProjectAccessAuthorizationService $authorizationService
     *        Central project authorization service.
     * @param ProjectMemberReferenceValidatorInterface $userValidator
     *        Contract for validating target user accounts.
     */
    public function __construct(private ProjectRepositoryInterface $projectRepository, private ProjectMemberRepositoryInterface $memberRepository, private ProjectAccessAuthorizationService $authorizationService, private ProjectMemberReferenceValidatorInterface $userValidator,) {
    }

    /**
     * Adds a user to a project.
     *
     * An existing revoked membership is reactivated and assigned the requested
     * role instead of creating a duplicate record.
     *
     * @param string $projectId Project UUID.
     * @param string $actorId UUID of the user performing the operation.
     * @param string $userId UUID of the user being added.
     * @param ProjectMemberRole $role Role assigned to the new member.
     *
     * @return ProjectMember The created or reactivated membership.
     *
     * @throws DomainException If authorization, user validation, or membership
     *                         rules reject the operation.
     */
    public function addMember(string $projectId, string $actorId, string $userId, ProjectMemberRole $role,): ProjectMember {
        $this->authorizationService->assertCanManageMembers($projectId, $actorId,);

        $normalizedUserId = $this->normalizeUuid($userId);

        $this->userValidator->assertEligibleForProjectMembership($normalizedUserId,);

        $project = $this->projectRepository->findById($projectId);

        if ($project === null) {
            throw new DomainException('The requested project does not exist.');
        }

        $existingMembership = $this->memberRepository->findByProjectAndUser($projectId, $normalizedUserId,);

        if ($existingMembership !== null) {
            if ($existingMembership->isActive()) {
                throw new DomainException('This user is already an active project member.');
            }

            $existingMembership->reactivate();
            $existingMembership->changeRole($role);

            $this->memberRepository->save($existingMembership);

            return $existingMembership;
        }

        $membership = new ProjectMember($project, $normalizedUserId, $role,);

        $this->memberRepository->save($membership);

        return $membership;
    }

    /**
     * Changes an existing member's role.
     *
     * @param string $projectId Project UUID.
     * @param string $actorId UUID of the user performing the operation.
     * @param string $membershipId Membership UUID.
     * @param ProjectMemberRole $role New role.
     *
     * @throws DomainException If the membership is missing or the operation
     *                         is unauthorized.
     */
    public function changeMemberRole(string $projectId, string $actorId, string $membershipId, ProjectMemberRole $role,): void {
        $this->authorizationService->assertCanManageMembers($projectId, $actorId,);

        $membership = $this->getMembershipForProject($projectId, $membershipId,);

        $membership->changeRole($role);

        $this->memberRepository->save($membership);
    }

    /**
     * Revokes a member's access to a project.
     *
     * @param string $projectId Project UUID.
     * @param string $actorId UUID of the user performing the operation.
     * @param string $membershipId Membership UUID.
     *
     * @throws DomainException If the membership is missing or the operation
     *                         is unauthorized.
     */
    public function revokeMember(string $projectId, string $actorId, string $membershipId,): void {
        $this->authorizationService->assertCanManageMembers($projectId, $actorId,);

        $membership = $this->getMembershipForProject($projectId, $membershipId,);

        $membership->revoke();

        $this->memberRepository->save($membership);
    }

    /**
     * Reactivates a revoked membership.
     *
     * The user account is revalidated before access is restored.
     *
     * @param string $projectId Project UUID.
     * @param string $actorId UUID of the user performing the operation.
     * @param string $membershipId Membership UUID.
     *
     * @throws DomainException If the membership is missing, the account is
     *                         ineligible, or authorization is denied.
     */
    public function reactivateMember(string $projectId, string $actorId, string $membershipId,): void {
        $this->authorizationService->assertCanManageMembers($projectId, $actorId,);

        $membership = $this->getMembershipForProject($projectId, $membershipId,);

        $this->userValidator->assertEligibleForProjectMembership($membership->getUserId(),);

        $membership->reactivate();

        $this->memberRepository->save($membership);
    }

    /**
     * Returns the memberships belonging to a project.
     *
     * The caller must have permission to view the project.
     *
     * @param string $projectId Project UUID.
     * @param string $actorId UUID of the requesting user.
     *
     * @return list<ProjectMember>
     *
     * @throws DomainException If access is denied.
     */
    public function listMembers(string $projectId, string $actorId,): array {
        $this->authorizationService->assertCanView($projectId, $actorId,);

        return $this->memberRepository->findByProject($projectId);
    }

    /**
     * Retrieves a membership and ensures it belongs to the requested project.
     *
     * @throws DomainException If the membership is missing or belongs to
     *                         another project.
     */
    private function getMembershipForProject(string $projectId, string $membershipId,): ProjectMember {
        $membership = $this->memberRepository->findById($membershipId);

        if ($membership === null || $membership->getProjectId() !== $projectId) {
            throw new DomainException('The requested project membership does not exist.');
        }

        return $membership;
    }

    /**
     * Normalizes and validates a UUID.
     *
     * @throws DomainException If the supplied identifier is invalid.
     */
    private function normalizeUuid(string $id): string
    {
        $normalized = strtolower(trim($id));

        if (!Uuid::isValid($normalized)) {
            throw new DomainException('The supplied user identifier is invalid.');
        }

        return $normalized;
    }
}
