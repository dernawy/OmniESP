<?php

declare(strict_types=1);

namespace App\Tests\Modules\Project\Domain\Entity;

use App\Modules\Project\Domain\Entity\ProjectRevision;
use App\Modules\Project\Domain\Entity\ProjectRevisionChange;
use App\Modules\Project\Domain\Enum\ProjectRevisionChangeType;
use App\Modules\Project\Domain\Exception\ProjectDomainException;
use App\Modules\Project\Domain\ValueObject\ProjectRevisionChangeData;
use App\Modules\Project\Domain\ValueObject\ProjectRevisionSnapshot;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class ProjectRevisionChangeTest extends TestCase
{
    private function createRevision(): ProjectRevision
    {
        $snapshot = new ProjectRevisionSnapshot([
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

        return ProjectRevision::publish(Uuid::v7()->toRfc4122(), 1, null, Uuid::v7()->toRfc4122(), $snapshot);
    }

    public function testItRecordsARevisionChange(): void
    {
        $revision = $this->createRevision();
        $actorId = Uuid::v7()->toRfc4122();
        $data = new ProjectRevisionChangeData(['name' => 'Old project name'], ['name' => 'New project name']);

        $change = ProjectRevisionChange::record($revision, ProjectRevisionChangeType::PROJECT_UPDATED, '/project/name', $data, $actorId);

        self::assertTrue(Uuid::isValid($change->getId()));
        self::assertSame($revision->getId(), $change->getRevisionId());
        self::assertSame(ProjectRevisionChangeType::PROJECT_UPDATED, $change->getType());
        self::assertSame('/project/name', $change->getPath());
        self::assertSame($data, $change->getData());
        self::assertSame($actorId, $change->getActorId());
    }

    public function testItGeneratesAValidChangeIdentifier(): void
    {
        $change = ProjectRevisionChange::record($this->createRevision(), ProjectRevisionChangeType::PROJECT_CREATED, '/project', new ProjectRevisionChangeData(null, ['name' => 'My project']), Uuid::v7()->toRfc4122());

        self::assertTrue(Uuid::isValid($change->getId()));
    }

    public function testItTrimsTheChangePath(): void
    {
        $change = ProjectRevisionChange::record($this->createRevision(), ProjectRevisionChangeType::PROJECT_UPDATED, '  /project/name  ', new ProjectRevisionChangeData(), Uuid::v7()->toRfc4122());

        self::assertSame('/project/name', $change->getPath());
    }

    public function testItRejectsAnInvalidActorIdentifier(): void
    {
        $this->expectException(ProjectDomainException::class);

        ProjectRevisionChange::record($this->createRevision(), ProjectRevisionChangeType::PROJECT_UPDATED, '/project/name', new ProjectRevisionChangeData(), 'invalid-actor-id');
    }

    public function testItRejectsAnEmptyPath(): void
    {
        $this->expectException(ProjectDomainException::class);

        ProjectRevisionChange::record($this->createRevision(), ProjectRevisionChangeType::PROJECT_UPDATED, '   ', new ProjectRevisionChangeData(), Uuid::v7()->toRfc4122());
    }

    public function testItRejectsAPathThatDoesNotStartWithASlash(): void
    {
        $this->expectException(ProjectDomainException::class);

        ProjectRevisionChange::record($this->createRevision(), ProjectRevisionChangeType::PROJECT_UPDATED, 'project/name', new ProjectRevisionChangeData(), Uuid::v7()->toRfc4122());
    }

    public function testItRejectsAPathLongerThan255Bytes(): void
    {
        $this->expectException(ProjectDomainException::class);

        ProjectRevisionChange::record($this->createRevision(), ProjectRevisionChangeType::PROJECT_UPDATED, '/' . str_repeat('a', 255), new ProjectRevisionChangeData(), Uuid::v7()->toRfc4122());
    }

    public function testItRejectsAPathContainingANullByte(): void
    {
        $this->expectException(ProjectDomainException::class);

        ProjectRevisionChange::record($this->createRevision(), ProjectRevisionChangeType::PROJECT_UPDATED, "/project/\0name", new ProjectRevisionChangeData(), Uuid::v7()->toRfc4122());
    }

    public function testItInitializesTheOccurrenceTimestamp(): void
    {
        $change = ProjectRevisionChange::record($this->createRevision(), ProjectRevisionChangeType::METADATA_CHANGED, '/project/metadata', new ProjectRevisionChangeData(), Uuid::v7()->toRfc4122());

        self::assertInstanceOf(\DateTimeImmutable::class, $change->getOccurredAt());
    }

    public function testItRecordsDifferentChangeTypes(): void
    {
        $revision = $this->createRevision();
        $actorId = Uuid::v7()->toRfc4122();

        foreach (ProjectRevisionChangeType::cases() as $type) {
            $change = ProjectRevisionChange::record($revision, $type, '/project', new ProjectRevisionChangeData(), $actorId);

            self::assertSame($type, $change->getType());
        }
    }

    public function testItPreservesBeforeAndAfterChangeData(): void
    {
        $before = [
            'name' => 'Old name',
            'enabled' => false,
        ];

        $after = [
            'name' => 'New name',
            'enabled' => true,
        ];

        $data = new ProjectRevisionChangeData($before, $after);

        self::assertSame($before, $data->getBefore());
        self::assertSame($after, $data->getAfter());
        self::assertSame(['before' => $before, 'after' => $after,], $data->toArray());
    }

    public function testItAllowsNullBeforeAndAfterValues(): void
    {
        $data = new ProjectRevisionChangeData();

        self::assertNull($data->getBefore());
        self::assertNull($data->getAfter());
        self::assertSame(['before' => null, 'after' => null], $data->toArray());
    }

    public function testItRejectsUnsupportedObjectsInChangeData(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new ProjectRevisionChangeData(['value' => new \stdClass()], null);
    }

    public function testItRejectsNonFiniteNumbersInChangeData(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new ProjectRevisionChangeData(null, ['value' => INF]);
    }

    public function testItRejectsChangeDataExceedingEightNestingLevels(): void
    {
        $value = 'too deep';

        for ($i = 0; $i < 9; $i++) {
            $value = ['nested' => $value];
        }

        $this->expectException(InvalidArgumentException::class);

        new ProjectRevisionChangeData(null, ['value' => $value]);
    }

    public function testItRejectsChangeDataExceeding64Kilobytes(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new ProjectRevisionChangeData(null, ['value' => str_repeat('a', 65536)]);
    }
}
