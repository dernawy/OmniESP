<?php

declare(strict_types=1);

namespace App\Modules\Project\Application\Service;

use App\Modules\Project\Application\Contract\ProjectConfigurationSnapshotProviderInterface;
use App\Modules\Project\Application\Contract\ProjectTransactionInterface;
use App\Modules\Project\Application\Contract\ProjectTypeReferenceValidatorInterface;
use App\Modules\Project\Application\DTO\ProjectPublicationResult;
use App\Modules\Project\Application\Contract\ProjectConfigurationPublicationGuardInterface;
use App\Modules\Project\Domain\Entity\Project;
use App\Modules\Project\Domain\Entity\ProjectRevision;
use App\Modules\Project\Domain\Exception\ProjectDomainException;
use App\Modules\Project\Domain\Repository\ProjectRepositoryInterface;
use App\Modules\Project\Domain\Repository\ProjectRevisionChangeRepositoryInterface;
use App\Modules\Project\Domain\Repository\ProjectRevisionRepositoryInterface;
use App\Modules\Project\Domain\ValueObject\ProjectRevisionSnapshot;

/**
 * Coordinates transactional publication of project working drafts.
 */
final readonly class ProjectPublicationService
{
    public function __construct(private readonly ProjectConfigurationPublicationGuardInterface $configurationPublicationGuard,private ProjectRepositoryInterface $projectRepository, private ProjectRevisionRepositoryInterface $revisionRepository, private ProjectRevisionChangeRepositoryInterface $changeRepository, private ProjectConfigurationSnapshotProviderInterface $configurationSnapshotProvider, private ProjectTypeReferenceValidatorInterface $typeValidator, private ProjectRevisionChangeFactory $changeFactory, private ProjectTransactionInterface $transaction) {
    }

    /**
     * Publishes the current project draft as a new immutable revision.
     *
     * @param string $projectId Project UUID.
     * @param string $authorId User UUID performing publication.
     */
    public function publish(string $projectId, string $authorId): ProjectPublicationResult {

        return $this->transaction->transactional(function () use ($projectId, $authorId): ProjectPublicationResult {

            $project = $this->projectRepository->findById($projectId);

            if ($project === null) {
                throw new ProjectDomainException('The requested project does not exist.');
            }

            $draft = $project->getCurrentDraft();

            if ($draft === null) {
                throw new ProjectDomainException('The project does not have a working draft to publish.');
            }

            $draft->assertEditable();

            $this->typeValidator->assertSelectable($draft->getTypeCode()->value());

            $this->configurationPublicationGuard->assertReadyForPublication($projectId);

            $configurationSnapshot = $this->configurationSnapshotProvider->createSnapshot($projectId);

            $snapshot = ProjectRevisionSnapshot::fromDraft($draft, $configurationSnapshot);

            $revisionNumber = $this->revisionRepository->getNextRevisionNumber($projectId);

            if ($revisionNumber !== $project->getRevisionNumber() + 1) {
                throw new ProjectDomainException('The revision repository and project aggregate are inconsistent.');
            }

            $previousRevision = $project->getCurrentRevisionId() !== null ? $this->revisionRepository->findById($project->getCurrentRevisionId()) : null;

            if ($project->getCurrentRevisionId() !== null && $previousRevision === null) {
                throw new ProjectDomainException('The current project revision could not be found.');
            }

            $revision = ProjectRevision::publish($project->getId(), $revisionNumber, $project->getCurrentRevisionId(), $authorId, $snapshot);

            $changes = $this->changeFactory->createChanges($revision, $previousRevision?->getSnapshot(), $snapshot, $authorId);

            $project->publishDraft($revision);

            $this->revisionRepository->save($revision);
            $this->changeRepository->saveMany($changes);
            $this->projectRepository->save($project);

            return new ProjectPublicationResult($revision, count($changes));
        });
    }
}
