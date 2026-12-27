<?php

declare(strict_types=1);

namespace App\Tests\Modules\Device\Infrastructure\Integration\Project;

use App\Modules\Device\Infrastructure\Integration\Project\ProjectReferenceValidator;
use App\Modules\Project\Domain\Entity\Project;
use App\Modules\Project\Domain\Repository\ProjectRepositoryInterface;
use DomainException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class ProjectReferenceValidatorTest extends TestCase
{
    private ProjectRepositoryInterface $projectRepository;

    private ProjectReferenceValidator $validator;

    protected function setUp(): void
    {
        $this->projectRepository = $this->createMock(
            ProjectRepositoryInterface::class
        );

        $this->validator = new ProjectReferenceValidator(
            $this->projectRepository
        );
    }

    public function testItAcceptsAnExistingProject(): void
    {
        $projectId = Uuid::v4()->toRfc4122();

        $project = Project::create(
            Uuid::v4()->toRfc4122(),
            new \App\Modules\Project\Domain\ValueObject\ProjectName('Test Project'),
            new \App\Modules\Project\Domain\ValueObject\ProjectDescription(null),
            new \App\Modules\Project\Domain\ValueObject\ProjectTypeCode('internet-radio'),
            new \App\Modules\Project\Domain\ValueObject\ProjectMetadata([])
        );

        $this->projectRepository
            ->expects(self::once())
            ->method('findById')
            ->with($projectId)
            ->willReturn($project);

        $this->validator->assertExists($projectId);

        self::assertSame($projectId, $projectId);
    }

    public function testItRejectsAnUnknownProject(): void
    {
        $projectId = Uuid::v4()->toRfc4122();

        $this->projectRepository
            ->expects(self::once())
            ->method('findById')
            ->with($projectId)
            ->willReturn(null);

        $this->expectException(DomainException::class);

        $this->validator->assertExists($projectId);
    }
}
