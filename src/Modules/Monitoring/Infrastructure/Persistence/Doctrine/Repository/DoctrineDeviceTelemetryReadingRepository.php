<?php

declare(strict_types=1);

namespace App\Modules\Monitoring\Infrastructure\Persistence\Doctrine\Repository;

use App\Modules\Monitoring\Domain\Entity\DeviceTelemetryReading;
use App\Modules\Monitoring\Domain\Repository\DeviceTelemetryReadingRepositoryInterface;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Exception\ORMException;
use Doctrine\ORM\OptimisticLockException;

final readonly class DoctrineDeviceTelemetryReadingRepository implements DeviceTelemetryReadingRepositoryInterface
{
    public function __construct(private EntityManagerInterface $entityManager,) {
    }

    /**
     * @throws OptimisticLockException
     * @throws ORMException
     */
    public function findById(string $id): ?DeviceTelemetryReading
    {
        return $this->entityManager->find(DeviceTelemetryReading::class, $id,);
    }

    public function findLatestByDeviceAndMetric(string $deviceId, string $metricName,): ?DeviceTelemetryReading {

        return $this->entityManager
            ->createQueryBuilder()
            ->select('reading')
            ->from(DeviceTelemetryReading::class, 'reading')
            ->where('reading.deviceId = :deviceId')
            ->andWhere('reading.metricName = :metricName')
            ->setParameter('deviceId', $deviceId)
            ->setParameter('metricName', $metricName)
            ->orderBy('reading.measuredAt', 'DESC')
            ->addOrderBy('reading.receivedAt', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * @return list<DeviceTelemetryReading>
     */
    public function findByDeviceAndMetricBetween(string $deviceId, string $metricName, \DateTimeImmutable $from, \DateTimeImmutable $to, int $limit = 100,): array {

        $this->validateLimit($limit);

        if ($from > $to) {
            throw new \InvalidArgumentException('The start date must not be later than the end date.');
        }

        return $this->entityManager
            ->createQueryBuilder()
            ->select('reading')
            ->from(DeviceTelemetryReading::class, 'reading')
            ->where('reading.deviceId = :deviceId')
            ->andWhere('reading.metricName = :metricName')
            ->andWhere('reading.measuredAt >= :from')
            ->andWhere('reading.measuredAt <= :to')
            ->setParameter('deviceId', $deviceId)
            ->setParameter('metricName', $metricName)
            ->setParameter('from', $from)
            ->setParameter('to', $to)
            ->orderBy('reading.measuredAt', 'DESC')
            ->addOrderBy('reading.receivedAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<DeviceTelemetryReading>
     */
    public function findLatestByDevice(string $deviceId, int $limit = 100,): array {

        $this->validateLimit($limit);

        return $this->entityManager
            ->createQueryBuilder()
            ->select('reading')
            ->from(DeviceTelemetryReading::class, 'reading')
            ->where('reading.deviceId = :deviceId')
            ->setParameter('deviceId', $deviceId)
            ->orderBy('reading.measuredAt', 'DESC')
            ->addOrderBy('reading.receivedAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<DeviceTelemetryReading>
     */
    public function findRecentByDeviceId(string $deviceId, int $limit = 100,): array {

        $this->validateLimit($limit);

        return $this->entityManager
            ->createQueryBuilder()
            ->select('reading')
            ->from(DeviceTelemetryReading::class, 'reading')
            ->where('reading.deviceId = :deviceId')
            ->setParameter('deviceId', $deviceId)
            ->orderBy('reading.measuredAt', 'DESC')
            ->addOrderBy('reading.receivedAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<DeviceTelemetryReading>
     */
    public function findByDeviceAndMetric(string $deviceId, string $metricName, int $limit = 100,): array {

        $this->validateLimit($limit);

        return $this->entityManager
            ->createQueryBuilder()
            ->select('reading')
            ->from(DeviceTelemetryReading::class, 'reading')
            ->where('reading.deviceId = :deviceId')
            ->andWhere('reading.metricName = :metricName')
            ->setParameter('deviceId', $deviceId)
            ->setParameter('metricName', $metricName)
            ->orderBy('reading.measuredAt', 'DESC')
            ->addOrderBy('reading.receivedAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    public function save(DeviceTelemetryReading $reading): void
    {
        $this->entityManager->persist($reading);
        $this->entityManager->flush();
    }

    private function validateLimit(int $limit): void
    {
        if ($limit < 1 || $limit > 500) {
            throw new \InvalidArgumentException('Repository limit must be between 1 and 500.');
        }
    }
}
