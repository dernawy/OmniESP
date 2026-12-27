<?php

declare(strict_types=1);

namespace App\Tests\Modules\ProjectConfiguration\Integration\Application\Service;

use App\Modules\ProjectConfiguration\Application\Service\ProjectCommunicationConfigurationQuery;
use App\Modules\ProjectConfiguration\Domain\Entity\ProjectCommunicationConnection;
use App\Modules\ProjectConfiguration\Infrastructure\Persistence\Doctrine\Repository\DoctrineProjectCommunicationConnectionRepository;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;

final class ProjectCommunicationConfigurationQueryIntegrationTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;

    private Connection $connection;

    protected function setUp(): void
    {
        parent::setUp();

        self::bootKernel();

        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $this->connection = $this->entityManager->getConnection();

        $this->connection->beginTransaction();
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

    public function testItReturnsOnlyActiveConnectionsFromDoctrineRepository(): void
    {
        $projectId = $this->uuid();

        $activeConnection = $this->createConnection($projectId);
        $inactiveConnection = $this->createConnection($projectId);
        $inactiveConnection->deactivate();

        $repository = new DoctrineProjectCommunicationConnectionRepository(
            $this->entityManager,
        );

        $repository->save($activeConnection);
        $repository->save($inactiveConnection);

        $this->entityManager->clear();

        $query = new ProjectCommunicationConfigurationQuery($repository);

        $configurations = $query->findActiveByProject($projectId);

        self::assertCount(1, $configurations);

        $configuration = $configurations[0];

        self::assertSame($activeConnection->getId(), $configuration->connectionId);
        self::assertSame($projectId, $configuration->projectId);
        self::assertSame('uart', $configuration->protocol);
        self::assertSame('full_duplex', $configuration->communicationMode);
        self::assertSame('GPIO14', $configuration->sourceTxPin);
        self::assertSame('GPIO13', $configuration->sourceRxPin);
        self::assertSame('GPIO33', $configuration->targetTxPin);
        self::assertSame('GPIO32', $configuration->targetRxPin);
        self::assertSame(2_000_000, $configuration->baudRate);
        self::assertSame(8, $configuration->dataBits);
        self::assertSame('none', $configuration->parity);
        self::assertSame(1, $configuration->stopBits);
    }

    public function testItReturnsEmptyListWhenProjectHasOnlyInactiveConnections(): void
    {
        $projectId = $this->uuid();

        $connection = $this->createConnection($projectId);
        $connection->deactivate();

        $repository = new DoctrineProjectCommunicationConnectionRepository(
            $this->entityManager,
        );

        $repository->save($connection);

        $this->entityManager->clear();

        $query = new ProjectCommunicationConfigurationQuery($repository);

        self::assertSame([], $query->findActiveByProject($projectId));
    }

    private function createConnection(
        string $projectId,
    ): ProjectCommunicationConnection {
        return new ProjectCommunicationConnection(
            projectId: $projectId,
            sourceDeviceId: $this->uuid(),
            targetDeviceId: $this->uuid(),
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
