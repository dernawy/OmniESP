<?php

declare(strict_types=1);

namespace App\Tests\Modules\Project\Domain\Entity;

use App\Modules\Project\Domain\Entity\ProjectRevision;
use App\Modules\Project\Domain\Exception\ProjectDomainException;
use App\Modules\Project\Domain\ValueObject\ProjectRevisionSnapshot;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class ProjectRevisionTest extends TestCase
{
    private function createSnapshot(): ProjectRevisionSnapshot
    {
        return new ProjectRevisionSnapshot([
            'schema_version' => 1,
            'project' => [
                'name' => 'My ESP Project',
                'description' => 'An ESP32 project.',
                'type' => 'internet-radio',
                'metadata' => [
                    'platform' => 'esp32',
                ],
            ],
            'structure' => [],
            'configuration' => [],
        ]);
    }

    private function createRevision(): ProjectRevision
    {
        return ProjectRevision::publish(Uuid::v7()->toRfc4122(), 1, null, Uuid::v7()->toRfc4122(), $this->createSnapshot());
    }

    public function testItCreatesAnInitialRevision(): void
    {
        $projectId = Uuid::v7()->toRfc4122();
        $authorId = Uuid::v7()->toRfc4122();
        $snapshot = $this->createSnapshot();

        $revision = ProjectRevision::publish($projectId, 1, null, $authorId, $snapshot);

        self::assertTrue(Uuid::isValid($revision->getId()));
        self::assertSame($projectId, $revision->getProjectId());
        self::assertSame(1, $revision->getRevisionNumber());
        self::assertNull($revision->getPreviousRevisionId());
        self::assertSame($authorId, $revision->getAuthorId());
        self::assertSame($snapshot, $revision->getSnapshot());
    }

    public function testItGeneratesAValidChecksum(): void
    {
        $revision = $this->createRevision();

        self::assertSame(hash('sha256', $revision->getSnapshot()->toCanonicalJson()), $revision->getChecksum());

        self::assertSame(64, strlen($revision->getChecksum()));
        self::assertTrue($revision->verifyIntegrity());
    }

    public function testItInitializesThePublicationTimestamp(): void
    {
        $revision = $this->createRevision();

        self::assertInstanceOf(\DateTimeImmutable::class, $revision->getPublishedAt());
    }

    public function testItCreatesASecondRevisionWithAPreviousRevisionId(): void
    {
        $projectId = Uuid::v7()->toRfc4122();
        $authorId = Uuid::v7()->toRfc4122();
        $previousRevisionId = Uuid::v7()->toRfc4122();

        $revision = ProjectRevision::publish($projectId, 2, $previousRevisionId, $authorId, $this->createSnapshot());

        self::assertSame(2, $revision->getRevisionNumber());
        self::assertSame($previousRevisionId, $revision->getPreviousRevisionId());
    }

    public function testItRejectsAnInvalidProjectIdentifier(): void
    {
        $this->expectException(ProjectDomainException::class);

        ProjectRevision::publish('invalid-project-id', 1, null, Uuid::v7()->toRfc4122(), $this->createSnapshot());
    }

    public function testItRejectsAnInvalidAuthorIdentifier(): void
    {
        $this->expectException(ProjectDomainException::class);

        ProjectRevision::publish(Uuid::v7()->toRfc4122(), 1, null, 'invalid-author-id', $this->createSnapshot());
    }

    public function testItRejectsAZeroRevisionNumber(): void
    {
        $this->expectException(ProjectDomainException::class);

        ProjectRevision::publish(Uuid::v7()->toRfc4122(), 0, null, Uuid::v7()->toRfc4122(), $this->createSnapshot());
    }

    public function testItRejectsANegativeRevisionNumber(): void
    {
        $this->expectException(ProjectDomainException::class);

        ProjectRevision::publish(Uuid::v7()->toRfc4122(), -1, null, Uuid::v7()->toRfc4122(), $this->createSnapshot());
    }

    public function testItRejectsAnInitialRevisionWithAPreviousRevisionId(): void
    {
        $this->expectException(ProjectDomainException::class);

        ProjectRevision::publish(Uuid::v7()->toRfc4122(), 1, Uuid::v7()->toRfc4122(), Uuid::v7()->toRfc4122(), $this->createSnapshot());
    }

    public function testItRejectsASubsequentRevisionWithoutAPreviousRevisionId(): void
    {
        $this->expectException(ProjectDomainException::class);

        ProjectRevision::publish(Uuid::v7()->toRfc4122(), 2, null, Uuid::v7()->toRfc4122(), $this->createSnapshot());
    }

    public function testItRejectsAnInvalidPreviousRevisionIdentifier(): void
    {
        $this->expectException(ProjectDomainException::class);

        ProjectRevision::publish(Uuid::v7()->toRfc4122(), 2, 'invalid-revision-id', Uuid::v7()->toRfc4122(), $this->createSnapshot());
    }
}
