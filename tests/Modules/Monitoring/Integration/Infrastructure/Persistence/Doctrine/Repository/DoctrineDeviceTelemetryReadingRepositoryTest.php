<?php

declare(strict_types=1);

namespace App\Tests\Modules\Monitoring\Integration\Infrastructure\Persistence\Doctrine\Repository;

use App\Modules\Monitoring\Domain\Entity\DeviceTelemetryReading;
use App\Modules\Monitoring\Infrastructure\Persistence\Doctrine\Repository\DoctrineDeviceTelemetryReadingRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;

final class DoctrineDeviceTelemetryReadingRepositoryTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;
    private DoctrineDeviceTelemetryReadingRepository $repository;

    protected function setUp(): void
    {
        self::bootKernel();

        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $this->repository = new DoctrineDeviceTelemetryReadingRepository($this->entityManager);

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

    public function testItPersistsAndFindsAReadingById(): void
    {
        $deviceId = Uuid::v7()->toRfc4122();

        $reading = $this->createReading(
            $deviceId,
            'temperature',
            23.5,
            '2026-12-18 10:00:00 UTC',
        );

        $this->repository->save($reading);
        $id = $reading->getId();

        $this->entityManager->clear();

        $found = $this->repository->findById($id);

        self::assertNotNull($found);
        self::assertSame($id, $found->getId());
        self::assertSame($deviceId, $found->getDeviceId());
        self::assertSame('temperature', $found->getMetricName());
        self::assertSame(23.5, $found->getValue());
    }

    public function testItReturnsNullWhenAReadingDoesNotExist(): void
    {
        self::assertNull(
            $this->repository->findById(Uuid::v7()->toRfc4122()),
        );
    }

    public function testItFindsTheLatestReadingForADeviceAndMetric(): void
    {
        $deviceId = Uuid::v7()->toRfc4122();

        $this->repository->save($this->createReading(
            $deviceId,
            'temperature',
            20.0,
            '2026-12-18 10:00:00 UTC',
        ));

        $this->repository->save($this->createReading(
            $deviceId,
            'temperature',
            24.0,
            '2026-12-18 10:05:00 UTC',
        ));

        $this->entityManager->clear();

        $latest = $this->repository->findLatestByDeviceAndMetric(
            $deviceId,
            'temperature',
        );

        self::assertNotNull($latest);
        self::assertSame(24.0, $latest->getValue());
    }

    public function testItReturnsNullWhenNoReadingMatches(): void
    {
        self::assertNull(
            $this->repository->findLatestByDeviceAndMetric(
                Uuid::v7()->toRfc4122(),
                'temperature',
            ),
        );
    }

    public function testItFindsReadingsBetweenInclusiveDates(): void
    {
        $deviceId = Uuid::v7()->toRfc4122();

        foreach ([
                     $this->createReading($deviceId, 'temperature', 19.0, '2026-12-18 09:59:00 UTC'),
                     $this->createReading($deviceId, 'temperature', 20.0, '2026-12-18 10:00:00 UTC'),
                     $this->createReading($deviceId, 'temperature', 25.0, '2026-12-18 10:05:00 UTC'),
                     $this->createReading($deviceId, 'temperature', 30.0, '2026-12-18 10:06:00 UTC'),
                 ] as $reading) {
            $this->repository->save($reading);
        }

        $this->entityManager->clear();

        $results = $this->repository->findByDeviceAndMetricBetween(
            $deviceId,
            'temperature',
            new \DateTimeImmutable('2026-12-18 10:00:00 UTC'),
            new \DateTimeImmutable('2026-12-18 10:05:00 UTC'),
            10,
        );

        self::assertCount(2, $results);
        self::assertSame(25.0, $results[0]->getValue());
        self::assertSame(20.0, $results[1]->getValue());
    }

    public function testItRejectsAnInvalidDateRange(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->repository->findByDeviceAndMetricBetween(
            Uuid::v7()->toRfc4122(),
            'temperature',
            new \DateTimeImmutable('2026-12-18 10:05:00 UTC'),
            new \DateTimeImmutable('2026-12-18 10:00:00 UTC'),
            10,
        );
    }

    public function testItFindsLatestReadingsForADevice(): void
    {
        $deviceId = Uuid::v7()->toRfc4122();

        $this->repository->save($this->createReading(
            $deviceId,
            'temperature',
            20.0,
            '2026-12-18 10:00:00 UTC',
        ));

        $this->repository->save($this->createReading(
            $deviceId,
            'humidity',
            55.0,
            '2026-12-18 10:05:00 UTC',
        ));

        $this->entityManager->clear();

        $results = $this->repository->findLatestByDevice($deviceId, 10);

        self::assertCount(2, $results);
        self::assertSame('humidity', $results[0]->getMetricName());
        self::assertSame('temperature', $results[1]->getMetricName());
    }

    public function testItFindsRecentReadingsForADevice(): void
    {
        $deviceId = Uuid::v7()->toRfc4122();

        $this->repository->save($this->createReading(
            $deviceId,
            'temperature',
            20.0,
            '2026-12-18 10:00:00 UTC',
        ));

        $this->repository->save($this->createReading(
            $deviceId,
            'humidity',
            55.0,
            '2026-12-18 10:05:00 UTC',
        ));

        $this->entityManager->clear();

        $results = $this->repository->findRecentByDeviceId($deviceId, 10);

        self::assertCount(2, $results);
        self::assertSame('humidity', $results[0]->getMetricName());
        self::assertSame('temperature', $results[1]->getMetricName());
    }

    public function testItFindsReadingsForADeviceAndMetric(): void
    {
        $deviceId = Uuid::v7()->toRfc4122();

        $this->repository->save($this->createReading(
            $deviceId,
            'temperature',
            23.5,
            '2026-12-18 10:00:00 UTC',
        ));

        $this->repository->save($this->createReading(
            $deviceId,
            'humidity',
            55.0,
            '2026-12-18 10:01:00 UTC',
        ));

        $this->entityManager->clear();

        $results = $this->repository->findByDeviceAndMetric(
            $deviceId,
            'temperature',
            10,
        );

        self::assertCount(1, $results);
        self::assertSame('temperature', $results[0]->getMetricName());
    }

    private function createReading(
        string $deviceId,
        string $metricName,
        float $value,
        string $measuredAt,
    ): DeviceTelemetryReading {
        $timestamp = new \DateTimeImmutable($measuredAt);

        return DeviceTelemetryReading::create(
            $deviceId,
            $metricName,
            $value,
            null,
            $timestamp,
            $timestamp,
        );
    }
}
