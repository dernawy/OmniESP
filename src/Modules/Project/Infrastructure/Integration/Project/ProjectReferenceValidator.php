<?php

declare(strict_types=1);

namespace App\Modules\Project\Infrastructure\Integration\Project;

use App\Modules\Project\Domain\Repository\ProjectRepositoryInterface;
use DomainException;

use App\Modules\ProjectConfiguration\Application\Contract\ProjectReferenceValidatorInterface as ProjectConfigurationApplicationContract;

/**
 * Validates project references for other modules.
 */
final readonly class ProjectReferenceValidator implements ProjectConfigurationApplicationContract
{
    public function __construct(
        private ProjectRepositoryInterface $projectRepository,
    ) {
    }

    /**
     * Ensures that a project exists.
     *
     * @throws DomainException When the project does not exist.
     */
    public function assertExists(string $projectId): void
    {
        if ($this->projectRepository->findById($projectId) === null) {
            throw new DomainException(
                sprintf('Project "%s" does not exist.', $projectId)
            );
        }
    }
}
