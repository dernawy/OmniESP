<?php

declare(strict_types=1);

namespace App\Modules\Project\Application\Service;

use App\Modules\Project\Application\Contract\ProjectTransactionInterface;
use App\Modules\Project\Domain\Entity\Project;
use App\Modules\Project\Domain\Exception\ProjectDomainException;
use App\Modules\Project\Domain\Repository\ProjectRepositoryInterface;

/**
 * Coordinates project lifecycle transitions.
 */
final readonly class ProjectLifecycleService
{
    public function __construct(private ProjectRepositoryInterface $projectRepository, private ProjectTransactionInterface $transaction) {
    }

    /**
     * Activates a project after its initial revision has been published.
     */
    public function activate(string $projectId): void
    {
        $this->transaction->transactional(function () use ($projectId): void {

                $project = $this->getProject($projectId);

                if ($project->getRevisionNumber() < 1) {
                    throw new ProjectDomainException('A project must have an initial published revision before activation.');
                }

                $project->activate();

                $this->projectRepository->save($project);
            }
        );
    }

    /**
     * Archives a project without changing its devices.
     */
    public function archive(string $projectId): void
    {
        $this->transaction->transactional(function () use ($projectId): void {

                $project = $this->getProject($projectId);

                $project->archive();

                $this->projectRepository->save($project);
            }
        );
    }

    /**
     * Loads a project or throws when it does not exist.
     */
    private function getProject(string $projectId): Project
    {
        $project = $this->projectRepository->findById($projectId);

        if ($project === null) {
            throw new ProjectDomainException('The requested project does not exist.');
        }

        return $project;
    }
}
