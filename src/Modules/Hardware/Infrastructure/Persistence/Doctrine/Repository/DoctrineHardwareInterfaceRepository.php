<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Infrastructure\Persistence\Doctrine\Repository;

use App\Modules\Hardware\Domain\Entity\HardwareInterface;
use App\Modules\Hardware\Domain\Entity\HardwareModel;
use App\Modules\Hardware\Domain\Repository\HardwareInterfaceRepositoryInterface;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Doctrine implementation of the hardware interface repository.
 *
 * Hardware models are fetched together with their interfaces to make
 * administration listings efficient.
 *
 * @extends ServiceEntityRepository<HardwareInterface>
 */
final class DoctrineHardwareInterfaceRepository extends ServiceEntityRepository implements HardwareInterfaceRepositoryInterface
{
    use HardwareRepositoryPersistenceTrait;

    /**
     * Initializes the repository for hardware interfaces.
     */
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, HardwareInterface::class);
    }

    /**
     * Retrieves all hardware interfaces.
     *
     * Results are ordered by hardware model name and interface code.
     *
     * @return list<HardwareInterface>
     */
    public function findAll(): array
    {
        $interfaces = $this->createQueryBuilder('hardwareInterface')
            ->innerJoin('hardwareInterface.hardwareModel', 'hardwareModel')
            ->addSelect('hardwareModel')
            ->orderBy('hardwareModel.name', 'ASC')
            ->addOrderBy('hardwareInterface.code', 'ASC')
            ->getQuery()
            ->getResult();

        return array_values(array_filter($interfaces, static fn (mixed $interface): bool => $interface instanceof HardwareInterface));
    }

    /**
     * Retrieves interfaces belonging to the specified hardware model.
     *
     * Both active and inactive interfaces are returned.
     *
     * @return list<HardwareInterface>
     */
    public function findByModel(HardwareModel $model): array
    {
        $interfaces = $this->createQueryBuilder('hardwareInterface')
            ->innerJoin('hardwareInterface.hardwareModel', 'hardwareModel')
            ->addSelect('hardwareModel')
            ->andWhere('hardwareInterface.hardwareModel = :model')
            ->setParameter('model', $model)
            ->orderBy('hardwareInterface.code', 'ASC')
            ->getQuery()
            ->getResult();

        return array_values(array_filter($interfaces, static fn (mixed $interface): bool => $interface instanceof HardwareInterface));
    }

    /**
     * Finds a hardware interface by UUID.
     */
    public function findById(string $id): ?HardwareInterface
    {
        $interface = $this->find($id);

        return $interface instanceof HardwareInterface ? $interface : null;
    }
}
