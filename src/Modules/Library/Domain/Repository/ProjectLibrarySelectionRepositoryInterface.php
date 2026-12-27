<?php

declare(strict_types=1);

namespace App\Modules\Library\Domain\Repository;

use App\Modules\Library\Domain\Entity\ProjectLibrarySelection;

interface ProjectLibrarySelectionRepositoryInterface
{
    public function save(ProjectLibrarySelection $selection): void;

    public function findByProjectAndLibrary(string $projectId, string $libraryId,): ?ProjectLibrarySelection;

    /**
     * @return list<ProjectLibrarySelection>
     */
    public function findByProjectId(string $projectId): array;

    public function remove(ProjectLibrarySelection $selection): void;
}
