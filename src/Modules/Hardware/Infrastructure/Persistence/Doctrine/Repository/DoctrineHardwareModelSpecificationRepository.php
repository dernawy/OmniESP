<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Infrastructure\Persistence\Doctrine\Repository;

use App\Modules\Hardware\Domain\Entity\HardwareModel;
use App\Modules\Hardware\Domain\Entity\HardwareModelSpecification;
use App\Modules\Hardware\Domain\Repository\HardwareModelSpecificationRepositoryInterface;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;



/**
 * Doctrine implementation of the hardware model specification repository.
 *
 * Provides retrieval and persistence operations for the unique technical
 * specification associated with each hardware model.
 *
 * @extends ServiceEntityRepository<HardwareModelSpecification>
 */
final class DoctrineHardwareModelSpecificationRepository extends ServiceEntityRepository implements HardwareModelSpecificationRepositoryInterface
{
    use HardwareRepositoryPersistenceTrait;

    /**
     * Initializes the repository for hardware model specifications.
     */
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, HardwareModelSpecification::class);
    }

    /**
     * Finds a specification by its identifier.
     */
    public function findById(string $id): ?object
    {
        return $this->find($id);
    }

    /**
     * Retrieves all specifications ordered by hardware model name.
     *
     * Hardware models and manufacturers are loaded together to avoid
     * additional queries when displaying the administration listing.
     *
     * @return list<HardwareModelSpecification>
     */
    public function findAll(): array
    {
        $specifications = $this->createQueryBuilder('specification')
            ->innerJoin('specification.hardwareModel', 'hardwareModel')
            ->addSelect('hardwareModel')
            ->innerJoin('hardwareModel.manufacturer', 'manufacturer')
            ->addSelect('manufacturer')
            ->orderBy('hardwareModel.name', 'ASC')
            ->getQuery()
            ->getResult();

        return array_values(array_filter($specifications, static fn (mixed $specification): bool => $specification instanceof HardwareModelSpecification));
    }

    /**
     * Retrieves the unique specification belonging to a hardware model.
     */
    public function findByHardwareModel(HardwareModel $hardwareModel,): ?HardwareModelSpecification {

        $specification = $this->findOneBy(['hardwareModel' => $hardwareModel,]);

        return $specification instanceof HardwareModelSpecification ? $specification : null;
    }
}
