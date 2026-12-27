<?php


declare(strict_types=1);

namespace App\Tests\Modules\ProjectConfiguration\Integration\Persistence\Doctrine;

use App\Modules\ProjectConfiguration\Domain\Entity\ProjectCommunicationConnection;
use App\Modules\ProjectConfiguration\Domain\Repository\ProjectCommunicationConnectionRepositoryInterface;
use App\Modules\ProjectConfiguration\Infrastructure\Persistence\Doctrine\Repository\DoctrineProjectCommunicationConnectionRepository;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;

final class DoctrineProjectCommunicationConnectionRepositoryTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;

    private Connection $connection;

    private DoctrineProjectCommunicationConnectionRepository $repository;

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

        $this->repository = new DoctrineProjectCommunicationConnectionRepository($this->entityManager,);
    }

    /**
     * @throws Exception
     */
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

    public function testItPersistsAndFindsAConnectionById(): void
    {
        $connection = $this->createConnection();

        $this->repository->save($connection);

        $connectionId = $connection->getId();

        $this->entityManager->clear();

        $found = $this->repository->findById($connectionId);

        self::assertInstanceOf(ProjectCommunicationConnection::class, $found);
        self::assertSame($connectionId, $found->getId());
        self::assertSame($connection->getProjectId(), $found->getProjectId());
        self::assertSame($connection->getSourceDeviceId(), $found->getSourceDeviceId());
        self::assertSame($connection->getTargetDeviceId(), $found->getTargetDeviceId());
        self::assertSame(2_000_000, $found->getBaudRate());
        self::assertTrue($found->isActive());
    }

    public function testItFindsConnectionsByProject(): void
    {
        $projectId = $this->uuid();
        $otherProjectId = $this->uuid();

        $first = $this->createConnection($projectId);
        $second = $this->createConnection($projectId);
        $otherProjectConnection = $this->createConnection($otherProjectId);

        $this->repository->save($first);
        $this->repository->save($second);
        $this->repository->save($otherProjectConnection);

        $firstId = $first->getId();
        $secondId = $second->getId();

        $this->entityManager->clear();

        $results = $this->repository->findByProject($projectId);

        self::assertCount(2, $results);

        $resultIds = array_map(static fn (ProjectCommunicationConnection $item): string => $item->getId(), $results,);

        self::assertContains($firstId, $resultIds);
        self::assertContains($secondId, $resultIds);
    }

    public function testItFindsAConnectionByProjectAndDirectedDevicePair(): void
    {
        $projectId = $this->uuid();
        $sourceDeviceId = $this->uuid();
        $targetDeviceId = $this->uuid();

        $connection = $this->createConnection($projectId, $sourceDeviceId, $targetDeviceId,);

        $this->repository->save($connection);

        $connectionId = $connection->getId();

        $this->entityManager->clear();

        $found = $this->repository->findByProjectAndDevices($projectId, $sourceDeviceId, $targetDeviceId,);

        self::assertNotNull($found);
        self::assertSame($connectionId, $found->getId());

        self::assertNull($this->repository->findByProjectAndDevices($projectId, $targetDeviceId, $sourceDeviceId,),);

        self::assertNull($this->repository->findByProjectAndDevices($this->uuid(), $sourceDeviceId, $targetDeviceId,),);
    }

    public function testItReturnsNullWhenConnectionDoesNotExist(): void
    {
        self::assertNull($this->repository->findById($this->uuid()));

        self::assertNull($this->repository->findByProjectAndDevices($this->uuid(), $this->uuid(), $this->uuid(),),);
    }

    public function testItRemovesAConnection(): void
    {
        $connection = $this->createConnection();

        $this->repository->save($connection);

        $connectionId = $connection->getId();

        $this->repository->remove($connection);

        self::assertNull($this->repository->findById($connectionId));
    }

    private function createConnection(?string $projectId = null, ?string $sourceDeviceId = null, ?string $targetDeviceId = null,): ProjectCommunicationConnection {
        return new ProjectCommunicationConnection(projectId: $projectId ?? $this->uuid(), sourceDeviceId: $sourceDeviceId ?? $this->uuid(), targetDeviceId: $targetDeviceId ?? $this->uuid(), sourceTxPin: 'GPIO14', sourceRxPin: 'GPIO13', targetTxPin: 'GPIO33', targetRxPin: 'GPIO32',);
    }

    private function uuid(): string
    {
        return Uuid::v4()->toRfc4122();
    }
}
