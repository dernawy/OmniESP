<?php

declare(strict_types=1);

namespace App\Modules\Monitoring\Infrastructure\Persistence\Doctrine\Repository;

use App\Modules\Monitoring\Domain\Entity\DeviceConnection;
use App\Modules\Monitoring\Domain\Enum\DeviceConnectionStatus;
use App\Modules\Monitoring\Domain\Repository\DeviceConnectionRepositoryInterface;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Exception\ORMException;
use Doctrine\ORM\OptimisticLockException;

final readonly class DoctrineDeviceConnectionRepository implements DeviceConnectionRepositoryInterface
{
    public function __construct(private EntityManagerInterface $entityManager,) {
    }

    /**
     * @throws OptimisticLockException
     * @throws ORMException
     */
    public function findById(string $id): ?DeviceConnection
    {
        return $this->entityManager->find(DeviceConnection::class, $id);
    }

    public function findByDeviceId(string $deviceId): ?DeviceConnection
    {
        return $this->entityManager->getRepository(DeviceConnection::class)->findOneBy(['deviceId' => $deviceId]);
    }

    public function findStaleOnlineConnections(\DateTimeImmutable $cutoff, int $limit = 100,): array {

        $this->validateLimit($limit);

        return $this->entityManager
            ->createQueryBuilder()
            ->select('connection')
            ->from(DeviceConnection::class, 'connection')
            ->where('connection.status = :status')
            ->andWhere('connection.lastHeartbeatAt IS NOT NULL')
            ->andWhere('connection.lastHeartbeatAt <= :cutoff')
            ->setParameter('status', DeviceConnectionStatus::ONLINE)
            ->setParameter('cutoff', $cutoff)
            ->orderBy('connection.lastHeartbeatAt', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    public function save(DeviceConnection $connection): void
    {
        $this->entityManager->persist($connection);
        $this->entityManager->flush();
    }

    private function validateLimit(int $limit): void
    {
        if ($limit < 1 || $limit > 500) {
            throw new \InvalidArgumentException('Repository limit must be between 1 and 500.');
        }
    }
}
