<?php

declare(strict_types=1);

namespace App\Modules\Project\Domain\Repository;

use App\Modules\Project\Domain\Entity\Project;

/**
 * Defines persistence operations for the Project aggregate.
 */
interface ProjectRepositoryInterface
{
    /**
     * Finds a project by its UUID.
     */
    public function findById(string $id): ?Project;

    public function findByIdForUpdate(string $id): ?Project;

    public function countByOwnerId(string $ownerId): int;

    /**
     * Finds all projects owned by a user.
     *
     * @return list<Project>
     */
    public function findByOwnerId(string $ownerId): array;

    /**
     * Returns projects ordered by most recently updated.
     *
     * Intended for administrative listings. Results must be bounded by
     * the supplied limit and offset.
     *
     * @return list<Project>
     */
    public function findAllOrderedByUpdatedAt(int $limit = 50, int $offset = 0): array;

    /**
     * Persists a project and its currently associated draft.
     *
     * Implementations must preserve aggregate consistency.
     */
    public function save(Project $project): void;

    /**
     * Removes a project.
     *
     * Project deletion policy and revision retention must be enforced
     * by the application workflow before this operation is used.
     */
    public function remove(Project $project): void;
}
