<?php

declare(strict_types=1);

namespace App\Tests\Modules\ProjectConfiguration\Integration\Persistence\Doctrine;

use App\Modules\ProjectConfiguration\Domain\Entity\ProjectCommunicationConnection;
use App\Modules\ProjectConfiguration\Infrastructure\Persistence\Doctrine\Repository\DoctrineProjectCommunicationConnectionRepository;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;

final class ProjectCommunicationConnectionIntegrityTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;

    private Connection $connection;

    private DoctrineProjectCommunicationConnectionRepository $repository;

    protected function setUp(): void
    {
        parent::setUp();

        self::bootKernel();

        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $this->connection = $this->entityManager->getConnection();

        $this->connection->beginTransaction();

        $this->repository = new DoctrineProjectCommunicationConnectionRepository(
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

    public function testDatabaseHasUniqueConstraintForDirectedDevicePairs(): void
    {
        $indexes = $this->connection
            ->createSchemaManager()
            ->listTableIndexes('project_communication_connection');

        $uniqueConstraintFound = false;

        foreach ($indexes as $index) {
            if (!$index->isUnique()) {
                continue;
            }

            $columns = array_map(
                'strtolower',
                $index->getColumns(),
            );

            sort($columns);

            if ($columns === [
                    'project_id',
                    'source_device_id',
                    'target_device_id',
                ]) {
                $uniqueConstraintFound = true;
                break;
            }
        }

        self::assertTrue(
            $uniqueConstraintFound,
            'The database must enforce uniqueness for project, source device and target device.',
        );
    }

    public function testReverseDirectionIsASeparateConnection(): void
    {
        $projectId = $this->uuid();
        $sourceDeviceId = $this->uuid();
        $targetDeviceId = $this->uuid();

        $forward = $this->createConnection(
            $projectId,
            $sourceDeviceId,
            $targetDeviceId,
        );

        $reverse = $this->createConnection(
            $projectId,
            $targetDeviceId,
            $sourceDeviceId,
        );

        $this->repository->save($forward);
        $this->repository->save($reverse);

        $this->entityManager->clear();

        self::assertNotNull(
            $this->repository->findByProjectAndDevices(
                $projectId,
                $sourceDeviceId,
                $targetDeviceId,
            ),
        );

        self::assertNotNull(
            $this->repository->findByProjectAndDevices(
                $projectId,
                $targetDeviceId,
                $sourceDeviceId,
            ),
        );
    }

    public function testSameDevicePairCanBeUsedInDifferentProjects(): void
    {
        $sourceDeviceId = $this->uuid();
        $targetDeviceId = $this->uuid();

        $firstProjectId = $this->uuid();
        $secondProjectId = $this->uuid();

        $first = $this->createConnection(
            $firstProjectId,
            $sourceDeviceId,
            $targetDeviceId,
        );

        $second = $this->createConnection(
            $secondProjectId,
            $sourceDeviceId,
            $targetDeviceId,
        );

        $this->repository->save($first);
        $this->repository->save($second);

        $this->entityManager->clear();

        self::assertNotNull(
            $this->repository->findByProjectAndDevices(
                $firstProjectId,
                $sourceDeviceId,
                $targetDeviceId,
            ),
        );

        self::assertNotNull(
            $this->repository->findByProjectAndDevices(
                $secondProjectId,
                $sourceDeviceId,
                $targetDeviceId,
            ),
        );
    }

    private function createConnection(
        string $projectId,
        string $sourceDeviceId,
        string $targetDeviceId,
    ): ProjectCommunicationConnection {
        return new ProjectCommunicationConnection(
            projectId: $projectId,
            sourceDeviceId: $sourceDeviceId,
            targetDeviceId: $targetDeviceId,
            sourceTxPin: 'GPIO14',
            sourceRxPin: 'GPIO13',
            targetTxPin: 'GPIO33',
            targetRxPin: 'GPIO32',
        );
    }

    private function uuid(): string
    {
        return Uuid::v4()->toRfc4122();
    }
}
