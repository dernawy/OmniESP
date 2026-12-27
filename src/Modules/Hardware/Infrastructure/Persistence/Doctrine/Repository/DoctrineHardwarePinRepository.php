<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Infrastructure\Persistence\Doctrine\Repository;

use App\Modules\Hardware\Domain\Entity\HardwareModel;
use App\Modules\Hardware\Domain\Entity\HardwarePin;
use App\Modules\Hardware\Domain\Repository\HardwarePinRepositoryInterface;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Doctrine implementation of the hardware pin repository.
 *
 * Provides pin persistence and retrieval operations.
 * Common save and remove operations are handled by the shared
 * HardwareRepositoryPersistenceTrait.
 *
 * @extends ServiceEntityRepository<HardwarePin>
 */
final class DoctrineHardwarePinRepository extends ServiceEntityRepository implements HardwarePinRepositoryInterface
{
    use HardwareRepositoryPersistenceTrait;

    /**
     * Initializes the repository for HardwarePin entities.
     */
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, HardwarePin::class);
    }

    /**
     * Finds a hardware pin using its identifier.
     */
    public function findById(string $id): ?object
    {
        return $this->find($id);
    }

    /**
     * Finds a pin by its normalized identifier and hardware model.
     */
    public function findByIdentifierAndModel(string $identifier, HardwareModel $model,): ?HardwarePin {

        $normalizedIdentifier = strtoupper(trim($identifier));

        $entity = $this->findOneBy(['identifier' => $normalizedIdentifier, 'hardwareModel' => $model,]);

        return $entity instanceof HardwarePin ? $entity : null;
    }

    /**
     * Retrieves every registered hardware pin.
     *
     * Both active and inactive pins are included.
     *
     * @return list<HardwarePin>
     */
    public function findAll(): array
    {
        $pins = $this->createQueryBuilder('hardwarePin')
            ->innerJoin('hardwarePin.hardwareModel', 'hardwareModel')
            ->addSelect('hardwareModel')
            ->orderBy('hardwareModel.name', 'ASC')
            ->addOrderBy('hardwarePin.identifier', 'ASC')
            ->getQuery()
            ->getResult();

        return array_values(array_filter($pins, static fn (mixed $pin): bool => $pin instanceof HardwarePin));
    }

    /**
     * Retrieves pins belonging to one hardware model.
     *
     * The hardware model is fetched together with its pins.
     * Results are ordered by pin identifier.
     *
     * @return list<HardwarePin>
     */
    public function findByModel(HardwareModel $model): array
    {
        $pins = $this->createQueryBuilder('hardwarePin')
            ->innerJoin('hardwarePin.hardwareModel', 'hardwareModel')
            ->addSelect('hardwareModel')
            ->andWhere('hardwarePin.hardwareModel = :model')
            ->setParameter('model', $model)
            ->orderBy('hardwarePin.identifier', 'ASC')
            ->getQuery()
            ->getResult();

        return array_values(array_filter($pins, static fn (mixed $pin): bool => $pin instanceof HardwarePin));
    }
}
