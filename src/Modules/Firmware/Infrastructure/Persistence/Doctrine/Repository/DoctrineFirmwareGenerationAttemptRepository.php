<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Infrastructure\Persistence\Doctrine\Repository;

use App\Modules\Firmware\Domain\Entity\FirmwareGenerationAttempt;
use App\Modules\Firmware\Domain\Enum\FirmwareGenerationAttemptStatus;
use App\Modules\Firmware\Domain\Repository\FirmwareGenerationAttemptRepositoryInterface;
use DateTimeImmutable;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Exception\ORMException;
use Doctrine\ORM\OptimisticLockException;

final readonly class DoctrineFirmwareGenerationAttemptRepository implements FirmwareGenerationAttemptRepositoryInterface
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    /**
     * @throws OptimisticLockException
     * @throws ORMException
     */
    public function findById(string $id): ?FirmwareGenerationAttempt
    {
        return $this->entityManager->find(FirmwareGenerationAttempt::class, strtolower(trim($id)));
    }

    public function findByIdForUpdate(string $id): ?FirmwareGenerationAttempt
    {
        if (!$this->entityManager->getConnection()->isTransactionActive()) {
            throw new \LogicException('A database transaction is required to lock a firmware generation attempt.');
        }

        $query = $this->entityManager->createQueryBuilder()
            ->select('attempt')
            ->from(FirmwareGenerationAttempt::class, 'attempt')
            ->where('attempt.id = :id')
            ->setParameter('id', strtolower(trim($id)))
            ->getQuery();

        $query->setLockMode(LockMode::PESSIMISTIC_WRITE);

        $result = $query->getOneOrNullResult();

        return $result instanceof FirmwareGenerationAttempt ? $result : null;
    }

    public function findAllForFirmware(string $firmwareId, int $limit = 100): array
    {
        if ($limit < 1 || $limit > 500) {
            throw new \InvalidArgumentException('The generation attempt query limit must be between 1 and 500.');
        }

        $results = $this->entityManager->createQueryBuilder()
            ->select('attempt')
            ->from(FirmwareGenerationAttempt::class, 'attempt')
            ->where('attempt.firmwareId = :firmwareId')
            ->setParameter('firmwareId', strtolower(trim($firmwareId)))
            ->orderBy('attempt.createdAt', 'DESC')
            ->addOrderBy('attempt.id', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        return array_values(array_filter(
            $results,
            static fn (mixed $attempt): bool => $attempt instanceof FirmwareGenerationAttempt,
        ));
    }

    public function findExpiredLeases(DateTimeImmutable $now, int $limit = 50): array
    {
        if ($limit < 1 || $limit > 500) {
            throw new \InvalidArgumentException('The expired generation attempt query limit must be between 1 and 500.');
        }

        $results = $this->entityManager->createQueryBuilder()
            ->select('attempt')
            ->from(FirmwareGenerationAttempt::class, 'attempt')
            ->where('attempt.status = :status')
            ->andWhere('attempt.leaseExpiresAt IS NOT NULL')
            ->andWhere('attempt.leaseExpiresAt <= :now')
            ->setParameter('status', FirmwareGenerationAttemptStatus::GENERATING)
            ->setParameter('now', $now)
            ->orderBy('attempt.leaseExpiresAt', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        return array_values(array_filter(
            $results,
            static fn (mixed $attempt): bool => $attempt instanceof FirmwareGenerationAttempt,
        ));
    }

    public function hasActiveForFirmware(string $firmwareId): bool
    {
        $count = $this->entityManager->createQueryBuilder()
            ->select('COUNT(attempt.id)')
            ->from(FirmwareGenerationAttempt::class, 'attempt')
            ->where('attempt.firmwareId = :firmwareId')
            ->andWhere('attempt.status IN (:statuses)')
            ->setParameter('firmwareId', strtolower(trim($firmwareId)))
            ->setParameter('statuses', [
                FirmwareGenerationAttemptStatus::QUEUED,
                FirmwareGenerationAttemptStatus::GENERATING,
            ])
            ->getQuery()
            ->getSingleScalarResult();

        return (int) $count > 0;
    }

    public function save(FirmwareGenerationAttempt $attempt): void
    {
        $this->entityManager->persist($attempt);
        $this->entityManager->flush();
    }
}
