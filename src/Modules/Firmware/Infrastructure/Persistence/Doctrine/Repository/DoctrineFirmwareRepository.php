<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Infrastructure\Persistence\Doctrine\Repository;

use App\Modules\Firmware\Domain\Entity\Firmware;
use App\Modules\Firmware\Domain\Enum\FirmwareStatus;
use App\Modules\Firmware\Domain\Repository\FirmwareRepositoryInterface;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Doctrine implementation of the Firmware repository contract.
 *
 * Pessimistic locking operations require an active transaction.
 */
final readonly class DoctrineFirmwareRepository implements FirmwareRepositoryInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function findById(string $id): ?Firmware
    {
        return $this->entityManager->find(Firmware::class, $id);
    }

    public function findByIdForUpdate(string $id): ?Firmware
    {
        if (!$this->entityManager->getConnection()->isTransactionActive()) {
            throw new \LogicException(
                'A database transaction is required to lock a firmware record.'
            );
        }

        $query = $this->entityManager
            ->createQueryBuilder()
            ->select('firmware')
            ->from(Firmware::class, 'firmware')
            ->where('firmware.id = :id')
            ->setParameter('id', $id)
            ->getQuery();

        $query->setLockMode(LockMode::PESSIMISTIC_WRITE);

        $result = $query->getOneOrNullResult();

        return $result instanceof Firmware ? $result : null;
    }

    public function findByProjectDeviceAndVersion(
        string $projectId,
        string $deviceId,
        string $version
    ): ?Firmware {
        $result = $this->entityManager
            ->getRepository(Firmware::class)
            ->createQueryBuilder('firmware')
            ->where('firmware.projectId = :projectId')->andWhere('firmware.deviceId = :deviceId')
            ->andWhere('firmware.version = :version')->andWhere('firmware.deletedAt IS NULL')
            ->setParameter('projectId', strtolower(trim($projectId)))
            ->setParameter('deviceId', strtolower(trim($deviceId)))->setParameter('version', trim($version))
            ->getQuery()->getOneOrNullResult();

        return $result instanceof Firmware ? $result : null;
    }

    public function countActiveByProjectAndDevice(string $projectId, string $deviceId): int
    {
        return (int) $this->entityManager->createQueryBuilder()->select('COUNT(firmware.id)')
            ->from(Firmware::class, 'firmware')->where('firmware.projectId = :projectId')
            ->andWhere('firmware.deviceId = :deviceId')->andWhere('firmware.deletedAt IS NULL')
            ->setParameter('projectId', $projectId)->setParameter('deviceId', $deviceId)
            ->getQuery()->getSingleScalarResult();
    }

    public function findByProject(string $projectId): array
    {
        $result = $this->entityManager
            ->getRepository(Firmware::class)
            ->findBy(
                ['projectId' => strtolower(trim($projectId))],
                ['createdAt' => 'DESC']
            );

        return array_values(array_filter(
            $result,
            static fn (mixed $firmware): bool => $firmware instanceof Firmware
        ));
    }

    public function findByDevice(string $deviceId): array
    {
        $result = $this->entityManager
            ->getRepository(Firmware::class)
            ->findBy(
                ['deviceId' => strtolower(trim($deviceId))],
                ['createdAt' => 'DESC']
            );

        return array_values(array_filter(
            $result,
            static fn (mixed $firmware): bool => $firmware instanceof Firmware
        ));
    }

    public function findGeneratingBefore(
        \DateTimeImmutable $cutoff,
        int $limit = 50
    ): array {
        if ($limit < 1 || $limit > 500) {
            throw new \InvalidArgumentException(
                'The recovery query limit must be between 1 and 500.'
            );
        }

        $result = $this->entityManager
            ->createQueryBuilder()
            ->select('firmware')
            ->from(Firmware::class, 'firmware')
            ->where('firmware.status = :status')
            ->andWhere('firmware.updatedAt < :cutoff')
            ->setParameter('status', FirmwareStatus::GENERATING)
            ->setParameter('cutoff', $cutoff)
            ->orderBy('firmware.updatedAt', 'ASC')
            ->addOrderBy('firmware.id', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        return array_values(array_filter(
            $result,
            static fn (mixed $firmware): bool => $firmware instanceof Firmware
        ));
    }

    /**
     * Finds firmware records whose generation lease has expired.
     *
     * Records without an attempt ID or lease expiration are excluded.
     *
     * @return list<Firmware>
     */
    public function findGeneratingWithExpiredLease(
        \DateTimeImmutable $now,
        int $limit = 50
    ): array {
        if ($limit < 1 || $limit > 500) {
            throw new \InvalidArgumentException(
                'The recovery candidate limit must be between 1 and 500.'
            );
        }

        return $this->entityManager
            ->createQueryBuilder()
            ->select('firmware')
            ->from(Firmware::class, 'firmware')
            ->where('firmware.status = :status')
            ->andWhere('firmware.generationAttemptId IS NOT NULL')
            ->andWhere('firmware.generationLeaseExpiresAt IS NOT NULL')
            ->andWhere('firmware.generationLeaseExpiresAt <= :now')
            ->setParameter('status', FirmwareStatus::GENERATING)
            ->setParameter('now', $now)
            ->orderBy('firmware.generationLeaseExpiresAt', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    public function save(Firmware $firmware): void
    {
        $this->entityManager->persist($firmware);
        $this->entityManager->flush();
    }

    public function remove(Firmware $firmware): void
    {
        $this->entityManager->remove($firmware);
        $this->entityManager->flush();
    }
}
