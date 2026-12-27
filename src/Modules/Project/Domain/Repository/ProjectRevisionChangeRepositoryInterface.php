<?php

declare(strict_types=1);

namespace App\Modules\Project\Domain\Repository;

use App\Modules\Project\Domain\Entity\ProjectRevisionChange;

/**
 * Defines read and persistence operations for revision change records.
 */
interface ProjectRevisionChangeRepositoryInterface
{
    /**
     * Returns all changes belonging to a revision.
     *
     * @return list<ProjectRevisionChange>
     */
    public function findByRevisionId(string $revisionId): array;

    /**
     * Persists an immutable revision change.
     */
    public function save(ProjectRevisionChange $change): void;

    /**
     * Persists multiple change records.
     *
     * @param list<ProjectRevisionChange> $changes
     */
    public function saveMany(array $changes): void;
}
