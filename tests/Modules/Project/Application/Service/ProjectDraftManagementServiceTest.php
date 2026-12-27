<?php

declare(strict_types=1);

namespace App\Tests\Modules\Project\Application\Service;

use App\Modules\Project\Application\Contract\ProjectTransactionInterface;
use App\Modules\Project\Application\Contract\ProjectTypeReferenceValidatorInterface;
use App\Modules\Project\Application\Service\ProjectDraftManagementService;
use App\Modules\Project\Domain\Entity\Project;
use App\Modules\Project\Domain\Entity\ProjectDraft;
use App\Modules\Project\Domain\Entity\ProjectStructureNode;
use App\Modules\Project\Domain\Enum\ProjectDraftStatus;
use App\Modules\Project\Domain\Enum\ProjectStructureNodeType;
use App\Modules\Project\Domain\Exception\ProjectDomainException;
use App\Modules\Project\Domain\Repository\ProjectRepositoryInterface;
use App\Modules\Project\Domain\ValueObject\ProjectDescription;
use App\Modules\Project\Domain\ValueObject\ProjectMetadata;
use App\Modules\Project\Domain\ValueObject\ProjectName;
use App\Modules\Project\Domain\ValueObject\ProjectTypeCode;
use DomainException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class ProjectDraftManagementServiceTest extends TestCase
{
    /**
     * Creates the service and its mocked dependencies.
     *
     * @return array{
     *     service: ProjectDraftManagementService,
     *     repository: ProjectRepositoryInterface&MockObject,
     *     typeValidator: ProjectTypeReferenceValidatorInterface&MockObject,
     *     transaction: ProjectTransactionInterface&MockObject
     * }
     */
    private function createService(): array
    {
        $repository = $this->createMock(ProjectRepositoryInterface::class);
        $typeValidator = $this->createMock(ProjectTypeReferenceValidatorInterface::class);
        $transaction = $this->createMock(ProjectTransactionInterface::class);

        $transaction
            ->method('transactional')
            ->willReturnCallback(
                static fn (callable $operation): mixed => $operation()
            );

        return [
            'service' => new ProjectDraftManagementService($repository, $typeValidator, $transaction),
            'repository' => $repository,
            'typeValidator' => $typeValidator,
            'transaction' => $transaction,
        ];
    }

    /**
     * Creates an active project with its initial draft already published
     * into the active project lifecycle.
     */
    private function createActiveProject(): Project
    {
        $project = Project::create(Uuid::v7()->toRfc4122(), new ProjectName('Test Project'), new ProjectDescription('Initial description'), new ProjectTypeCode('internet-radio'), new ProjectMetadata());

        $project->getCurrentDraft()->discard();
        $project->activate();

        return $project;
    }

    public function testItStartsANewDraftForAnActiveProject(): void
    {
        $dependencies = $this->createService();
        $project = $this->createActiveProject();

        $dependencies['repository']->expects(self::once())->method('findById')->with($project->getId())->willReturn($project);

        $dependencies['repository']->expects(self::once())->method('save')->with($project);

        $draft = $dependencies['service']->startDraft($project->getId());

        self::assertInstanceOf(ProjectDraft::class, $draft);
        self::assertSame(ProjectDraftStatus::ACTIVE, $draft->getStatus());
        self::assertSame($draft, $project->getCurrentDraft());
    }

    public function testItThrowsWhenStartingADraftForAnUnknownProject(): void
    {
        $dependencies = $this->createService();

        $dependencies['repository']->expects(self::once())->method('findById')->with('unknown-project')->willReturn(null);

        $dependencies['repository']->expects(self::never())->method('save');

        $this->expectException(ProjectDomainException::class);

        $dependencies['service']->startDraft('unknown-project');
    }

    public function testItRenamesTheCurrentDraft(): void
    {
        $dependencies = $this->createService();
        $project = $this->createActiveProject();
        $project->startDraft();

        $dependencies['repository']->expects(self::once())->method('findById')->with($project->getId())->willReturn($project);

        $dependencies['repository']->expects(self::once())->method('save')->with($project);

        $dependencies['service']->rename($project->getId(), 'Updated Project');

        self::assertSame('Updated Project', $project->getCurrentDraft()->getName()->value());
    }

    public function testItChangesTheCurrentDraftDescription(): void
    {
        $dependencies = $this->createService();
        $project = $this->createActiveProject();
        $project->startDraft();

        $dependencies['repository']->expects(self::once())->method('findById')->willReturn($project);

        $dependencies['repository']->expects(self::once())->method('save');

        $dependencies['service']->changeDescription($project->getId(), 'Updated description');

        self::assertSame('Updated description', $project->getCurrentDraft()->getDescription()->value());
    }

    public function testItChangesTheCurrentDraftTypeAfterValidation(): void
    {
        $dependencies = $this->createService();
        $project = $this->createActiveProject();
        $project->startDraft();

        $dependencies['typeValidator']->expects(self::once())->method('assertSelectable')->with('mp3-player');

        $dependencies['repository']->expects(self::once())->method('findById')->willReturn($project);

        $dependencies['repository']->expects(self::once())->method('save');

        $dependencies['service']->changeType($project->getId(), 'mp3-player');

        self::assertSame('mp3-player', $project->getCurrentDraft()->getTypeCode()->value());
    }

    public function testItDoesNotChangeTheDraftTypeWhenValidationFails(): void
    {
        $dependencies = $this->createService();
        $project = $this->createActiveProject();
        $project->startDraft();

        $dependencies['typeValidator']->expects(self::once())->method('assertSelectable')->with('unsupported-type')->willThrowException(new DomainException('Unsupported project type.'));

        $dependencies['repository']->expects(self::never())->method('findById');

        $dependencies['repository']->expects(self::never())->method('save');

        $this->expectException(DomainException::class);

        $dependencies['service']->changeType($project->getId(), 'unsupported-type');
    }

    public function testItChangesTheCurrentDraftMetadata(): void
    {
        $dependencies = $this->createService();
        $project = $this->createActiveProject();
        $project->startDraft();

        $dependencies['repository']->expects(self::once())->method('findById')->willReturn($project);

        $dependencies['repository']->expects(self::once())->method('save');

        $dependencies['service']->changeMetadata($project->getId(), ['platform' => 'esp32', 'network' => 'wifi']);

        self::assertSame(['platform' => 'esp32', 'network' => 'wifi'], $project->getCurrentDraft()->getMetadata()->toArray());
    }

    public function testItAddsARootStructureNode(): void
    {
        $dependencies = $this->createService();
        $project = $this->createActiveProject();
        $project->startDraft();

        $dependencies['repository']->expects(self::once())->method('findById')->willReturn($project);

        $dependencies['repository']->expects(self::once())->method('save');

        $node = $dependencies['service']->addRootNode($project->getId(), 'Main Device', ProjectStructureNodeType::GROUP, 'Primary device group', 1);

        self::assertInstanceOf(ProjectStructureNode::class, $node);
        self::assertNull($node->getParent());
        self::assertSame('Main Device', $node->getName());
        self::assertCount(1, $project->getCurrentDraft()->getRootNodes());
    }

    public function testItAddsAChildStructureNode(): void
    {
        $dependencies = $this->createService();
        $project = $this->createActiveProject();
        $draft = $project->startDraft();

        $parent = new ProjectStructureNode('Main Device', ProjectStructureNodeType::GROUP);

        $draft->addRootNode($parent);

        $dependencies['repository']->expects(self::once())->method('findById')->willReturn($project);

        $dependencies['repository']->expects(self::once())->method('save');

        $child = $dependencies['service']->addChildNode($project->getId(), $parent->getId(), 'Display', ProjectStructureNodeType::SECTION);

        self::assertSame($parent, $child->getParent());
        self::assertCount(1, $parent->getChildren());
        self::assertSame($child, $parent->getChildren()[0]);
    }

    public function testItRenamesAStructureNode(): void
    {
        $dependencies = $this->createService();
        $project = $this->createActiveProject();
        $draft = $project->startDraft();

        $node = new ProjectStructureNode('Old Name', ProjectStructureNodeType::GROUP);

        $draft->addRootNode($node);

        $dependencies['repository']->expects(self::once())->method('findById')->willReturn($project);

        $dependencies['repository']->expects(self::once())->method('save');

        $dependencies['service']->renameStructureNode($project->getId(), $node->getId(), 'New Name');

        self::assertSame('New Name', $node->getName());
    }

    public function testItRemovesARootStructureNode(): void
    {
        $dependencies = $this->createService();
        $project = $this->createActiveProject();
        $draft = $project->startDraft();

        $node = new ProjectStructureNode('Main Device', ProjectStructureNodeType::GROUP);

        $draft->addRootNode($node);

        $dependencies['repository']->expects(self::once())->method('findById')->willReturn($project);

        $dependencies['repository']->expects(self::once())->method('save')->with($project);

        $dependencies['service']->removeRootNode($project->getId(), $node->getId());

        self::assertCount(0, $draft->getRootNodes());
        self::assertNull($node->getParent());
    }

    public function testItRejectsRemovingAChildAsARootNode(): void
    {
        $dependencies = $this->createService();
        $project = $this->createActiveProject();
        $draft = $project->startDraft();

        $parent = new ProjectStructureNode('Main Device', ProjectStructureNodeType::GROUP);

        $child = new ProjectStructureNode('Display', ProjectStructureNodeType::SECTION);

        $draft->addRootNode($parent);
        $draft->addChildNode($parent->getId(), $child);

        $dependencies['repository']->expects(self::once())->method('findById')->willReturn($project);

        $dependencies['repository']->expects(self::never())->method('save');

        $this->expectException(ProjectDomainException::class);

        $dependencies['service']->removeRootNode($project->getId(), $child->getId());
    }

    public function testItRemovesAChildStructureNode(): void
    {
        $dependencies = $this->createService();
        $project = $this->createActiveProject();
        $draft = $project->startDraft();

        $parent = new ProjectStructureNode('Main Device', ProjectStructureNodeType::GROUP);

        $child = new ProjectStructureNode('Display', ProjectStructureNodeType::SECTION);

        $draft->addRootNode($parent);
        $draft->addChildNode($parent->getId(), $child);

        $dependencies['repository']->expects(self::once())->method('findById')->willReturn($project);

        $dependencies['repository']->expects(self::once())->method('save')->with($project);

        $dependencies['service']->removeChildNode($project->getId(), $parent->getId(), $child->getId());

        self::assertCount(0, $parent->getChildren());
        self::assertNull($child->getParent());

        // The removed child must no longer be present in the draft collection.
        self::assertNull($draft->findStructureNode($child->getId()));
    }

    public function testItDiscardsTheCurrentDraft(): void
    {
        $dependencies = $this->createService();
        $project = $this->createActiveProject();
        $draft = $project->startDraft();

        $dependencies['repository']->expects(self::once())->method('findById')->willReturn($project);

        $dependencies['repository']->expects(self::once())->method('save')->with($project);

        $dependencies['service']->discardDraft($project->getId());

        self::assertSame(ProjectDraftStatus::DISCARDED, $draft->getStatus());
    }

    public function testItThrowsWhenMutatingAProjectWithoutAWorkingDraft(): void
    {
        $dependencies = $this->createService();
        $project = $this->createActiveProject();

        $dependencies['repository']->expects(self::once())->method('findById')->willReturn($project);

        $dependencies['repository']->expects(self::never())->method('save');

        $this->expectException(ProjectDomainException::class);

        $dependencies['service']->rename($project->getId(), 'Updated Name');
    }

    public function testItThrowsWhenDiscardingAProjectWithoutAWorkingDraft(): void
    {
        $dependencies = $this->createService();
        $project = $this->createActiveProject();

        $dependencies['repository']->expects(self::once())->method('findById')->willReturn($project);

        $dependencies['repository']->expects(self::never())->method('save');

        $this->expectException(DomainException::class);

        $dependencies['service']->discardDraft($project->getId());
    }

    public function testItThrowsWhenTheProjectDoesNotExistDuringMutation(): void
    {
        $dependencies = $this->createService();

        $dependencies['repository']->expects(self::once())->method('findById')->with('missing-project')->willReturn(null);

        $dependencies['repository']->expects(self::never())->method('save');

        $this->expectException(ProjectDomainException::class);

        $dependencies['service']->rename('missing-project', 'Updated Name');
    }
}
