<?php

declare(strict_types=1);

namespace App\Tests\Modules\Project\Application\Service;

use App\Modules\Project\Application\Contract\ProjectConfigurationPublicationGuardInterface;
use App\Modules\Project\Application\Contract\ProjectConfigurationSnapshotProviderInterface;
use App\Modules\Project\Application\Contract\ProjectTransactionInterface;
use App\Modules\Project\Application\Contract\ProjectTypeReferenceValidatorInterface;
use App\Modules\Project\Application\DTO\ProjectPublicationResult;
use App\Modules\Project\Application\Service\ProjectPublicationService;
use App\Modules\Project\Application\Service\ProjectRevisionChangeFactory;
use App\Modules\Project\Domain\Entity\Project;
use App\Modules\Project\Domain\Entity\ProjectRevision;
use App\Modules\Project\Domain\Enum\ProjectDraftStatus;
use App\Modules\Project\Domain\Exception\ProjectDomainException;
use App\Modules\Project\Domain\Repository\ProjectRepositoryInterface;
use App\Modules\Project\Domain\Repository\ProjectRevisionChangeRepositoryInterface;
use App\Modules\Project\Domain\Repository\ProjectRevisionRepositoryInterface;
use App\Modules\Project\Domain\ValueObject\ProjectDescription;
use App\Modules\Project\Domain\ValueObject\ProjectMetadata;
use App\Modules\Project\Domain\ValueObject\ProjectName;
use App\Modules\Project\Domain\ValueObject\ProjectRevisionSnapshot;
use App\Modules\Project\Domain\ValueObject\ProjectTypeCode;
use DomainException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class ProjectPublicationServiceTest extends TestCase
{
    /**
     * Creates the publication service and mocked dependencies.
     *
     * @return array{
     *     service: ProjectPublicationService,
     *     guard: ProjectConfigurationPublicationGuardInterface&MockObject,
     *     projectRepository: ProjectRepositoryInterface&MockObject,
     *     revisionRepository: ProjectRevisionRepositoryInterface&MockObject,
     *     changeRepository: ProjectRevisionChangeRepositoryInterface&MockObject,
     *     snapshotProvider: ProjectConfigurationSnapshotProviderInterface&MockObject,
     *     typeValidator: ProjectTypeReferenceValidatorInterface&MockObject,
     *     transaction: ProjectTransactionInterface&MockObject
     * }
     */
    private function createService(): array
    {
        $guard = $this->createMock(ProjectConfigurationPublicationGuardInterface::class);
        $projectRepository = $this->createMock(ProjectRepositoryInterface::class);
        $revisionRepository = $this->createMock(ProjectRevisionRepositoryInterface::class);
        $changeRepository = $this->createMock(ProjectRevisionChangeRepositoryInterface::class);
        $snapshotProvider = $this->createMock(ProjectConfigurationSnapshotProviderInterface::class);
        $typeValidator = $this->createMock(ProjectTypeReferenceValidatorInterface::class);
        $transaction = $this->createMock(ProjectTransactionInterface::class);

        $transaction->method('transactional')->willReturnCallback(static fn (callable $operation): mixed => $operation());

        return [
            'service' => new ProjectPublicationService($guard, $projectRepository, $revisionRepository, $changeRepository, $snapshotProvider, $typeValidator, new ProjectRevisionChangeFactory(), $transaction),
            'guard' => $guard,
            'projectRepository' => $projectRepository,
            'revisionRepository' => $revisionRepository,
            'changeRepository' => $changeRepository,
            'snapshotProvider' => $snapshotProvider,
            'typeValidator' => $typeValidator,
            'transaction' => $transaction,
        ];
    }

    /**
     * Creates an active project with an editable working draft.
     */
    private function createProjectWithDraft(): Project
    {
        $project = Project::create(Uuid::v7()->toRfc4122(), new ProjectName('Internet Radio'), new ProjectDescription('Initial description'), new ProjectTypeCode('internet-radio'), new ProjectMetadata(['platform' => 'esp32']));

        $project->getCurrentDraft()->discard();
        $project->activate();
        $project->startDraft();

        return $project;
    }

    public function testItPublishesTheInitialProjectRevision(): void
    {
        $dependencies = $this->createService();
        $project = $this->createProjectWithDraft();
        $authorId = Uuid::v7()->toRfc4122();

        $configurationSnapshot = ['features' => [['code' => 'internet-radio'],],];

        $dependencies['projectRepository']->expects(self::once())->method('findById')->with($project->getId())->willReturn($project);

        $dependencies['typeValidator']->expects(self::once())->method('assertSelectable')->with('internet-radio');

        $dependencies['guard']->expects(self::once())->method('assertReadyForPublication')->with($project->getId());

        $dependencies['snapshotProvider']->expects(self::once())->method('createSnapshot')->with($project->getId())->willReturn($configurationSnapshot);

        $dependencies['revisionRepository']->expects(self::once())->method('getNextRevisionNumber')->with($project->getId())->willReturn(1);

        $dependencies['revisionRepository']->expects(self::once())->method('save')->with(self::callback(static fn (ProjectRevision $revision): bool => $revision->getRevisionNumber() === 1 && $revision->getPreviousRevisionId() === null && $revision->getAuthorId() === $authorId));

        $dependencies['changeRepository']->expects(self::once())->method('saveMany')->with(self::callback(static fn (array $changes): bool => count($changes) === 1 && $changes[0]->getPath() === '/project'));

        $dependencies['projectRepository']->expects(self::once())->method('save')->with($project);

        $result = $dependencies['service']->publish($project->getId(), $authorId);

        self::assertInstanceOf(ProjectPublicationResult::class, $result);
        self::assertSame(1, $result->getRevision()->getRevisionNumber());
        self::assertSame(1, $result->getChangeCount());
        self::assertSame(1, $project->getRevisionNumber());
        self::assertNotNull($project->getCurrentDraft());
        self::assertSame(ProjectDraftStatus::DISCARDED, $project->getCurrentDraft()->getStatus());
        self::assertSame($result->getRevision()->getId(), $project->getCurrentRevisionId());
    }

    public function testItRejectsPublicationWhenTheProjectDoesNotExist(): void
    {
        $dependencies = $this->createService();

        $dependencies['projectRepository']->expects(self::once())->method('findById')->with('missing-project')->willReturn(null);

        $dependencies['typeValidator']->expects(self::never())->method('assertSelectable');

        $dependencies['guard']->expects(self::never())->method('assertReadyForPublication');

        $dependencies['revisionRepository']->expects(self::never())->method('save');

        $this->expectException(ProjectDomainException::class);

        $dependencies['service']->publish('missing-project', Uuid::v7()->toRfc4122());
    }

    public function testItRejectsPublicationWhenThereIsNoWorkingDraft(): void
    {
        $dependencies = $this->createService();

        $project = Project::create(Uuid::v7()->toRfc4122(), new ProjectName('Test Project'), new ProjectDescription(null), new ProjectTypeCode('internet-radio'), new ProjectMetadata());

        $project->getCurrentDraft()->discard();

        $dependencies['projectRepository']->expects(self::once())->method('findById')->willReturn($project);

        $dependencies['typeValidator']->expects(self::never())->method('assertSelectable');

        $dependencies['guard']->expects(self::never())->method('assertReadyForPublication');

        $this->expectException(ProjectDomainException::class);

        $dependencies['service']->publish($project->getId(), Uuid::v7()->toRfc4122());
    }

    public function testItRejectsPublicationWhenTheProjectTypeIsNotSelectable(): void
    {
        $dependencies = $this->createService();
        $project = $this->createProjectWithDraft();

        $dependencies['projectRepository']->expects(self::once())->method('findById')->willReturn($project);

        $dependencies['typeValidator']->expects(self::once())->method('assertSelectable')->with('internet-radio')->willThrowException(new DomainException('Project type is unavailable.'));

        $dependencies['guard']->expects(self::never())->method('assertReadyForPublication');

        $dependencies['snapshotProvider']->expects(self::never())->method('createSnapshot');

        $this->expectException(DomainException::class);

        $dependencies['service']->publish($project->getId(), Uuid::v7()->toRfc4122());
    }

    public function testItRejectsInconsistentRevisionNumbers(): void
    {
        $dependencies = $this->createService();
        $project = $this->createProjectWithDraft();

        $dependencies['projectRepository']->expects(self::once())->method('findById')->willReturn($project);

        $dependencies['typeValidator']->expects(self::once())->method('assertSelectable');

        $dependencies['guard']->expects(self::once())->method('assertReadyForPublication');

        $dependencies['snapshotProvider']->expects(self::once())->method('createSnapshot')->willReturn([]);

        $dependencies['revisionRepository']->expects(self::once())->method('getNextRevisionNumber')->willReturn(3);

        $dependencies['revisionRepository']->expects(self::never())->method('save');

        $dependencies['changeRepository']->expects(self::never())->method('saveMany');

        $this->expectException(ProjectDomainException::class);

        $dependencies['service']->publish($project->getId(), Uuid::v7()->toRfc4122());
    }

    public function testItRejectsPublicationWhenThePreviousRevisionCannotBeFound(): void
    {
        $project = $this->createProjectWithDraft();

        $previousRevisionId = $this->publishInitialRevision($project);

        // Publishing the initial revision discards its draft.
        // Start a new draft so the next publication can proceed.
        $project->startDraft();

        $dependencies = $this->createService();

        $dependencies['projectRepository']->expects(self::once())->method('findById')->willReturn($project);

        $dependencies['typeValidator']->expects(self::once())->method('assertSelectable');

        $dependencies['guard']->expects(self::once())->method('assertReadyForPublication');

        $dependencies['snapshotProvider']->expects(self::once())->method('createSnapshot')->willReturn([]);

        $dependencies['revisionRepository']->expects(self::once())->method('getNextRevisionNumber')->willReturn(2);

        $dependencies['revisionRepository']->expects(self::once())->method('findById')->with($previousRevisionId)->willReturn(null);

        $dependencies['revisionRepository']->expects(self::never())->method('save');

        $this->expectException(ProjectDomainException::class);

        $dependencies['service']->publish($project->getId(), Uuid::v7()->toRfc4122());
    }

    public function testItRejectsPublicationWhenTheConfigurationGuardFails(): void
    {
        $dependencies = $this->createService();
        $project = $this->createProjectWithDraft();

        $dependencies['projectRepository']->expects(self::once())->method('findById')->willReturn($project);

        $dependencies['typeValidator']->expects(self::once())->method('assertSelectable');

        $dependencies['guard']->expects(self::once())->method('assertReadyForPublication')->willThrowException(new DomainException('Configuration is not ready.'));

        $dependencies['snapshotProvider']->expects(self::never())->method('createSnapshot');

        $dependencies['revisionRepository']->expects(self::never())->method('save');

        $this->expectException(DomainException::class);

        $dependencies['service']->publish($project->getId(), Uuid::v7()->toRfc4122());
    }

    /**
     * Publishes the initial draft directly to prepare a project
     * that already has a current revision.
     */
    private function publishInitialRevision(Project $project): string
    {
        $draft = $project->getCurrentDraft();

        self::assertNotNull($draft);

        $snapshot = ProjectRevisionSnapshot::fromDraft($draft);

        $revision = ProjectRevision::publish($project->getId(), 1, null, Uuid::v7()->toRfc4122(), $snapshot);

        $project->publishDraft($revision);

        return $revision->getId();
    }

    public function testItChecksConfigurationReadinessBeforeCreatingTheRevision(): void
    {
        $dependencies = $this->createService();
        $project = $this->createProjectWithDraft();
        $authorId = Uuid::v7()->toRfc4122();

        $executionOrder = [];

        $dependencies['projectRepository']
            ->expects(self::once())
            ->method('findById')
            ->with($project->getId())
            ->willReturn($project);

        $dependencies['typeValidator']
            ->expects(self::once())
            ->method('assertSelectable')
            ->with('internet-radio');

        $dependencies['guard']
            ->expects(self::once())
            ->method('assertReadyForPublication')
            ->with($project->getId())
            ->willReturnCallback(
                static function (string $projectId) use (&$executionOrder): void {
                    $executionOrder[] = 'guard';
                }
            );

        $dependencies['snapshotProvider']
            ->expects(self::once())
            ->method('createSnapshot')
            ->with($project->getId())
            ->willReturnCallback(
                static function (string $projectId) use (&$executionOrder): array {
                    $executionOrder[] = 'snapshot';

                    return [
                        'features' => [
                            ['code' => 'internet-radio'],
                        ],
                    ];
                }
            );

        $dependencies['revisionRepository']
            ->expects(self::once())
            ->method('getNextRevisionNumber')
            ->with($project->getId())
            ->willReturn(1);

        $dependencies['revisionRepository']
            ->expects(self::once())
            ->method('save')
            ->willReturnCallback(
                static function (ProjectRevision $revision) use (&$executionOrder): void {
                    $executionOrder[] = 'revision_saved';
                }
            );

        $dependencies['changeRepository']
            ->expects(self::once())
            ->method('saveMany');

        $dependencies['projectRepository']
            ->expects(self::once())
            ->method('save')
            ->with($project);

        $dependencies['service']->publish($project->getId(), $authorId);

        self::assertSame(
            ['guard', 'snapshot', 'revision_saved'],
            $executionOrder,
            'Configuration readiness must be checked before the snapshot and revision are created.'
        );
    }
}
