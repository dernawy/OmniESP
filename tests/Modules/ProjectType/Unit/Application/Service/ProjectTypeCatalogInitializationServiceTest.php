<?php

declare(strict_types=1);

namespace App\Tests\Modules\ProjectType\Unit\Application\Service;

use App\Modules\ProjectType\Application\Service\ProjectTypeCatalogInitializationService;
use App\Modules\ProjectType\Domain\Entity\ProjectType;
use App\Modules\ProjectType\Domain\Enum\ProjectTypeStatus;
use App\Modules\ProjectType\Domain\Repository\ProjectTypeRepositoryInterface;
use App\Modules\ProjectType\Domain\ValueObject\ProjectTypeCode;
use App\Modules\ProjectType\Domain\ValueObject\ProjectTypeDescription;
use App\Modules\ProjectType\Domain\ValueObject\ProjectTypeName;
use PHPUnit\Framework\TestCase;

final class ProjectTypeCatalogInitializationServiceTest extends TestCase
{
    public function testItCreatesAndActivatesTheStandardProjectTypes(): void
    {
        $repository = new InMemoryProjectTypeRepository();

        $service = new ProjectTypeCatalogInitializationService($repository);

        $result = $service->initialize();

        self::assertSame(4, $result['created']);
        self::assertSame(4, $result['activated']);
        self::assertSame(0, $result['existing']);
        self::assertSame(4, $result['selectable']);

        self::assertCount(4, $repository->findAllOrdered());

        foreach ($repository->findAllOrdered() as $projectType) {
            self::assertSame(
                ProjectTypeStatus::ACTIVE,
                $projectType->getStatus()
            );
            self::assertTrue($projectType->isSelectable());
        }
    }

    public function testItIsIdempotent(): void
    {
        $repository = new InMemoryProjectTypeRepository();

        $service = new ProjectTypeCatalogInitializationService($repository);

        $firstResult = $service->initialize();
        $secondResult = $service->initialize();

        self::assertSame(4, $firstResult['created']);
        self::assertSame(4, $firstResult['activated']);

        self::assertSame(0, $secondResult['created']);
        self::assertSame(0, $secondResult['activated']);
        self::assertSame(4, $secondResult['existing']);
        self::assertSame(4, $secondResult['selectable']);

        self::assertCount(4, $repository->findAllOrdered());
    }

    public function testItActivatesAnExistingDraftProjectType(): void
    {
        $repository = new InMemoryProjectTypeRepository();

        $draft = ProjectType::create(
            new ProjectTypeCode('internet-radio'),
            new ProjectTypeName('Internet Radio'),
            new ProjectTypeDescription('Existing draft project type.'),
        );

        $repository->save($draft);

        $service = new ProjectTypeCatalogInitializationService($repository);

        $result = $service->initialize();

        self::assertSame(3, $result['created']);
        self::assertSame(4, $result['activated']);
        self::assertSame(1, $result['existing']);
        self::assertSame(4, $result['selectable']);

        self::assertSame(
            ProjectTypeStatus::ACTIVE,
            $draft->getStatus()
        );
    }

    public function testItDoesNotReactivateArchivedProjectTypes(): void
    {
        $repository = new InMemoryProjectTypeRepository();

        $archived = ProjectType::create(
            new ProjectTypeCode('internet-radio'),
            new ProjectTypeName('Internet Radio'),
            new ProjectTypeDescription('Archived project type.'),
        );

        $archived->activate();
        $archived->deprecate();
        $archived->archive();

        $repository->save($archived);

        $service = new ProjectTypeCatalogInitializationService($repository);

        $result = $service->initialize();

        self::assertSame(3, $result['created']);
        self::assertSame(3, $result['activated']);
        self::assertSame(1, $result['existing']);
        self::assertSame(3, $result['selectable']);

        self::assertSame(
            ProjectTypeStatus::ARCHIVED,
            $archived->getStatus()
        );
    }
}

/**
 * Small in-memory repository used by the initialization unit tests.
 */
final class InMemoryProjectTypeRepository implements ProjectTypeRepositoryInterface
{
    /** @var array<string, ProjectType> */
    private array $projectTypes = [];

    public function findById(string $id): ?ProjectType
    {
        foreach ($this->projectTypes as $projectType) {
            if ($projectType->getId() === $id) {
                return $projectType;
            }
        }

        return null;
    }

    public function findByCode(ProjectTypeCode $code): ?ProjectType
    {
        return $this->projectTypes[$code->getValue()] ?? null;
    }

    public function findAllOrdered(): array
    {
        $projectTypes = array_values($this->projectTypes);

        usort(
            $projectTypes,
            static fn (ProjectType $a, ProjectType $b): int =>
            strcmp($a->getName(), $b->getName())
        );

        return $projectTypes;
    }

    public function findAllSelectable(): array
    {
        return array_values(
            array_filter(
                $this->projectTypes,
                static fn (ProjectType $projectType): bool =>
                $projectType->isSelectable()
            )
        );
    }

    public function save(ProjectType $projectType): void
    {
        $this->projectTypes[$projectType->getCode()] = $projectType;
    }

    public function remove(ProjectType $projectType): void
    {
        unset($this->projectTypes[$projectType->getCode()]);
    }
}
