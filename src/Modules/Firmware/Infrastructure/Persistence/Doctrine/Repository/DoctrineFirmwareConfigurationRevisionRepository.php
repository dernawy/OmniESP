<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Infrastructure\Persistence\Doctrine\Repository;

use App\Modules\Firmware\Domain\Entity\FirmwareConfigurationRevision;
use App\Modules\Firmware\Domain\Repository\FirmwareConfigurationRevisionRepositoryInterface;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineFirmwareConfigurationRevisionRepository implements FirmwareConfigurationRevisionRepositoryInterface
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    public function findById(string $id): ?FirmwareConfigurationRevision
    {
        return $this->entityManager->find(FirmwareConfigurationRevision::class, strtolower(trim($id)));
    }

    public function findByIdForUpdate(string $id): ?FirmwareConfigurationRevision
    {
        if (!$this->entityManager->getConnection()->isTransactionActive()) {
            throw new \LogicException('A database transaction is required to lock a firmware configuration revision.');
        }

        $query = $this->entityManager->createQueryBuilder()
            ->select('revision')
            ->from(FirmwareConfigurationRevision::class, 'revision')
            ->where('revision.id = :id')
            ->setParameter('id', strtolower(trim($id)))
            ->getQuery();

        $query->setLockMode(LockMode::PESSIMISTIC_WRITE);

        $result = $query->getOneOrNullResult();

        return $result instanceof FirmwareConfigurationRevision ? $result : null;
    }

    public function findLatestForFirmware(string $firmwareId): ?FirmwareConfigurationRevision
    {
        $result = $this->entityManager->createQueryBuilder()
            ->select('revision')
            ->from(FirmwareConfigurationRevision::class, 'revision')
            ->where('revision.firmwareId = :firmwareId')
            ->setParameter('firmwareId', strtolower(trim($firmwareId)))
            ->orderBy('revision.revisionNumber', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        return $result instanceof FirmwareConfigurationRevision ? $result : null;
    }

    public function nextRevisionNumber(string $firmwareId): int
    {
        $maximum = $this->entityManager->createQueryBuilder()
            ->select('MAX(revision.revisionNumber)')
            ->from(FirmwareConfigurationRevision::class, 'revision')
            ->where('revision.firmwareId = :firmwareId')
            ->setParameter('firmwareId', strtolower(trim($firmwareId)))
            ->getQuery()
            ->getSingleScalarResult();

        return ((int) $maximum) + 1;
    }

    public function findAllForFirmware(string $firmwareId): array
    {
        $results = $this->entityManager->createQueryBuilder()
            ->select('revision')
            ->from(FirmwareConfigurationRevision::class, 'revision')
            ->where('revision.firmwareId = :firmwareId')
            ->setParameter('firmwareId', strtolower(trim($firmwareId)))
            ->orderBy('revision.revisionNumber', 'DESC')
            ->getQuery()
            ->getResult();

        return array_values(array_filter(
            $results,
            static fn (mixed $revision): bool => $revision instanceof FirmwareConfigurationRevision,
        ));
    }

    public function save(FirmwareConfigurationRevision $revision): void
    {
        $this->entityManager->persist($revision);
        $this->entityManager->flush();
    }
}
