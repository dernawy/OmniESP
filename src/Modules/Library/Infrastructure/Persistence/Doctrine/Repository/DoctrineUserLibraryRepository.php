<?php

declare(strict_types=1);

namespace App\Modules\Library\Infrastructure\Persistence\Doctrine\Repository;

use App\Modules\Library\Domain\Entity\UserLibrary;
use App\Modules\Library\Domain\Enum\UserLibraryStatus;
use App\Modules\Library\Domain\Repository\UserLibraryRepositoryInterface;
use Doctrine\ORM\EntityManagerInterface;
use InvalidArgumentException;

final readonly class DoctrineUserLibraryRepository implements UserLibraryRepositoryInterface
{
    public function __construct(private EntityManagerInterface $entityManager,) {
    }

    public function save(UserLibrary $library): void
    {
        $this->entityManager->persist($library);
        $this->entityManager->flush();
    }

    public function findById(string $id): ?UserLibrary
    {
        $library = $this->entityManager->find(UserLibrary::class, $id);

        return $library instanceof UserLibrary ? $library : null;
    }

    public function findOwnedById(string $id, string $ownerId): ?UserLibrary
    {
        $result = $this->entityManager
            ->createQueryBuilder()
            ->select('library')
            ->from(UserLibrary::class, 'library')
            ->where('library.id = :id')
            ->andWhere('library.ownerId = :ownerId')
            ->setParameter('id', $id)
            ->setParameter('ownerId', $ownerId)
            ->getQuery()
            ->getOneOrNullResult();

        return $result instanceof UserLibrary ? $result : null;
    }

    public function findByOwnerId(string $ownerId, int $limit = 50, int $offset = 0,): array {

        $this->assertPagination($limit, $offset);

        $result = $this->entityManager
            ->createQueryBuilder()
            ->select('library')
            ->from(UserLibrary::class, 'library')
            ->where('library.ownerId = :ownerId')
            ->setParameter('ownerId', $ownerId)
            ->orderBy('library.updatedAt', 'DESC')
            ->addOrderBy('library.id', 'ASC')
            ->setMaxResults($limit)
            ->setFirstResult($offset)
            ->getQuery()
            ->getResult();

        return array_values(array_filter($result, static fn (mixed $library): bool => $library instanceof UserLibrary,));
    }

    public function findActiveByOwnerId(string $ownerId, int $limit = 50, int $offset = 0,): array {

        $this->assertPagination($limit, $offset);

        $result = $this->entityManager
            ->createQueryBuilder()
            ->select('library')
            ->from(UserLibrary::class, 'library')
            ->where('library.ownerId = :ownerId')
            ->andWhere('library.status = :status')
            ->setParameter('ownerId', $ownerId)
            ->setParameter('status', UserLibraryStatus::ACTIVE)
            ->orderBy('library.updatedAt', 'DESC')
            ->addOrderBy('library.id', 'ASC')
            ->setMaxResults($limit)
            ->setFirstResult($offset)
            ->getQuery()
            ->getResult();

        return array_values(array_filter($result, static fn (mixed $library): bool => $library instanceof UserLibrary,));
    }

    public function existsByOwnerAndName(string $ownerId, string $name, ?string $excludedLibraryId = null,): bool {

        $queryBuilder = $this->entityManager
            ->createQueryBuilder()
            ->select('COUNT(library.id)')
            ->from(UserLibrary::class, 'library')
            ->where('library.ownerId = :ownerId')
            ->andWhere('LOWER(library.name) = :name')
            ->setParameter('ownerId', $ownerId)
            ->setParameter('name', mb_strtolower(trim($name)));

        if ($excludedLibraryId !== null) {
            $queryBuilder->andWhere('library.id != :excludedId')->setParameter('excludedId', $excludedLibraryId);
        }

        return (int) $queryBuilder->getQuery()->getSingleScalarResult() > 0;
    }

    private function assertPagination(int $limit, int $offset): void
    {
        if ($limit < 1 || $limit > 200) {
            throw new InvalidArgumentException('The library listing limit must be between 1 and 200.',);
        }

        if ($offset < 0) {
            throw new InvalidArgumentException('The library listing offset cannot be negative.',);
        }
    }
}
