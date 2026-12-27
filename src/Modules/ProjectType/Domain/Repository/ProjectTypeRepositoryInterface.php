<?php

declare(strict_types=1);

namespace App\Modules\ProjectType\Domain\Repository;

use App\Modules\ProjectType\Domain\Entity\ProjectType;
use App\Modules\ProjectType\Domain\ValueObject\ProjectTypeCode;

/**
 * Defines persistence operations for the project type catalog.
 */
interface ProjectTypeRepositoryInterface
{
    /**
     * Finds a project type by its identifier.
     */
    public function findById(string $id): ?ProjectType;

    /**
     * Finds a project type by its stable code.
     */
    public function findByCode(ProjectTypeCode $code): ?ProjectType;

    /**
     * Returns all project types ordered by name.
     *
     * @return list<ProjectType>
     */
    public function findAllOrdered(): array;

    /**
     * Returns all selectable project types.
     *
     * @return list<ProjectType>
     */
    public function findAllSelectable(): array;

    /**
     * Persists a project type.
     */
    public function save(ProjectType $projectType): void;

    /**
     * Removes a project type from persistence.
     */
    public function remove(ProjectType $projectType): void;
}
