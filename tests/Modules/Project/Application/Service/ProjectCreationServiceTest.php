<?php

declare(strict_types=1);

namespace App\Tests\Modules\Project\Application\Service;

use App\Modules\Project\Application\Contract\ProjectOwnerReferenceValidatorInterface;
use App\Modules\Project\Application\Contract\ProjectTransactionInterface;
use App\Modules\Project\Application\Contract\ProjectTypeReferenceValidatorInterface;
use App\Modules\Project\Application\Service\ProjectCreationService;
use App\Modules\Project\Domain\Entity\Project;
use App\Modules\Project\Domain\Enum\ProjectDraftStatus;
use App\Modules\Project\Domain\Enum\ProjectStatus;
use App\Modules\Project\Domain\Repository\ProjectRepositoryInterface;
use DomainException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class ProjectCreationServiceTest extends TestCase
{
    /**
     * Creates the service and its mocked dependencies.
     *
     * @return array{
     *     service: ProjectCreationService,
     *     repository: ProjectRepositoryInterface&MockObject,
     *     ownerValidator: ProjectOwnerReferenceValidatorInterface&MockObject,
     *     typeValidator: ProjectTypeReferenceValidatorInterface&MockObject,
     *     transaction: ProjectTransactionInterface&MockObject
     * }
     */
    private function createService(): array
    {
        $repository = $this->createMock(ProjectRepositoryInterface::class);
        $ownerValidator = $this->createMock(ProjectOwnerReferenceValidatorInterface::class);
        $typeValidator = $this->createMock(ProjectTypeReferenceValidatorInterface::class);
        $transaction = $this->createMock(ProjectTransactionInterface::class);

        $transaction->method('transactional')->willReturnCallback(static fn (callable $operation): mixed => $operation());

        return [
            'service' => new ProjectCreationService($repository, $ownerValidator, $typeValidator, $transaction),
            'repository' => $repository,
            'ownerValidator' => $ownerValidator,
            'typeValidator' => $typeValidator,
            'transaction' => $transaction,
        ];
    }

    public function testItCreatesAProjectSuccessfully(): void
    {
        $dependencies = $this->createService();

        $ownerId = Uuid::v7()->toRfc4122();

        $dependencies['ownerValidator']->expects(self::once())->method('assertCanOwnProjects')->with($ownerId);

        $dependencies['typeValidator']->expects(self::once())->method('assertSelectable')->with('internet-radio');

        $dependencies['transaction']->expects(self::once())->method('transactional');

        $dependencies['repository']
            ->expects(self::once())
            ->method('save')
            ->with(self::callback(static fn (Project $project): bool => $project->getOwnerId() === $ownerId && $project->getName()->value() === 'My ESP Project' && $project->getDescription()->value() === 'An ESP32 project.' && $project->getTypeCode()->value() === 'internet-radio' && $project->getMetadata()->toArray() === ['platform' => 'esp32']));

        $project = $dependencies['service']->create($ownerId, 'My ESP Project', 'An ESP32 project.', 'internet-radio', ['platform' => 'esp32']);

        self::assertInstanceOf(Project::class, $project);
        self::assertSame(ProjectStatus::DRAFT, $project->getStatus());
        self::assertSame(0, $project->getRevisionNumber());

        self::assertNotNull($project->getCurrentDraft());
        self::assertSame(ProjectDraftStatus::ACTIVE, $project->getCurrentDraft()->getStatus());
    }

    public function testItCreatesAProjectWithDefaultMetadata(): void
    {
        $dependencies = $this->createService();

        $ownerId = Uuid::v7()->toRfc4122();

        $dependencies['ownerValidator']->expects(self::once())->method('assertCanOwnProjects')->with($ownerId);

        $dependencies['typeValidator']->expects(self::once())->method('assertSelectable')->with('mp3-player');

        $dependencies['repository']->expects(self::once())->method('save')->with(self::callback(static fn (Project $project): bool => $project->getMetadata()->toArray() === []));

        $project = $dependencies['service']->create($ownerId, 'MP3 Player', null, 'mp3-player');

        self::assertSame([], $project->getMetadata()->toArray());
        self::assertNull($project->getDescription()->value());
    }

    public function testItEnforcesTheTwoProjectFreeLimitInsideTheTransaction(): void
    {
        $dependencies = $this->createService();
        $ownerId = Uuid::v7()->toRfc4122();
        $dependencies['ownerValidator']->method('assertCanOwnProjects');
        $dependencies['ownerValidator']->expects(self::once())->method('lockOwnerForProjectCreation')->with($ownerId);
        $dependencies['typeValidator']->method('assertSelectable');
        $dependencies['repository']->expects(self::once())->method('countByOwnerId')->with($ownerId)->willReturn(2);
        $dependencies['repository']->expects(self::never())->method('save');
        $this->expectException(DomainException::class);
        $dependencies['service']->create($ownerId, 'Third project', null, 'internet-radio');
    }

    public function testItDoesNotCreateAProjectWhenOwnerIsIneligible(): void
    {
        $dependencies = $this->createService();

        $ownerId = Uuid::v7()->toRfc4122();

        $dependencies['ownerValidator']->expects(self::once())->method('assertCanOwnProjects')->with($ownerId)->willThrowException(new DomainException('The user cannot own projects.'));

        $dependencies['typeValidator']->expects(self::never())->method('assertSelectable');

        $dependencies['repository']->expects(self::never())->method('save');

        $dependencies['transaction']->expects(self::never())->method('transactional');

        $this->expectException(DomainException::class);

        $dependencies['service']->create($ownerId, 'My ESP Project', null, 'internet-radio');
    }

    public function testItDoesNotCreateAProjectWhenTypeIsNotSelectable(): void
    {
        $dependencies = $this->createService();

        $ownerId = Uuid::v7()->toRfc4122();

        $dependencies['ownerValidator']->expects(self::once())->method('assertCanOwnProjects')->with($ownerId);

        $dependencies['typeValidator']->expects(self::once())->method('assertSelectable')->with('unsupported-type')->willThrowException(new DomainException('The project type is not selectable.'));

        $dependencies['repository']->expects(self::never())->method('save');

        $dependencies['transaction']->expects(self::never())->method('transactional');

        $this->expectException(DomainException::class);

        $dependencies['service']->create($ownerId, 'My ESP Project', null, 'unsupported-type');
    }
}
