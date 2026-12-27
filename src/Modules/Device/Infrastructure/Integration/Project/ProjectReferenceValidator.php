<?php

declare(strict_types=1);

namespace App\Modules\Device\Infrastructure\Integration\Project;

use App\Modules\Device\Application\Contract\ProjectReferenceValidatorInterface;
use App\Modules\Project\Domain\Repository\ProjectRepositoryInterface;
use DomainException;

/**
 * Validates project references using the Project module.
 */
final readonly class ProjectReferenceValidator implements ProjectReferenceValidatorInterface
{
    public function __construct(private ProjectRepositoryInterface $projectRepository,) {
    }

    /**
     * Ensures that the referenced project exists.
     *
     * @throws DomainException When the project does not exist.
     */
    public function assertExists(string $projectId): void
    {
        $project = $this->projectRepository->findById($projectId);

        if ($project === null) {
            throw new DomainException(sprintf('Project "%s" does not exist.', $projectId));
        }
    }

    public function lockExistingProject(string $projectId): void
    {
        if ($this->projectRepository->findByIdForUpdate($projectId) === null) {
            throw new DomainException(sprintf('Project "%s" does not exist.', $projectId));
        }
    }
}
