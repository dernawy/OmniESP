<?php

declare(strict_types=1);

namespace App\Modules\Library\Infrastructure\Persistence\Doctrine\Repository;

use App\Modules\Library\Domain\Entity\UserLibraryVersion;
use App\Modules\Library\Domain\Enum\UserLibraryVersionStatus;
use App\Modules\Library\Domain\Repository\UserLibraryVersionRepositoryInterface;
use Doctrine\ORM\EntityManagerInterface;
use InvalidArgumentException;

final readonly class DoctrineUserLibraryVersionRepository implements UserLibraryVersionRepositoryInterface
{
    public function __construct(private EntityManagerInterface $entityManager,) {
    }

    public function save(UserLibraryVersion $version): void
    {
        $this->entityManager->persist($version);
        $this->entityManager->flush();
    }

    public function findById(string $id): ?UserLibraryVersion
    {
        $version = $this->entityManager->find(UserLibraryVersion::class, $id);

        return $version instanceof UserLibraryVersion ? $version : null;
    }

    public function findByIdAndLibraryId(string $id, string $libraryId,): ?UserLibraryVersion {

        $result = $this->entityManager
            ->createQueryBuilder()
            ->select('libraryVersion')
            ->from(UserLibraryVersion::class, 'libraryVersion')
            ->where('libraryVersion.id = :id')
            ->andWhere('libraryVersion.libraryId = :libraryId')
            ->setParameter('id', $id)
            ->setParameter('libraryId', $libraryId)
            ->getQuery()
            ->getOneOrNullResult();

        return $result instanceof UserLibraryVersion ? $result : null;
    }

    public function findByLibraryId(string $libraryId, int $limit = 50, int $offset = 0,): array {

        $this->assertPagination($limit, $offset);

        $result = $this->entityManager
            ->createQueryBuilder()
            ->select('libraryVersion')
            ->from(UserLibraryVersion::class, 'libraryVersion')
            ->where('libraryVersion.libraryId = :libraryId')
            ->setParameter('libraryId', $libraryId)
            ->orderBy('libraryVersion.createdAt', 'DESC')
            ->addOrderBy('libraryVersion.id', 'ASC')
            ->setMaxResults($limit)
            ->setFirstResult($offset)
            ->getQuery()
            ->getResult();

        return array_values(array_filter($result, static fn (mixed $version): bool => $version instanceof UserLibraryVersion,));
    }

    public function findAvailableByLibraryId(string $libraryId, int $limit = 50, int $offset = 0,): array {

        $this->assertPagination($limit, $offset);

        $result = $this->entityManager
            ->createQueryBuilder()
            ->select('libraryVersion')
            ->from(UserLibraryVersion::class, 'libraryVersion')
            ->where('libraryVersion.libraryId = :libraryId')
            ->andWhere('libraryVersion.status = :status')
            ->setParameter('libraryId', $libraryId)
            ->setParameter('status', UserLibraryVersionStatus::AVAILABLE)
            ->orderBy('libraryVersion.createdAt', 'DESC')
            ->addOrderBy('libraryVersion.id', 'ASC')
            ->setMaxResults($limit)
            ->setFirstResult($offset)
            ->getQuery()
            ->getResult();

        return array_values(array_filter($result, static fn (mixed $version): bool => $version instanceof UserLibraryVersion,));
    }

    public function existsVersionNumber(string $libraryId, string $versionNumber, ?string $excludedVersionId = null,): bool {

        $queryBuilder = $this->entityManager
            ->createQueryBuilder()
            ->select('COUNT(libraryVersion.id)')
            ->from(UserLibraryVersion::class, 'libraryVersion')
            ->where('libraryVersion.libraryId = :libraryId')
            ->andWhere('libraryVersion.version = :versionNumber')
            ->setParameter('libraryId', $libraryId)
            ->setParameter('versionNumber', trim($versionNumber));

        if ($excludedVersionId !== null) {
            $queryBuilder->andWhere('libraryVersion.id != :excludedId')->setParameter('excludedId', $excludedVersionId);
        }

        return (int) $queryBuilder->getQuery()->getSingleScalarResult() > 0;
    }

    private function assertPagination(int $limit, int $offset): void
    {
        if ($limit < 1 || $limit > 200) {
            throw new InvalidArgumentException('The library version listing limit must be between 1 and 200.',);
        }

        if ($offset < 0) {
            throw new InvalidArgumentException('The library version listing offset cannot be negative.',);
        }
    }
}
