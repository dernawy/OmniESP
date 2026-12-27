<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Infrastructure\Persistence\Doctrine\Repository;

use App\Modules\Hardware\Domain\Entity\HardwareComponentConnection;
use App\Modules\Hardware\Domain\Repository\HardwareComponentConnectionRepositoryInterface;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Doctrine implementation of the hardware component connection repository.
 *
 * This repository handles persistence and retrieval of hardware component
 * connection records. Domain validation and business rules remain in the
 * domain entities and application services.
 *
 * The shared HardwareRepositoryPersistenceTrait continues to provide
 * the common save and remove operations.
 *
 * @extends ServiceEntityRepository<HardwareComponentConnection>
 */
final class DoctrineHardwareComponentConnectionRepository extends ServiceEntityRepository implements HardwareComponentConnectionRepositoryInterface
{
    use HardwareRepositoryPersistenceTrait;

    /**
     * Initializes the repository for HardwareComponentConnection entities.
     *
     * @param ManagerRegistry $registry Doctrine manager registry.
     */
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, HardwareComponentConnection::class);
    }

    /**
     * Finds a component connection using its identifier.
     *
     * @param string $id The connection UUID.
     *
     * @return HardwareComponentConnection|null The matching connection,
     *                                           or null if it does not exist.
     */
    public function findById(string $id): ?object
    {
        return $this->find($id);
    }

    /**
     * Retrieves all component connections, including inactive records.
     *
     * Records are ordered by their creation date, newest first.
     *
     * @return list<HardwareComponentConnection>
     */
    public function findAll(): array
    {
        /** @var list<HardwareComponentConnection> $connections */
        $connections = $this->findBy([], ['createdAt' => 'DESC']);

        return $connections;
    }
}
