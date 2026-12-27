<?php

declare(strict_types=1);

namespace App\Modules\Project\Application\Service;

use App\Modules\Project\Domain\Entity\ProjectRevision;
use App\Modules\Project\Domain\Entity\ProjectRevisionChange;
use App\Modules\Project\Domain\Exception\ProjectDomainException;
use App\Modules\Project\Domain\Repository\ProjectRepositoryInterface;
use App\Modules\Project\Domain\Repository\ProjectRevisionChangeRepositoryInterface;
use App\Modules\Project\Domain\Repository\ProjectRevisionRepositoryInterface;

/**
 * Provides read-only access to project revision history.
 */
final readonly class ProjectRevisionQueryService
{
    public function __construct(private ProjectRepositoryInterface $projectRepository, private ProjectRevisionRepositoryInterface $revisionRepository, private ProjectRevisionChangeRepositoryInterface $changeRepository) {
    }

    /**
     * Returns a specific revision belonging to a project.
     */
    public function getRevision(string $projectId, int $revisionNumber): ProjectRevision {

        $this->assertProjectExists($projectId);

        $revision = $this->revisionRepository->findByProjectAndNumber($projectId, $revisionNumber);

        if ($revision === null) {
            throw new ProjectDomainException('The requested project revision does not exist.');
        }

        return $revision;
    }

    /**
     * Returns the latest revision of a project.
     */
    public function getLatestRevision(string $projectId): ?ProjectRevision
    {
        $this->assertProjectExists($projectId);

        return $this->revisionRepository->findLatestByProject($projectId);
    }

    /**
     * Returns the revision history of a project.
     *
     * @return list<ProjectRevision>
     */
    public function getRevisionHistory(string $projectId, int $limit = 50, int $offset = 0): array {

        $this->assertProjectExists($projectId);

        if ($limit < 1 || $limit > 200 || $offset < 0) {
            throw new ProjectDomainException('Revision history pagination parameters are invalid.');
        }

        return $this->revisionRepository->findByProject($projectId, $limit, $offset);
    }

    /**
     * Returns the change records belonging to a project revision.
     *
     * @return list<ProjectRevisionChange>
     */
    public function getRevisionChanges(string $projectId, int $revisionNumber): array {

        $revision = $this->getRevision($projectId, $revisionNumber);

        return $this->changeRepository->findByRevisionId($revision->getId());
    }

    /**
     * Ensures that the requested project exists.
     */
    private function assertProjectExists(string $projectId): void
    {
        if ($this->projectRepository->findById($projectId) === null) {
            throw new ProjectDomainException('The requested project does not exist.');
        }
    }
}
