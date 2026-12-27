<?php

declare(strict_types=1);

namespace App\Tests\Modules\ProjectConfiguration\Unit\Application\Service;

use App\Modules\ProjectConfiguration\Application\Service\ProjectCommunicationConfigurationQuery;
use App\Modules\ProjectConfiguration\Domain\Entity\ProjectCommunicationConnection;
use App\Modules\ProjectConfiguration\Domain\Enum\UartParity;
use App\Modules\ProjectConfiguration\Domain\Repository\ProjectCommunicationConnectionRepositoryInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class ProjectCommunicationConfigurationQueryTest extends TestCase
{
    public function testItReturnsActiveConnectionsAsReadOnlyConfigurations(): void
    {
        $projectId = $this->uuid();

        $connection = $this->createConnection($projectId);

        $repository = $this->createMock(
            ProjectCommunicationConnectionRepositoryInterface::class,
        );

        $repository
            ->expects(self::once())
            ->method('findByProject')
            ->with($projectId)
            ->willReturn([$connection]);

        $query = new ProjectCommunicationConfigurationQuery($repository);

        $result = $query->findActiveByProject($projectId);

        self::assertCount(1, $result);

        $configuration = $result[0];

        self::assertSame($connection->getId(), $configuration->connectionId);
        self::assertSame($projectId, $configuration->projectId);
        self::assertSame($connection->getSourceDeviceId(), $configuration->sourceDeviceId);
        self::assertSame($connection->getTargetDeviceId(), $configuration->targetDeviceId);

        self::assertSame('uart', $configuration->protocol);
        self::assertSame('full_duplex', $configuration->communicationMode);

        self::assertSame('GPIO14', $configuration->sourceTxPin);
        self::assertSame('GPIO13', $configuration->sourceRxPin);
        self::assertSame('GPIO33', $configuration->targetTxPin);
        self::assertSame('GPIO32', $configuration->targetRxPin);

        self::assertSame(2_000_000, $configuration->baudRate);
        self::assertSame(8, $configuration->dataBits);
        self::assertSame(UartParity::NONE->value, $configuration->parity);
        self::assertSame(1, $configuration->stopBits);
    }

    public function testItExcludesInactiveConnections(): void
    {
        $projectId = $this->uuid();

        $activeConnection = $this->createConnection($projectId);
        $inactiveConnection = $this->createConnection($projectId);

        $inactiveConnection->deactivate();

        $repository = $this->createMock(
            ProjectCommunicationConnectionRepositoryInterface::class,
        );

        $repository
            ->expects(self::once())
            ->method('findByProject')
            ->with($projectId)
            ->willReturn([
                $activeConnection,
                $inactiveConnection,
            ]);

        $query = new ProjectCommunicationConfigurationQuery($repository);

        $result = $query->findActiveByProject($projectId);

        self::assertCount(1, $result);
        self::assertSame(
            $activeConnection->getId(),
            $result[0]->connectionId,
        );
    }

    public function testItReturnsAnEmptyListWhenProjectHasNoConnections(): void
    {
        $projectId = $this->uuid();

        $repository = $this->createMock(
            ProjectCommunicationConnectionRepositoryInterface::class,
        );

        $repository
            ->expects(self::once())
            ->method('findByProject')
            ->with($projectId)
            ->willReturn([]);

        $query = new ProjectCommunicationConfigurationQuery($repository);

        self::assertSame([], $query->findActiveByProject($projectId));
    }

    public function testItReturnsAnEmptyListWhenAllConnectionsAreInactive(): void
    {
        $projectId = $this->uuid();

        $first = $this->createConnection($projectId);
        $second = $this->createConnection($projectId);

        $first->deactivate();
        $second->deactivate();

        $repository = $this->createMock(
            ProjectCommunicationConnectionRepositoryInterface::class,
        );

        $repository
            ->expects(self::once())
            ->method('findByProject')
            ->with($projectId)
            ->willReturn([$first, $second]);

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
