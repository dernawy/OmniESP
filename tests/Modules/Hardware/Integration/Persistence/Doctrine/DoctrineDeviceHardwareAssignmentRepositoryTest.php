<?php

declare(strict_types=1);

namespace App\Tests\Modules\Hardware\Integration\Persistence\Doctrine;

use App\Modules\Hardware\Domain\Entity\DeviceHardwareAssignment;
use App\Modules\Hardware\Infrastructure\Persistence\Doctrine\Repository\DoctrineDeviceHardwareAssignmentRepository;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;

final class DoctrineDeviceHardwareAssignmentRepositoryTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;

    private Connection $connection;

    private DoctrineDeviceHardwareAssignmentRepository $repository;

    /**
     * @throws Exception
     */
    protected function setUp(): void
    {
        parent::setUp();

        self::bootKernel();

        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $this->connection = $this->entityManager->getConnection();

        $this->connection->beginTransaction();

        $this->repository = new DoctrineDeviceHardwareAssignmentRepository(
            $this->entityManager,
        );
    }

    protected function tearDown(): void
    {
        if (isset($this->connection) && $this->connection->isTransactionActive()) {
            $this->connection->rollBack();
        }

        if (isset($this->entityManager) && $this->entityManager->isOpen()) {
            $this->entityManager->clear();
        }

        parent::tearDown();
    }

    public function testItPersistsAndFindsAnAssignmentById(): void
    {
        $assignment = $this->createAssignment();

        $this->repository->save($assignment);

        $assignmentId = $assignment->getId();

        $this->entityManager->clear();

        $found = $this->repository->findById($assignmentId);

        self::assertInstanceOf(DeviceHardwareAssignment::class, $found);
        self::assertSame($assignmentId, $found->getId());
        self::assertSame($assignment->getProjectId(), $found->getProjectId());
        self::assertSame($assignment->getDeviceId(), $found->getDeviceId());
        self::assertSame($assignment->getHardwareModelId(), $found->getHardwareModelId());
    }

    public function testItFindsAnAssignmentByDeviceId(): void
    {
        $assignment = $this->createAssignment();

        $this->repository->save($assignment);

        $this->entityManager->clear();

        $found = $this->repository->findByDeviceId($assignment->getDeviceId());

        self::assertNotNull($found);
        self::assertSame($assignment->getId(), $found->getId());
    }

    public function testItReturnsNullForAnUnknownDeviceId(): void
    {
        self::assertNull(
            $this->repository->findByDeviceId($this->uuid()),
        );
    }

    public function testItFindsAssignmentsByProjectId(): void
    {
        $projectId = $this->uuid();
        $otherProjectId = $this->uuid();

        $first = $this->createAssignment($projectId);
        $second = $this->createAssignment($projectId);
        $otherProjectAssignment = $this->createAssignment($otherProjectId);

        $this->repository->save($first);
        $this->repository->save($second);
        $this->repository->save($otherProjectAssignment);

        $this->entityManager->clear();

        $results = $this->repository->findByProjectId($projectId);

        self::assertCount(2, $results);

        $resultIds = array_map(
            static fn (DeviceHardwareAssignment $item): string => $item->getId(),
            $results,
        );

        self::assertContains($first->getId(), $resultIds);
        self::assertContains($second->getId(), $resultIds);
        self::assertNotContains($otherProjectAssignment->getId(), $resultIds);
    }

    public function testItPersistsAChangedHardwareModel(): void
    {
        $assignment = $this->createAssignment();

        $this->repository->save($assignment);

        $newHardwareModelId = $this->uuid();

        $assignment->changeHardwareModel($newHardwareModelId);

        $this->repository->save($assignment);

        $assignmentId = $assignment->getId();

        $this->entityManager->clear();

        $found = $this->repository->findById($assignmentId);

        self::assertNotNull($found);
        self::assertSame($newHardwareModelId, $found->getHardwareModelId());
    }

    public function testItRemovesAnAssignment(): void
    {
        $assignment = $this->createAssignment();

        $this->repository->save($assignment);

        $assignmentId = $assignment->getId();

        $this->repository->remove($assignment);

        self::assertNull(
            $this->repository->findById($assignmentId),
        );
    }

    private function createAssignment(
        ?string $projectId = null,
    ): DeviceHardwareAssignment {
        return new DeviceHardwareAssignment(
            projectId: $projectId ?? $this->uuid(),
            deviceId: $this->uuid(),
            hardwareModelId: $this->uuid(),
        );
    }

    private function uuid(): string
    {
        return Uuid::v4()->toRfc4122();
    }
}
