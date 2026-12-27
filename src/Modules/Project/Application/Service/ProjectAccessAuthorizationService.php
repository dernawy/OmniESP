<?php

declare(strict_types=1);

namespace App\Modules\Project\Application\Service;

use App\Modules\Project\Domain\Entity\Project;
use App\Modules\Project\Domain\Entity\ProjectMember;
use App\Modules\Project\Domain\Enum\ProjectMemberRole;
use App\Modules\Project\Domain\Repository\ProjectMemberRepositoryInterface;
use App\Modules\Project\Domain\Repository\ProjectRepositoryInterface;
use DomainException;

/**
 * Centralizes authorization decisions for project operations.
 *
 * The project owner has full access. Other users must have an active
 * membership with a role that permits the requested operation.
 */
final readonly class ProjectAccessAuthorizationService
{
    /**
     * Creates the authorization service.
     *
     * @param ProjectRepositoryInterface $projectRepository
     *        Repository used to retrieve projects.
     * @param ProjectMemberRepositoryInterface $memberRepository
     *        Repository used to retrieve project memberships.
     */
    public function __construct(private ProjectRepositoryInterface $projectRepository, private ProjectMemberRepositoryInterface $memberRepository,) {
    }

    /**
     * Ensures that a user can view a project.
     *
     * Owners and all active members can view the project.
     *
     * @param string $projectId Project UUID.
     * @param string $userId User UUID.
     *
     * @throws DomainException If the project does not exist or access is denied.
     */
    public function assertCanView(string $projectId, string $userId): void
    {
        $project = $this->getProject($projectId);

        if ($this->isOwner($project, $userId)) {
            return;
        }

        $membership = $this->getActiveMembership($projectId, $userId);

        if (!$membership->getRole()->canView()) {
            throw new DomainException('You are not allowed to view this project.');
        }
    }

    /**
     * Ensures that a user can modify project content.
     *
     * Owners, administrators, and editors can edit project content.
     *
     * @param string $projectId Project UUID.
     * @param string $userId User UUID.
     *
     * @throws DomainException If the project does not exist or access is denied.
     */
    public function assertCanEdit(string $projectId, string $userId): void
    {
        $project = $this->getProject($projectId);

        if ($this->isOwner($project, $userId)) {
            return;
        }

        $membership = $this->getActiveMembership($projectId, $userId);

        if (!$membership->getRole()->canEdit()) {
            throw new DomainException('You are not allowed to edit this project.');
        }
    }

    /**
     * Ensures that a user can manage project memberships.
     *
     * Only the owner and project administrators can manage members.
     *
     * @param string $projectId Project UUID.
     * @param string $userId User UUID.
     *
     * @throws DomainException If the project does not exist or access is denied.
     */
    public function assertCanManageMembers(string $projectId, string $userId): void
    {
        $project = $this->getProject($projectId);

        if ($this->isOwner($project, $userId)) {
            return;
        }

        $membership = $this->getActiveMembership($projectId, $userId);

        if (!$membership->getRole()->canManageMembers()) {
            throw new DomainException('You are not allowed to manage project members.');
        }
    }

    /**
     * Ensures that a user can perform administrative project operations.
     *
     * Only the owner and project administrators are permitted.
     *
     * @param string $projectId Project UUID.
     * @param string $userId User UUID.
     *
     * @throws DomainException If the project does not exist or access is denied.
     */
    public function assertCanManageProject(string $projectId, string $userId): void
    {
        $project = $this->getProject($projectId);

        if ($this->isOwner($project, $userId)) {
            return;
        }

        $membership = $this->getActiveMembership($projectId, $userId);

        if (!$membership->getRole()->canManageProject()) {
            throw new DomainException('You are not allowed to manage this project.');
        }
    }

    /**
     * Retrieves a project or rejects the operation.
     *
     * @throws DomainException If the project does not exist.
     */
    private function getProject(string $projectId): Project
    {
        $project = $this->projectRepository->findById($projectId);

        if ($project === null) {
            throw new DomainException('The requested project does not exist.');
        }

        return $project;
    }

    /**
     * Determines whether the specified user owns the project.
     */
    private function isOwner(Project $project, string $userId): bool
    {
        return strtolower($project->getOwnerId()) === strtolower(trim($userId));
    }

    /**
     * Retrieves an active membership or rejects the operation.
     *
     * @throws DomainException If no active membership exists.
     */
    private function getActiveMembership(string $projectId, string $userId,): ProjectMember {

        $membership = $this->memberRepository->findByProjectAndUser($projectId, $userId,);

        if ($membership === null || !$membership->isActive()) {
            throw new DomainException('You do not have access to this project.');
        }

        return $membership;
    }
}
