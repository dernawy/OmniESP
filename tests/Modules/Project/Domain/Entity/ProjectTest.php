<?php

declare(strict_types=1);

namespace App\Tests\Modules\Project\Domain\Entity;

use App\Modules\Project\Domain\Entity\Project;
use App\Modules\Project\Domain\Entity\ProjectDraft;
use App\Modules\Project\Domain\Entity\ProjectRevision;
use App\Modules\Project\Domain\Enum\ProjectDraftStatus;
use App\Modules\Project\Domain\Enum\ProjectStatus;
use App\Modules\Project\Domain\Exception\ProjectDomainException;
use App\Modules\Project\Domain\ValueObject\ProjectDescription;
use App\Modules\Project\Domain\ValueObject\ProjectMetadata;
use App\Modules\Project\Domain\ValueObject\ProjectName;
use App\Modules\Project\Domain\ValueObject\ProjectRevisionSnapshot;
use App\Modules\Project\Domain\ValueObject\ProjectTypeCode;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class ProjectTest extends TestCase
{
    private function createProject(): Project
    {
        return Project::create(Uuid::v7()->toRfc4122(), new ProjectName('My ESP Project'), new ProjectDescription('An ESP32 project.'), new ProjectTypeCode('internet-radio'), new ProjectMetadata(['platform' => 'esp32']));
    }

    /**
     * Publishes the project's initial draft.
     *
     * @param Project $project Project whose initial draft must be published.
     */
    private function publishInitialDraft(Project $project): void
    {
        $draft = $project->getCurrentDraft();

        self::assertNotNull($draft);

        $revision = ProjectRevision::publish($project->getId(), 1, null, Uuid::v7()->toRfc4122(), ProjectRevisionSnapshot::fromDraft($draft));

        $project->publishDraft($revision);
    }

    public function testItCreatesAProjectWithAnInitialDraft(): void
    {
        $ownerId = Uuid::v7()->toRfc4122();

        $project = Project::create($ownerId, new ProjectName('My ESP Project'), new ProjectDescription('An ESP32 project.'), new ProjectTypeCode('internet-radio'), new ProjectMetadata(['platform' => 'esp32']));

        self::assertTrue(Uuid::isValid($project->getId()));
        self::assertSame($ownerId, $project->getOwnerId());
        self::assertSame('My ESP Project', $project->getName()->value());
        self::assertSame('An ESP32 project.', $project->getDescription()->value());
        self::assertSame('internet-radio', $project->getTypeCode()->value());
        self::assertSame(['platform' => 'esp32'], $project->getMetadata()->toArray());

        self::assertSame(ProjectStatus::DRAFT, $project->getStatus());
        self::assertSame(0, $project->getRevisionNumber());
        self::assertNull($project->getCurrentRevisionId());

        self::assertNotNull($project->getCurrentDraft());
        self::assertSame($project->getId(), $project->getCurrentDraft()->getProjectId());
        self::assertSame(ProjectDraftStatus::ACTIVE, $project->getCurrentDraft()->getStatus());
    }

    public function testItInitializesProjectTimestamps(): void
    {
        $project = $this->createProject();

        self::assertInstanceOf(\DateTimeImmutable::class, $project->getCreatedAt());
        self::assertInstanceOf(\DateTimeImmutable::class, $project->getUpdatedAt());
        self::assertSame($project->getCreatedAt(), $project->getUpdatedAt());
    }

    public function testItRejectsAnInvalidOwnerIdentifier(): void
    {
        $this->expectException(ProjectDomainException::class);

        Project::create('invalid-owner-id', new ProjectName('My ESP Project'), new ProjectDescription('An ESP32 project.'), new ProjectTypeCode('internet-radio'), new ProjectMetadata());
    }

    public function testItTransfersOwnershipToAnotherUser(): void
    {
        $project = $this->createProject();
        $newOwnerId = Uuid::v7()->toRfc4122();

        $project->transferOwnershipTo($newOwnerId);

        self::assertSame($newOwnerId, $project->getOwnerId());
    }

    public function testItNormalizesTheNewOwnerIdentifier(): void
    {
        $project = $this->createProject();
        $newOwnerId = Uuid::v7()->toRfc4122();

        $project->transferOwnershipTo(strtoupper($newOwnerId));

        self::assertSame($newOwnerId, $project->getOwnerId());
    }

    public function testItRejectsAnInvalidNewOwnerIdentifier(): void
    {
        $project = $this->createProject();

        $this->expectException(\DomainException::class);

        $project->transferOwnershipTo('invalid-owner-id');
    }

    public function testItRejectsTransferringOwnershipToTheCurrentOwner(): void
    {
        $project = $this->createProject();

        $this->expectException(\DomainException::class);

        $project->transferOwnershipTo($project->getOwnerId());
    }

    public function testItCannotStartADraftWhileTheProjectIsInDraftStatus(): void
    {
        $project = $this->createProject();

        $this->expectException(ProjectDomainException::class);

        $project->startDraft();
    }

    public function testItCannotActivateAProjectBeforePublishingItsInitialDraft(): void
    {
        $project = $this->createProject();

        $this->expectException(ProjectDomainException::class);

        $project->activate();
    }

    public function testItActivatesAProjectAfterPublishingItsInitialDraft(): void
    {
        $project = $this->createProject();

        $this->publishInitialDraft($project);

        $project->activate();

        self::assertSame(ProjectStatus::ACTIVE, $project->getStatus());
    }

    public function testItStartsANewDraftForAnActiveProject(): void
    {
        $project = $this->createProject();

        $this->publishInitialDraft($project);
        $project->activate();

        $draft = $project->startDraft();

        self::assertSame($draft, $project->getCurrentDraft());
        self::assertSame(ProjectDraftStatus::ACTIVE, $draft->getStatus());
        self::assertSame($project->getId(), $draft->getProjectId());
        self::assertSame('My ESP Project', $draft->getName()->value());
    }

    public function testItRejectsStartingAnotherDraftWhenOneIsAlreadyActive(): void
    {
        $project = $this->createProject();

        $this->publishInitialDraft($project);
        $project->activate();

        $project->startDraft();

        $this->expectException(ProjectDomainException::class);

        $project->startDraft();
    }

    public function testItDiscardsTheCurrentDraft(): void
    {
        $project = $this->createProject();

        $draft = $project->getCurrentDraft();

        self::assertNotNull($draft);

        $project->discardCurrentDraft();

        self::assertSame(ProjectDraftStatus::DISCARDED, $draft->getStatus());

        self::assertSame($draft, $project->getCurrentDraft());
    }

    public function testItRejectsDiscardingWhenThereIsNoEditableDraft(): void
    {
        $project = $this->createProject();

        $project->discardCurrentDraft();

        $this->expectException(ProjectDomainException::class);

        $project->discardCurrentDraft();
    }

    public function testItPublishesTheInitialDraft(): void
    {
        $project = $this->createProject();
        $draft = $project->getCurrentDraft();

        self::assertNotNull($draft);

        $draft->rename(new ProjectName('Published ESP Project'));
        $draft->changeDescription(new ProjectDescription('Published project description.'));
        $draft->changeType(new ProjectTypeCode('mp3-player'));
        $draft->changeMetadata(new ProjectMetadata(['platform' => 'esp32-s3']));

        $revision = ProjectRevision::publish($project->getId(), 1, null, Uuid::v7()->toRfc4122(), ProjectRevisionSnapshot::fromDraft($draft));

        $project->publishDraft($revision);

        self::assertSame(1, $project->getRevisionNumber());
        self::assertSame($revision->getId(), $project->getCurrentRevisionId());

        self::assertSame('Published ESP Project', $project->getName()->value());

        self::assertSame('Published project description.', $project->getDescription()->value());

        self::assertSame('mp3-player', $project->getTypeCode()->value());

        self::assertSame(['platform' => 'esp32-s3'], $project->getMetadata()->toArray());

        self::assertSame(ProjectDraftStatus::DISCARDED, $draft->getStatus());
    }

    public function testItRejectsPublishingARevisionForAnotherProject(): void
    {
        $project = $this->createProject();
        $draft = $project->getCurrentDraft();

        self::assertNotNull($draft);

        $revision = ProjectRevision::publish(Uuid::v7()->toRfc4122(), 1, null, Uuid::v7()->toRfc4122(), ProjectRevisionSnapshot::fromDraft($draft));

        $this->expectException(ProjectDomainException::class);

        $project->publishDraft($revision);
    }

    /**
     * Ensures that a project rejects a revision with an unexpected number.
     */
    public function testItRejectsPublishingAnUnexpectedRevisionNumber(): void
    {
        $project = $this->createProject();
        $draft = $project->getCurrentDraft();

        self::assertNotNull($draft);

        $revision = ProjectRevision::publish($project->getId(), 2, Uuid::v7()->toRfc4122(), Uuid::v7()->toRfc4122(), ProjectRevisionSnapshot::fromDraft($draft));

        $this->expectException(ProjectDomainException::class);

        $project->publishDraft($revision);
    }

    public function testItRejectsPublishingARevisionWithDifferentDraftData(): void
    {
        $project = $this->createProject();
        $draft = $project->getCurrentDraft();

        self::assertNotNull($draft);

        $differentDraft = new ProjectDraft($project->getId(), new ProjectName('Different Project'), new ProjectDescription('Different description.'), new ProjectTypeCode('mp3-player'), new ProjectMetadata(['platform' => 'esp32']));

        $revision = ProjectRevision::publish($project->getId(), 1, null, Uuid::v7()->toRfc4122(), ProjectRevisionSnapshot::fromDraft($differentDraft));

        $this->expectException(ProjectDomainException::class);

        $project->publishDraft($revision);
    }

    public function testItArchivesAProjectAndDiscardsItsActiveDraft(): void
    {
        $project = $this->createProject();
        $draft = $project->getCurrentDraft();

        self::assertNotNull($draft);

        $project->archive();

        self::assertSame(ProjectStatus::ARCHIVED, $project->getStatus());
        self::assertSame(ProjectDraftStatus::DISCARDED, $draft->getStatus());
    }

    public function testItArchivesAnActiveProjectAndDiscardsItsCurrentDraft(): void
    {
        $project = $this->createProject();

        $this->publishInitialDraft($project);
        $project->activate();

        $draft = $project->startDraft();

        $project->archive();

        self::assertSame(ProjectStatus::ARCHIVED, $project->getStatus());
        self::assertSame(ProjectDraftStatus::DISCARDED, $draft->getStatus());
    }

    public function testItRejectsArchivingAnAlreadyArchivedProject(): void
    {
        $project = $this->createProject();

        $project->archive();

        $this->expectException(ProjectDomainException::class);

        $project->archive();
    }

    public function testItCannotStartANewDraftForAnArchivedProject(): void
    {
        $project = $this->createProject();

        $project->archive();

        $this->expectException(ProjectDomainException::class);

        $project->startDraft();
    }
}
