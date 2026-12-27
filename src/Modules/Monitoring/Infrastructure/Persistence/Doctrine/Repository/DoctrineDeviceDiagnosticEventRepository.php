<?php

declare(strict_types=1);

namespace App\Modules\Monitoring\Infrastructure\Persistence\Doctrine\Repository;

use App\Modules\Monitoring\Domain\Entity\DeviceDiagnosticEvent;
use App\Modules\Monitoring\Domain\Enum\DiagnosticSeverity;
use App\Modules\Monitoring\Domain\Repository\DeviceDiagnosticEventRepositoryInterface;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Exception\ORMException;
use Doctrine\ORM\OptimisticLockException;

final readonly class DoctrineDeviceDiagnosticEventRepository implements DeviceDiagnosticEventRepositoryInterface
{
    public function __construct(private EntityManagerInterface $entityManager,) {
    }

    /**
     * @throws OptimisticLockException
     * @throws ORMException
     */
    public function findById(string $id): ?DeviceDiagnosticEvent
    {
        return $this->entityManager->find(DeviceDiagnosticEvent::class, $id);
    }

    public function findByDeviceId(string $deviceId, int $limit = 100,): array {

        $this->validateLimit($limit);

        return $this->entityManager
            ->createQueryBuilder()
            ->select('event')
            ->from(DeviceDiagnosticEvent::class, 'event')
            ->where('event.deviceId = :deviceId')
            ->setParameter('deviceId', $deviceId)
            ->orderBy('event.occurredAt', 'DESC')
            ->addOrderBy('event.receivedAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    public function findUnresolvedByDeviceId(string $deviceId, int $limit = 100,): array {

        $this->validateLimit($limit);

        return $this->entityManager
            ->createQueryBuilder()
            ->select('event')
            ->from(DeviceDiagnosticEvent::class, 'event')
            ->where('event.deviceId = :deviceId')
            ->andWhere('event.resolvedAt IS NULL')
            ->setParameter('deviceId', $deviceId)
            ->orderBy('event.occurredAt', 'DESC')
            ->addOrderBy('event.receivedAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    public function findBySeverity(DiagnosticSeverity $severity, int $limit = 100,): array {

        $this->validateLimit($limit);

        return $this->entityManager
            ->createQueryBuilder()
            ->select('event')
            ->from(DeviceDiagnosticEvent::class, 'event')
            ->where('event.severity = :severity')
            ->setParameter('severity', $severity)
            ->orderBy('event.occurredAt', 'DESC')
            ->addOrderBy('event.receivedAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    public function save(DeviceDiagnosticEvent $event): void
    {
        $this->entityManager->persist($event);
        $this->entityManager->flush();
    }

    private function validateLimit(int $limit): void
    {
        if ($limit < 1 || $limit > 500) {
            throw new \InvalidArgumentException('Repository limit must be between 1 and 500.');
        }
    }
}
