<?php

declare(strict_types=1);

namespace App\Tests\Modules\Monitoring\Integration\Infrastructure\Persistence\Doctrine\Repository;

use App\Modules\Monitoring\Domain\Entity\DeviceDiagnosticEvent;
use App\Modules\Monitoring\Domain\Enum\DiagnosticSeverity;
use App\Modules\Monitoring\Infrastructure\Persistence\Doctrine\Repository\DoctrineDeviceDiagnosticEventRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;

final class DoctrineDeviceDiagnosticEventRepositoryTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;
    private DoctrineDeviceDiagnosticEventRepository $repository;

    protected function setUp(): void
    {
        self::bootKernel();

        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $this->repository = new DoctrineDeviceDiagnosticEventRepository($this->entityManager);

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

    public function testItPersistsAndFindsAnEventById(): void
    {
        $deviceId = Uuid::v7()->toRfc4122();

        $event = $this->createEvent(
            $deviceId,
            'CONNECTION_LOST',
            DiagnosticSeverity::ERROR,
            '2026-12-18 10:00:00 UTC',
        );

        $this->repository->save($event);
        $id = $event->getId();

        $this->entityManager->clear();

        $found = $this->repository->findById($id);

        self::assertNotNull($found);
        self::assertSame($id, $found->getId());
        self::assertSame($deviceId, $found->getDeviceId());
        self::assertSame('CONNECTION_LOST', $found->getEventCode());
        self::assertSame(DiagnosticSeverity::ERROR, $found->getSeverity());
    }

    public function testItReturnsNullWhenAnEventDoesNotExist(): void
    {
        self::assertNull(
            $this->repository->findById(Uuid::v7()->toRfc4122()),
        );
    }

    public function testItFindsEventsForADeviceInDescendingOrder(): void
    {
        $deviceId = Uuid::v7()->toRfc4122();
        $otherDeviceId = Uuid::v7()->toRfc4122();

        $first = $this->createEvent(
            $deviceId,
            'CONNECTION_LOST',
            DiagnosticSeverity::ERROR,
            '2026-12-18 10:00:00 UTC',
        );

        $second = $this->createEvent(
            $deviceId,
            'HIGH_TEMPERATURE',
            DiagnosticSeverity::WARNING,
            '2026-12-18 10:05:00 UTC',
        );

        $other = $this->createEvent(
            $otherDeviceId,
            'CONNECTION_LOST',
            DiagnosticSeverity::ERROR,
            '2026-12-18 10:10:00 UTC',
        );

        foreach ([$first, $second, $other] as $event) {
            $this->repository->save($event);
        }

        $this->entityManager->clear();

        $results = $this->repository->findByDeviceId($deviceId, 10);

        self::assertCount(2, $results);
        self::assertSame('HIGH_TEMPERATURE', $results[0]->getEventCode());
        self::assertSame('CONNECTION_LOST', $results[1]->getEventCode());
    }

    public function testItFindsOnlyUnresolvedEventsForADevice(): void
    {
        $deviceId = Uuid::v7()->toRfc4122();

        $unresolved = $this->createEvent(
            $deviceId,
            'CONNECTION_LOST',
            DiagnosticSeverity::ERROR,
            '2026-12-18 10:00:00 UTC',
        );

        $resolved = $this->createEvent(
            $deviceId,
            'HIGH_TEMPERATURE',
            DiagnosticSeverity::WARNING,
            '2026-12-18 10:05:00 UTC',
        );

        $resolved->resolve(
            new \DateTimeImmutable('2026-12-18 10:06:00 UTC'),
        );

        $this->repository->save($unresolved);
        $this->repository->save($resolved);
        $this->entityManager->clear();

        $results = $this->repository->findUnresolvedByDeviceId($deviceId, 10);

        self::assertCount(1, $results);
        self::assertSame('CONNECTION_LOST', $results[0]->getEventCode());
        self::assertFalse($results[0]->isResolved());
    }

    public function testItFindsEventsBySeverity(): void
    {
        $deviceId = Uuid::v7()->toRfc4122();

        $error = $this->createEvent(
            $deviceId,
            'CONNECTION_LOST',
            DiagnosticSeverity::ERROR,
            '2026-12-18 10:00:00 UTC',
        );

        $warning = $this->createEvent(
            $deviceId,
            'HIGH_TEMPERATURE',
            DiagnosticSeverity::WARNING,
            '2026-12-18 10:05:00 UTC',
        );

        $this->repository->save($error);
        $this->repository->save($warning);
        $this->entityManager->clear();

        $results = $this->repository->findBySeverity(
            DiagnosticSeverity::ERROR,
            10,
        );

        self::assertCount(1, $results);
        self::assertSame('CONNECTION_LOST', $results[0]->getEventCode());
        self::assertSame(DiagnosticSeverity::ERROR, $results[0]->getSeverity());
    }

    private function createEvent(
        string $deviceId,
        string $eventCode,
        DiagnosticSeverity $severity,
        string $occurredAt,
    ): DeviceDiagnosticEvent {
        $timestamp = new \DateTimeImmutable($occurredAt);

        return DeviceDiagnosticEvent::create(
            $deviceId,
            $eventCode,
            $severity,
            'Monitoring integration test event.',
            $timestamp,
            $timestamp,
        );
    }
}
