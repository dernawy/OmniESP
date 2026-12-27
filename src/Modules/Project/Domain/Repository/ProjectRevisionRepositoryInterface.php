<?php

declare(strict_types=1);

namespace App\Modules\Project\Domain\Repository;

use App\Modules\Project\Domain\Entity\ProjectRevision;

/**
 * Defines persistence operations for immutable project revisions.
 */
interface ProjectRevisionRepositoryInterface
{
    /**
     * Finds a revision by its UUID.
     */
    public function findById(string $id): ?ProjectRevision;

    /**
     * Finds a revision by project and sequential revision number.
     */
    public function findByProjectAndNumber(string $projectId, int $revisionNumber): ?ProjectRevision;

    /**
     * Finds the latest published revision of a project.
     */
    public function findLatestByProject(string $projectId): ?ProjectRevision;

    /**
     * Returns revisions ordered by descending revision number.
     *
     * @return list<ProjectRevision>
     */
    public function findByProject(string $projectId, int $limit = 50, int $offset = 0): array;

    /**
     * Returns the next revision number for a project.
     *
     * This is a convenience query only. Database uniqueness constraints
     * and transaction isolation must protect concurrent publication.
     */
    public function getNextRevisionNumber(string $projectId): int;

    /**
     * Persists an immutable revision.
     */
    public function save(ProjectRevision $revision): void;
}
