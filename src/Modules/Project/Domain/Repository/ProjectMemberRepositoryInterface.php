<?php

declare(strict_types=1);

namespace App\Modules\Project\Domain\Repository;

use App\Modules\Project\Domain\Entity\ProjectMember;

/**
 * Defines persistence operations for project memberships.
 */
interface ProjectMemberRepositoryInterface
{
    /**
     * Finds a membership by its identifier.
     */
    public function findById(string $id): ?ProjectMember;

    /**
     * Finds a membership for a specific project and user.
     */
    public function findByProjectAndUser(string $projectId, string $userId,): ?ProjectMember;

    /**
     * Returns all memberships belonging to a project.
     *
     * @return list<ProjectMember>
     */
    public function findByProject(string $projectId): array;

    /**
     * Returns active memberships for a user.
     *
     * @return list<ProjectMember>
     */
    public function findActiveByUser(string $userId): array;

    /**
     * Persists a membership.
     */
    public function save(ProjectMember $membership): void;

    /**
     * Removes a membership record.
     *
     * Revocation should normally be preferred to deletion.
     */
    public function remove(ProjectMember $membership): void;
}
