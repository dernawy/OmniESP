<?php

declare(strict_types=1);

namespace App\Tests\Modules\Library\Unit\Domain\Entity;

use App\Modules\Library\Domain\Entity\ProjectLibrarySelection;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class ProjectLibrarySelectionTest extends TestCase
{
    public function testItCreatesASelectionWithNormalizedIdentifiers(): void
    {
        $projectId = Uuid::v4()->toRfc4122();
        $libraryId = Uuid::v4()->toRfc4122();
        $versionId = Uuid::v4()->toRfc4122();
        $actorId = Uuid::v4()->toRfc4122();

        $selection = ProjectLibrarySelection::create(
            strtoupper($projectId),
            strtoupper($libraryId),
            strtoupper($versionId),
            strtoupper($actorId),
        );

        self::assertTrue(Uuid::isValid($selection->getId()));
        self::assertSame(strtolower($projectId), $selection->getProjectId());
        self::assertSame(strtolower($libraryId), $selection->getLibraryId());
        self::assertSame(strtolower($versionId), $selection->getVersionId());
        self::assertSame(strtolower($actorId), $selection->getSelectedBy());
        self::assertInstanceOf(\DateTimeImmutable::class, $selection->getCreatedAt());
        self::assertInstanceOf(\DateTimeImmutable::class, $selection->getUpdatedAt());
    }

    public function testItChangesTheSelectedVersion(): void
    {
        $projectId = Uuid::v4()->toRfc4122();
        $libraryId = Uuid::v4()->toRfc4122();
        $firstVersionId = Uuid::v4()->toRfc4122();
        $secondVersionId = Uuid::v4()->toRfc4122();
        $firstActorId = Uuid::v4()->toRfc4122();
        $secondActorId = Uuid::v4()->toRfc4122();

        $selection = ProjectLibrarySelection::create(
            $projectId,
            $libraryId,
            $firstVersionId,
            $firstActorId,
        );

        $selection->changeVersion($secondVersionId, $secondActorId);

        self::assertSame($secondVersionId, $selection->getVersionId());
        self::assertSame($secondActorId, $selection->getSelectedBy());
        self::assertSame($projectId, $selection->getProjectId());
        self::assertSame($libraryId, $selection->getLibraryId());
    }

    public function testItDoesNotChangeTheTimestampWhenNothingChanges(): void
    {
        $projectId = Uuid::v4()->toRfc4122();
        $libraryId = Uuid::v4()->toRfc4122();
        $versionId = Uuid::v4()->toRfc4122();
        $actorId = Uuid::v4()->toRfc4122();

        $selection = ProjectLibrarySelection::create(
            $projectId,
            $libraryId,
            $versionId,
            $actorId,
        );

        $createdAt = $selection->getUpdatedAt();

        $selection->changeVersion($versionId, $actorId);

        self::assertSame($createdAt, $selection->getUpdatedAt());
    }

    public function testItRejectsInvalidIdentifiersWhenCreatingASelection(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        ProjectLibrarySelection::create(
            'invalid-project',
            Uuid::v4()->toRfc4122(),
            Uuid::v4()->toRfc4122(),
            Uuid::v4()->toRfc4122(),
        );
    }

    public function testItRejectsAnInvalidVersionIdentifierWhenChangingVersion(): void
    {
        $selection = ProjectLibrarySelection::create(
            Uuid::v4()->toRfc4122(),
            Uuid::v4()->toRfc4122(),
            Uuid::v4()->toRfc4122(),
            Uuid::v4()->toRfc4122(),
        );

        $this->expectException(\InvalidArgumentException::class);

        $selection->changeVersion(
            'invalid-version',
            Uuid::v4()->toRfc4122(),
        );
    }
}
