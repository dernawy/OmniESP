<?php

declare(strict_types=1);

namespace App\Tests\Modules\Monitoring\Integration\Infrastructure\Persistence\Doctrine\Repository;

use App\Modules\Monitoring\Domain\Entity\DeviceConnection;
use App\Modules\Monitoring\Domain\Enum\DeviceConnectionStatus;
use App\Modules\Monitoring\Infrastructure\Persistence\Doctrine\Repository\DoctrineDeviceConnectionRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;

final class DoctrineDeviceConnectionRepositoryTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;
    private DoctrineDeviceConnectionRepository $repository;

    protected function setUp(): void
    {
        self::bootKernel();

        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $this->repository = new DoctrineDeviceConnectionRepository($this->entityManager);

        $this->entityManager->getConnection()->beginTransaction();
    }

    protected function tearDown(): void
    {
        if (isset($this->entityManager)) {
            $connection = $this->entityManager->getConnection();

            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }

            $this->entityManager->clear();
        }

        parent::tearDown();
    }

    public function testItPersistsAndFindsAConnectionById(): void
    {
        $deviceId = Uuid::v7()->toRfc4122();
        $connection = DeviceConnection::create($deviceId);

        $this->repository->save($connection);
        $id = $connection->getId();

        $this->entityManager->clear();

        $found = $this->repository->findById($id);

        self::assertNotNull($found);
        self::assertSame($id, $found->getId());
        self::assertSame($deviceId, $found->getDeviceId());
        self::assertSame(DeviceConnectionStatus::UNKNOWN, $found->getStatus());
    }

    public function testItFindsAConnectionByDeviceId(): void
    {
        $deviceId = Uuid::v7()->toRfc4122();
        $connection = DeviceConnection::create($deviceId);

        $this->repository->save($connection);
        $this->entityManager->clear();

        $found = $this->repository->findByDeviceId($deviceId);

        self::assertNotNull($found);
        self::assertSame($deviceId, $found->getDeviceId());
    }

    public function testItReturnsNullWhenTheConnectionDoesNotExist(): void
    {
        self::assertNull(
            $this->repository->findById(Uuid::v7()->toRfc4122()),
        );

        self::assertNull(
            $this->repository->findByDeviceId(Uuid::v7()->toRfc4122()),
        );
    }

    public function testItFindsStaleOnlineConnections(): void
    {
        $staleDeviceId = Uuid::v7()->toRfc4122();
        $recentDeviceId = Uuid::v7()->toRfc4122();

        $cutoff = new \DateTimeImmutable('2026-12-18 10:00:00 UTC');

        $stale = DeviceConnection::create($staleDeviceId);
        $stale->recordHeartbeat(
            new \DateTimeImmutable('2026-12-18 09:59:00 UTC'),
        );

        $recent = DeviceConnection::create($recentDeviceId);
        $recent->recordHeartbeat(
            new \DateTimeImmutable('2026-12-18 10:00:30 UTC'),
        );

        $this->repository->save($stale);
        $this->repository->save($recent);
        $this->entityManager->clear();

        $results = $this->repository->findStaleOnlineConnections($cutoff, 10);

        self::assertCount(1, $results);
        self::assertSame($staleDeviceId, $results[0]->getDeviceId());
        self::assertSame(DeviceConnectionStatus::ONLINE, $results[0]->getStatus());
    }

    public function testItDoesNotReturnOfflineConnectionsAsStale(): void
    {
        $deviceId = Uuid::v7()->toRfc4122();

        $connection = DeviceConnection::create($deviceId);
        $connection->recordHeartbeat(
            new \DateTimeImmutable('2026-12-18 09:00:00 UTC'),
        );
        $connection->markOffline(
            new \DateTimeImmutable('2026-12-18 09:05:00 UTC'),
        );

        $this->repository->save($connection);
        $this->entityManager->clear();

        $results = $this->repository->findStaleOnlineConnections(
            new \DateTimeImmutable('2026-12-18 10:00:00 UTC'),
            10,
        );

        self::assertCount(0, $results);
    }
}
