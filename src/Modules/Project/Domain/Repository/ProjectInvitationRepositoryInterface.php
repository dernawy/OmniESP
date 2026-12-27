<?php

declare(strict_types=1);

namespace App\Modules\Project\Domain\Repository;

use App\Modules\Project\Domain\Entity\ProjectInvitation;

interface ProjectInvitationRepositoryInterface
{
    public function findById(string $id): ?ProjectInvitation;

    public function findByTokenHash(string $tokenHash): ?ProjectInvitation;

    /**
     * Finds an invitation by its token hash while locking its database row.
     *
     * This method must be called inside an active database transaction.
     * The lock prevents two concurrent requests from accepting the same
     * invitation.
     *
     * @param string $tokenHash SHA-256 hash of the invitation token.
     */
    public function findByTokenHashForUpdate(string $tokenHash): ?ProjectInvitation;

    public function findPendingByProjectAndEmail(string $projectId, string $email): ?ProjectInvitation;

    /**
     * @return list<ProjectInvitation>
     */
    public function findByProject(string $projectId): array;

    public function save(ProjectInvitation $invitation): void;
}
