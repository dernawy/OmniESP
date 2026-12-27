<?php

declare(strict_types=1);

namespace App\Modules\Library\Application\Service;

use App\Modules\Library\Domain\Entity\ProjectLibrarySelection;
use App\Modules\Library\Domain\Repository\ProjectLibrarySelectionRepositoryInterface;
use App\Modules\Library\Domain\Repository\UserLibraryVersionRepositoryInterface;
use App\Modules\Project\Application\Service\ProjectAccessAuthorizationService;
use DomainException;

final readonly class ProjectLibrarySelectionService
{
    public function __construct(private ProjectAccessAuthorizationService $projectAuthorization, private UserLibraryManagementService $libraryManagement, private UserLibraryVersionRepositoryInterface $versionRepository, private ProjectLibrarySelectionRepositoryInterface $selectionRepository,) {
    }

    public function selectVersion(string $projectId, string $actorId, string $libraryId, string $versionId,): ProjectLibrarySelection {

        $this->projectAuthorization->assertCanEdit($projectId, $actorId,);

        $library = $this->libraryManagement->getOwnedLibrary($actorId, $libraryId,);

        if (!$library->isActive()) {
            throw new DomainException('An archived library cannot be selected for a project.',);
        }

        $version = $this->versionRepository->findByIdAndLibraryId($versionId, $library->getId(),);

        if ($version === null || !$version->isAvailable()) {
            throw new DomainException('Only an available version belonging to this library can be selected.',);
        }

        $selection = $this->selectionRepository->findByProjectAndLibrary($projectId, $library->getId(),);

        if ($selection === null) {
            $selection = ProjectLibrarySelection::create($projectId, $library->getId(), $version->getId(), $actorId,);
        }
        else
        {
            $selection->changeVersion($version->getId(), $actorId,);
        }

        $this->selectionRepository->save($selection);

        return $selection;
    }

    public function removeLibrary(string $projectId, string $actorId, string $libraryId,): void {

        $this->projectAuthorization->assertCanEdit($projectId, $actorId,);

        $library = $this->libraryManagement->getOwnedLibrary($actorId, $libraryId,);

        $selection = $this->selectionRepository->findByProjectAndLibrary($projectId, $library->getId(),);

        if ($selection !== null) {
            $this->selectionRepository->remove($selection);
        }
    }

    /**
     * @return list<ProjectLibrarySelection>
     */
    public function listForProject(string $projectId, string $actorId,): array {
        $this->projectAuthorization->assertCanView($projectId, $actorId,);

        return $this->selectionRepository->findByProjectId($projectId);
    }
}
