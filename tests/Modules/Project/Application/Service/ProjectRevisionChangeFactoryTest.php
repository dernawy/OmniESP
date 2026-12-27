<?php

declare(strict_types=1);

namespace App\Tests\Modules\Project\Application\Service;

use App\Modules\Project\Application\Service\ProjectRevisionChangeFactory;
use App\Modules\Project\Domain\Entity\ProjectRevision;
use App\Modules\Project\Domain\Entity\ProjectRevisionChange;
use App\Modules\Project\Domain\Enum\ProjectRevisionChangeType;
use App\Modules\Project\Domain\ValueObject\ProjectRevisionSnapshot;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class ProjectRevisionChangeFactoryTest extends TestCase
{
    private ProjectRevisionChangeFactory $factory;

    private string $projectId;

    private string $authorId;

    protected function setUp(): void
    {
        $this->factory = new ProjectRevisionChangeFactory();
        $this->projectId = Uuid::v7()->toRfc4122();
        $this->authorId = Uuid::v7()->toRfc4122();
    }

    private function createRevision(
        int $revisionNumber = 1,
        ?string $previousRevisionId = null
    ): ProjectRevision {
        return ProjectRevision::publish(
            $this->projectId,
            $revisionNumber,
            $previousRevisionId,
            $this->authorId,
            new ProjectRevisionSnapshot([
                'schema_version' => 1,
                'project' => [
                    'name' => 'Test Project',
                    'description' => 'Initial description',
                    'type_code' => 'internet-radio',
                    'metadata' => [],
                ],
                'structure' => [],
                'configuration' => [],
            ])
        );
    }

    public function testItCreatesProjectCreatedChangeForInitialRevision(): void
    {
        $snapshot = new ProjectRevisionSnapshot([
            'schema_version' => 1,
            'project' => [
                'name' => 'Test Project',
                'description' => 'Initial description',
                'type_code' => 'internet-radio',
                'metadata' => ['version' => 1],
            ],
            'structure' => [],
            'configuration' => [],
        ]);

        $revision = $this->createRevision();

        $changes = $this->factory->createChanges(
            $revision,
            null,
            $snapshot,
            $this->authorId
        );

        self::assertCount(1, $changes);
        self::assertInstanceOf(ProjectRevisionChange::class, $changes[0]);
        self::assertSame(
            ProjectRevisionChangeType::PROJECT_CREATED,
            $changes[0]->getType()
        );
        self::assertSame('/project', $changes[0]->getPath());
        self::assertNull($changes[0]->getData()->getBefore());
        self::assertSame(
            $snapshot->toArray(),
            $changes[0]->getData()->getAfter()
        );
        self::assertSame($this->authorId, $changes[0]->getActorId());
    }

    public function testItReturnsNoChangesWhenSnapshotsAreIdentical(): void
    {
        $snapshot = new ProjectRevisionSnapshot([
            'schema_version' => 1,
            'project' => [
                'name' => 'Test Project',
                'description' => 'Initial description',
                'type_code' => 'internet-radio',
                'metadata' => ['version' => 1],
            ],
            'structure' => [],
            'configuration' => [],
        ]);

        $revision = $this->createRevision(2, Uuid::v7()->toRfc4122());

        $changes = $this->factory->createChanges(
            $revision,
            $snapshot,
            $snapshot,
            $this->authorId
        );

        self::assertSame([], $changes);
    }

    public function testItRecordsAProjectNameChange(): void
    {
        $previous = $this->createSnapshot('Old Name');
        $current = $this->createSnapshot('New Name');

        $changes = $this->createChanges($previous, $current);

        self::assertCount(1, $changes);
        self::assertSame(
            ProjectRevisionChangeType::PROJECT_UPDATED,
            $changes[0]->getType()
        );
        self::assertSame('/project/name', $changes[0]->getPath());
        self::assertSame(
            ['value' => 'Old Name'],
            $changes[0]->getData()->getBefore()
        );
        self::assertSame(
            ['value' => 'New Name'],
            $changes[0]->getData()->getAfter()
        );
    }

    public function testItRecordsAProjectDescriptionChange(): void
    {
        $previous = $this->createSnapshot(
            'Test Project',
            'Old description'
        );
        $current = $this->createSnapshot(
            'Test Project',
            'New description'
        );

        $changes = $this->createChanges($previous, $current);

        self::assertCount(1, $changes);
        self::assertSame('/project/description', $changes[0]->getPath());
        self::assertSame(
            ['value' => 'Old description'],
            $changes[0]->getData()->getBefore()
        );
        self::assertSame(
            ['value' => 'New description'],
            $changes[0]->getData()->getAfter()
        );
    }

    public function testItRecordsAProjectTypeChange(): void
    {
        $previous = $this->createSnapshot(
            'Test Project',
            'Description',
            'internet-radio'
        );
        $current = $this->createSnapshot(
            'Test Project',
            'Description',
            'mp3-player'
        );

        $changes = $this->createChanges($previous, $current);

        self::assertCount(1, $changes);
        self::assertSame(
            ProjectRevisionChangeType::PROJECT_TYPE_CHANGED,
            $changes[0]->getType()
        );
        self::assertSame('/project/type_code', $changes[0]->getPath());
    }

    public function testItRecordsMetadataChanges(): void
    {
        $previous = $this->createSnapshot(
            metadata: ['version' => 1]
        );
        $current = $this->createSnapshot(
            metadata: ['version' => 2]
        );

        $changes = $this->createChanges($previous, $current);

        self::assertCount(1, $changes);
        self::assertSame(
            ProjectRevisionChangeType::METADATA_CHANGED,
            $changes[0]->getType()
        );
        self::assertSame('/project/metadata', $changes[0]->getPath());
        self::assertSame(
            ['version' => 1],
            $changes[0]->getData()->getBefore()
        );
        self::assertSame(
            ['version' => 2],
            $changes[0]->getData()->getAfter()
        );
    }

    public function testItRecordsStructureChanges(): void
    {
        $previous = $this->createSnapshot(
            structure: []
        );
        $current = $this->createSnapshot(
            structure: [
                ['id' => 'node-1', 'name' => 'Main Device'],
            ]
        );

        $changes = $this->createChanges($previous, $current);

        self::assertCount(1, $changes);
        self::assertSame(
            ProjectRevisionChangeType::STRUCTURE_NODE_UPDATED,
            $changes[0]->getType()
        );
        self::assertSame('/structure', $changes[0]->getPath());
    }

    public function testItRecordsConfigurationChanges(): void
    {
        $previous = $this->createSnapshot(configuration: []);
        $current = $this->createSnapshot(
            configuration: [
                'features' => [
                    ['feature_id' => 'feature-1'],
                ],
            ]
        );

        $changes = $this->createChanges($previous, $current);

        self::assertCount(1, $changes);
        self::assertSame(
            ProjectRevisionChangeType::CONFIGURATION_CHANGED,
            $changes[0]->getType()
        );
        self::assertSame('/configuration', $changes[0]->getPath());
    }

    public function testItRecordsMultipleChangesInDeterministicOrder(): void
    {
        $previous = $this->createSnapshot(
            'Old Name',
            'Old description',
            'internet-radio',
            ['version' => 1],
            [],
            []
        );

        $current = $this->createSnapshot(
            'New Name',
            'New description',
            'mp3-player',
            ['version' => 2],
            [['id' => 'node-1']],
            ['features' => ['mp3']]
        );

        $changes = $this->createChanges($previous, $current);

        self::assertCount(6, $changes);
        self::assertSame(
            [
                '/project/name',
                '/project/description',
                '/project/type_code',
                '/project/metadata',
                '/structure',
                '/configuration',
            ],
            array_map(
                static fn (ProjectRevisionChange $change): string => $change->getPath(),
                $changes
            )
        );
    }

    public function testItPreservesNullValuesInChangeData(): void
    {
        $previous = $this->createSnapshot(
            description: null
        );
        $current = $this->createSnapshot(
            description: 'Added description'
        );

        $changes = $this->createChanges($previous, $current);

        self::assertCount(1, $changes);
        self::assertNull($changes[0]->getData()->getBefore());
        self::assertSame(
            ['value' => 'Added description'],
            $changes[0]->getData()->getAfter()
        );
    }

    private function createChanges(
        ProjectRevisionSnapshot $previous,
        ProjectRevisionSnapshot $current
    ): array {
        $revision = $this->createRevision(
            2,
            Uuid::v7()->toRfc4122()
        );

        return $this->factory->createChanges(
            $revision,
            $previous,
            $current,
            $this->authorId
        );
    }

    private function createSnapshot(
        string $name = 'Test Project',
        ?string $description = 'Description',
        string $typeCode = 'internet-radio',
        array $metadata = [],
        array $structure = [],
        array $configuration = []
    ): ProjectRevisionSnapshot {
        return new ProjectRevisionSnapshot([
            'schema_version' => 1,
            'project' => [
                'name' => $name,
                'description' => $description,
                'type_code' => $typeCode,
                'metadata' => $metadata,
            ],
            'structure' => $structure,
            'configuration' => $configuration,
        ]);
    }
}
