<?php

declare(strict_types=1);

namespace App\Tests\Modules\Project\Application\Service;

use App\Modules\Project\Application\Contract\ProjectTransactionInterface;
use App\Modules\Project\Application\Service\ProjectLifecycleService;
use App\Modules\Project\Domain\Entity\Project;
use App\Modules\Project\Domain\Entity\ProjectRevision;
use App\Modules\Project\Domain\Enum\ProjectDraftStatus;
use App\Modules\Project\Domain\Enum\ProjectStatus;
use App\Modules\Project\Domain\Exception\ProjectDomainException;
use App\Modules\Project\Domain\Repository\ProjectRepositoryInterface;
use App\Modules\Project\Domain\ValueObject\ProjectDescription;
use App\Modules\Project\Domain\ValueObject\ProjectMetadata;
use App\Modules\Project\Domain\ValueObject\ProjectName;
use App\Modules\Project\Domain\ValueObject\ProjectRevisionSnapshot;
use App\Modules\Project\Domain\ValueObject\ProjectTypeCode;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class ProjectLifecycleServiceTest extends TestCase
{
    /**
     * Verifies that a project with an initial published revision can be activated.
     */
    public function testItActivatesAProjectAfterItsInitialRevisionHasBeenPublished(): void
    {
        $project = $this->createProjectWithPublishedRevision();

        $dependencies = $this->createService($project);

        $dependencies['projectRepository']->expects(self::once())->method('findById')->with($project->getId())->willReturn($project);

        $dependencies['projectRepository']->expects(self::once())->method('save')->with(self::identicalTo($project));

        $dependencies['service']->activate($project->getId());

        self::assertSame(ProjectStatus::ACTIVE, $project->getStatus());
    }

    /**
     * Verifies that activation is rejected when no initial revision exists.
     */
    public function testItRejectsActivationWithoutAnInitialPublishedRevision(): void
    {
        $project = $this->createProject();

        $dependencies = $this->createService($project);

        $dependencies['projectRepository']->expects(self::once())->method('findById')->with($project->getId())->willReturn($project);

        $dependencies['projectRepository']->expects(self::never())->method('save');

        $this->expectException(ProjectDomainException::class);

        $dependencies['service']->activate($project->getId());
    }

    /**
     * Verifies that activation fails when the project does not exist.
     */
    public function testItRejectsActivationWhenTheProjectDoesNotExist(): void
    {
        $dependencies = $this->createService(null);

        $dependencies['projectRepository']->expects(self::once())->method('findById')->willReturn(null);

        $dependencies['projectRepository']->expects(self::never())->method('save');

        $this->expectException(ProjectDomainException::class);

        $dependencies['service']->activate(Uuid::v7()->toRfc4122());
    }

    /**
     * Verifies that a draft project can be archived and its draft discarded.
     */
    public function testItArchivesAProjectAndDiscardsItsCurrentDraft(): void
    {
        $project = $this->createProject();

        $dependencies = $this->createService($project);

        $dependencies['projectRepository']->expects(self::once())->method('findById')->with($project->getId())->willReturn($project);

        $dependencies['projectRepository']->expects(self::once())->method('save')->with(self::identicalTo($project));

        $dependencies['service']->archive($project->getId());

        self::assertSame(ProjectStatus::ARCHIVED, $project->getStatus());

        self::assertNotNull($project->getCurrentDraft());

        self::assertSame(ProjectDraftStatus::DISCARDED, $project->getCurrentDraft()->getStatus());
    }

    /**
     * Verifies that an active project can be archived.
     */
    public function testItArchivesAnActiveProject(): void
    {
        $project = $this->createProjectWithPublishedRevision();
        $project->activate();

        $dependencies = $this->createService($project);

        $dependencies['projectRepository']->expects(self::once())->method('findById')->with($project->getId())->willReturn($project);

        $dependencies['projectRepository']->expects(self::once())->method('save')->with(self::identicalTo($project));

        $dependencies['service']->archive($project->getId());

        self::assertSame(ProjectStatus::ARCHIVED, $project->getStatus());
    }

    /**
     * Verifies that archiving fails when the project does not exist.
     */
    public function testItRejectsArchivingWhenTheProjectDoesNotExist(): void
    {
        $dependencies = $this->createService(null);

        $dependencies['projectRepository']->expects(self::once())->method('findById')->willReturn(null);

        $dependencies['projectRepository']->expects(self::never())->method('save');

        $this->expectException(ProjectDomainException::class);

        $dependencies['service']->archive(Uuid::v7()->toRfc4122());
    }

    /**
     * Verifies that an already archived project cannot be archived again.
     */
    public function testItRejectsArchivingAnAlreadyArchivedProject(): void
    {
        $project = $this->createProject();
        $project->archive();

        $dependencies = $this->createService($project);

        $dependencies['projectRepository']->expects(self::once())->method('findById')->with($project->getId())->willReturn($project);

        $dependencies['projectRepository']->expects(self::never())->method('save');

        $this->expectException(ProjectDomainException::class);

        $dependencies['service']->archive($project->getId());
    }

    /**
     * Creates the service and its mocked dependencies.
     *
     * @return array{
     *     service: ProjectLifecycleService,
     *     projectRepository: ProjectRepositoryInterface&MockObject,
     *     transaction: ProjectTransactionInterface&MockObject
     * }
     */
    private function createService(?Project $project): array
    {
        $projectRepository = $this->createMock(ProjectRepositoryInterface::class);
        $transaction = $this->createMock(ProjectTransactionInterface::class);

        $transaction->method('transactional')->willReturnCallback(static fn (callable $operation): mixed => $operation());

        return [
            'service' => new ProjectLifecycleService($projectRepository, $transaction),
            'projectRepository' => $projectRepository,
            'transaction' => $transaction,
        ];
    }

    /**
     * Creates a new project with its initial active draft.
     */
    private function createProject(): Project
    {
        return Project::create(
            Uuid::v7()->toRfc4122(),
            new ProjectName('Lifecycle Test Project'),
            new ProjectDescription('Project lifecycle test description'),
            new ProjectTypeCode('internet-radio'),
            new ProjectMetadata(['platform' => 'esp32',])
        );
    }

    /**
     * Creates a project with its first revision already published.
     */
    private function createProjectWithPublishedRevision(): Project
    {
        $project = $this->createProject();

        $draft = $project->getCurrentDraft();

        self::assertNotNull($draft);

        $snapshot = ProjectRevisionSnapshot::fromDraft($draft);

        $revision = ProjectRevision::publish($project->getId(), 1, null, Uuid::v7()->toRfc4122(), $snapshot);

        $project->publishDraft($revision);

        return $project;
    }
}
