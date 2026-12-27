<?php

declare(strict_types=1);

namespace App\Tests\Modules\Project\Application\Service;

use App\Modules\Project\Application\Service\ProjectRevisionQueryService;
use App\Modules\Project\Domain\Entity\Project;
use App\Modules\Project\Domain\Entity\ProjectRevision;
use App\Modules\Project\Domain\Entity\ProjectRevisionChange;
use App\Modules\Project\Domain\Exception\ProjectDomainException;
use App\Modules\Project\Domain\Repository\ProjectRepositoryInterface;
use App\Modules\Project\Domain\Repository\ProjectRevisionChangeRepositoryInterface;
use App\Modules\Project\Domain\Repository\ProjectRevisionRepositoryInterface;
use App\Modules\Project\Domain\ValueObject\ProjectDescription;
use App\Modules\Project\Domain\ValueObject\ProjectMetadata;
use App\Modules\Project\Domain\ValueObject\ProjectName;
use App\Modules\Project\Domain\ValueObject\ProjectRevisionSnapshot;
use App\Modules\Project\Domain\ValueObject\ProjectTypeCode;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class ProjectRevisionQueryServiceTest extends TestCase
{
    /**
     * Verifies retrieval of a specific revision belonging to a project.
     */
    public function testItReturnsARevisionByProjectAndRevisionNumber(): void
    {
        $project = $this->createProject();
        $revision = $this->createRevision($project->getId(), 1);

        $dependencies = $this->createService();

        $dependencies['projectRepository']->expects(self::once())->method('findById')->with($project->getId())->willReturn($project);

        $dependencies['revisionRepository']->expects(self::once())->method('findByProjectAndNumber')->with($project->getId(), 1)->willReturn($revision);

        $result = $dependencies['service']->getRevision($project->getId(), 1);

        self::assertSame($revision, $result);
    }

    /**
     * Verifies that requesting a revision for a missing project is rejected.
     */
    public function testItRejectsRevisionRetrievalForAMissingProject(): void
    {
        $projectId = Uuid::v7()->toRfc4122();

        $dependencies = $this->createService();

        $dependencies['projectRepository']->expects(self::once())->method('findById')->with($projectId)->willReturn(null);

        $dependencies['revisionRepository']->expects(self::never())->method('findByProjectAndNumber');

        $this->expectException(ProjectDomainException::class);

        $dependencies['service']->getRevision($projectId, 1);
    }

    /**
     * Verifies that requesting a nonexistent revision is rejected.
     */
    public function testItRejectsRetrievalWhenTheRevisionDoesNotExist(): void
    {
        $project = $this->createProject();

        $dependencies = $this->createService();

        $dependencies['projectRepository']->expects(self::once())->method('findById')->with($project->getId())->willReturn($project);

        $dependencies['revisionRepository']->expects(self::once())->method('findByProjectAndNumber')->with($project->getId(), 99)->willReturn(null);

        $this->expectException(ProjectDomainException::class);

        $dependencies['service']->getRevision($project->getId(), 99);
    }

    /**
     * Verifies retrieval of the latest project revision.
     */
    public function testItReturnsTheLatestRevision(): void
    {
        $project = $this->createProject();
        $revision = $this->createRevision($project->getId(), 2);

        $dependencies = $this->createService();

        $dependencies['projectRepository']->expects(self::once())->method('findById')->with($project->getId())->willReturn($project);

        $dependencies['revisionRepository']->expects(self::once())->method('findLatestByProject')->with($project->getId())->willReturn($revision);

        $result = $dependencies['service']->getLatestRevision($project->getId());

        self::assertSame($revision, $result);
    }

    /**
     * Verifies that a project without revisions returns null as its latest revision.
     */
    public function testItReturnsNullWhenTheProjectHasNoRevisions(): void
    {
        $project = $this->createProject();

        $dependencies = $this->createService();

        $dependencies['projectRepository']->expects(self::once())->method('findById')->with($project->getId())->willReturn($project);

        $dependencies['revisionRepository']->expects(self::once())->method('findLatestByProject')->with($project->getId())->willReturn(null);

        self::assertNull($dependencies['service']->getLatestRevision($project->getId()));
    }

    /**
     * Verifies that latest revision retrieval rejects a missing project.
     */
    public function testItRejectsLatestRevisionRetrievalForAMissingProject(): void
    {
        $projectId = Uuid::v7()->toRfc4122();

        $dependencies = $this->createService();

        $dependencies['projectRepository']->expects(self::once())->method('findById')->with($projectId)->willReturn(null);

        $dependencies['revisionRepository']->expects(self::never())->method('findLatestByProject');

        $this->expectException(ProjectDomainException::class);

        $dependencies['service']->getLatestRevision($projectId);
    }

    /**
     * Verifies retrieval of revision history with default pagination.
     */
    public function testItReturnsRevisionHistoryUsingDefaultPagination(): void
    {
        $project = $this->createProject();
        $revisions = [$this->createRevision($project->getId(), 2), $this->createRevision($project->getId(), 1),];

        $dependencies = $this->createService();

        $dependencies['projectRepository']->expects(self::once())->method('findById')->with($project->getId())->willReturn($project);

        $dependencies['revisionRepository']->expects(self::once())->method('findByProject')->with($project->getId(), 50, 0)->willReturn($revisions);

        self::assertSame($revisions, $dependencies['service']->getRevisionHistory($project->getId()));
    }

    /**
     * Verifies retrieval of revision history with custom pagination.
     */
    public function testItReturnsRevisionHistoryUsingCustomPagination(): void
    {
        $project = $this->createProject();
        $revisions = [$this->createRevision($project->getId(), 3)];

        $dependencies = $this->createService();

        $dependencies['projectRepository']->expects(self::once())->method('findById')->with($project->getId())->willReturn($project);

        $dependencies['revisionRepository']->expects(self::once())->method('findByProject')->with($project->getId(), 20, 10)->willReturn($revisions);

        self::assertSame($revisions, $dependencies['service']->getRevisionHistory($project->getId(), 20, 10));
    }

    /**
     * Verifies rejection of a history limit below the minimum.
     */
    public function testItRejectsRevisionHistoryWithLimitBelowMinimum(): void
    {
        $project = $this->createProject();

        $dependencies = $this->createService();

        $dependencies['projectRepository']->expects(self::once())->method('findById')->willReturn($project);

        $dependencies['revisionRepository']->expects(self::never())->method('findByProject');

        $this->expectException(ProjectDomainException::class);

        $dependencies['service']->getRevisionHistory($project->getId(), 0);
    }

    /**
     * Verifies rejection of a history limit above the maximum.
     */
    public function testItRejectsRevisionHistoryWithLimitAboveMaximum(): void
    {
        $project = $this->createProject();

        $dependencies = $this->createService();

        $dependencies['projectRepository']->expects(self::once())->method('findById')->willReturn($project);

        $dependencies['revisionRepository']->expects(self::never())->method('findByProject');

        $this->expectException(ProjectDomainException::class);

        $dependencies['service']->getRevisionHistory($project->getId(), 201);
    }

    /**
     * Verifies rejection of a negative history offset.
     */
    public function testItRejectsRevisionHistoryWithNegativeOffset(): void
    {
        $project = $this->createProject();

        $dependencies = $this->createService();

        $dependencies['projectRepository']->expects(self::once())->method('findById')->willReturn($project);

        $dependencies['revisionRepository']->expects(self::never())->method('findByProject');

        $this->expectException(ProjectDomainException::class);

        $dependencies['service']->getRevisionHistory($project->getId(), 50, -1);
    }

    /**
     * Verifies that revision history retrieval rejects a missing project.
     */
    public function testItRejectsRevisionHistoryForAMissingProject(): void
    {
        $projectId = Uuid::v7()->toRfc4122();

        $dependencies = $this->createService();

        $dependencies['projectRepository']->expects(self::once())->method('findById')->with($projectId)->willReturn(null);

        $dependencies['revisionRepository']->expects(self::never())->method('findByProject');

        $this->expectException(ProjectDomainException::class);

        $dependencies['service']->getRevisionHistory($projectId);
    }

    /**
     * Verifies retrieval of changes belonging to a specific revision.
     */
    public function testItReturnsChangesForARevision(): void
    {
        $project = $this->createProject();
        $revision = $this->createRevision($project->getId(), 1);
        $changes = [$this->createMock(ProjectRevisionChange::class), $this->createMock(ProjectRevisionChange::class),];

        $dependencies = $this->createService();

        $dependencies['projectRepository']->expects(self::once())->method('findById')->with($project->getId())->willReturn($project);

        $dependencies['revisionRepository']->expects(self::once())->method('findByProjectAndNumber')->with($project->getId(), 1)->willReturn($revision);

        $dependencies['changeRepository']->expects(self::once())->method('findByRevisionId')->with($revision->getId())->willReturn($changes);

        self::assertSame($changes, $dependencies['service']->getRevisionChanges($project->getId(), 1));
    }

    /**
     * Verifies that changes cannot be retrieved for a nonexistent revision.
     */
    public function testItRejectsChangeRetrievalForANonexistentRevision(): void
    {
        $project = $this->createProject();

        $dependencies = $this->createService();

        $dependencies['projectRepository']->expects(self::once())->method('findById')->with($project->getId())->willReturn($project);

        $dependencies['revisionRepository']->expects(self::once())->method('findByProjectAndNumber')->with($project->getId(), 99)->willReturn(null);

        $dependencies['changeRepository']->expects(self::never())->method('findByRevisionId');

        $this->expectException(ProjectDomainException::class);

        $dependencies['service']->getRevisionChanges($project->getId(), 99);
    }

    /**
     * Creates the query service with mocked repositories.
     *
     * @return array{
     *     service: ProjectRevisionQueryService,
     *     projectRepository: ProjectRepositoryInterface&MockObject,
     *     revisionRepository: ProjectRevisionRepositoryInterface&MockObject,
     *     changeRepository: ProjectRevisionChangeRepositoryInterface&MockObject
     * }
     */
    private function createService(): array
    {
        $projectRepository = $this->createMock(ProjectRepositoryInterface::class);
        $revisionRepository = $this->createMock(ProjectRevisionRepositoryInterface::class);
        $changeRepository = $this->createMock(ProjectRevisionChangeRepositoryInterface::class);

        return [
            'service' => new ProjectRevisionQueryService($projectRepository, $revisionRepository, $changeRepository),
            'projectRepository' => $projectRepository,
            'revisionRepository' => $revisionRepository,
            'changeRepository' => $changeRepository,
        ];
    }

    /**
     * Creates a project for query-service tests.
     */
    private function createProject(): Project
    {
        return Project::create(
            Uuid::v7()->toRfc4122(),
            new ProjectName('Revision Query Test Project'),
            new ProjectDescription('Revision query test description'),
            new ProjectTypeCode('internet-radio'),
            new ProjectMetadata(['platform' => 'esp32',])
        );
    }

    /**
     * Creates a valid project revision for query-service tests.
     */
    private function createRevision(string $projectId, int $revisionNumber): ProjectRevision
    {
        $previousRevisionId = $revisionNumber > 1 ? Uuid::v7()->toRfc4122() : null;

        return ProjectRevision::publish(
            $projectId,
            $revisionNumber,
            $previousRevisionId,
            Uuid::v7()->toRfc4122(),
            new ProjectRevisionSnapshot([
                'schema_version' => 1,
                'project' => [
                    'name' => 'Revision Query Test Project',
                    'description' => 'Revision query test description',
                    'type_code' => 'internet-radio',
                    'metadata' => [
                        'platform' => 'esp32',
                    ],
                ],
                'structure' => [],
                'configuration' => [],
            ])
        );
    }
}
