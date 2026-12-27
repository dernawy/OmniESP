<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Infrastructure\Persistence\Doctrine\Repository;

use App\Modules\Hardware\Domain\Entity\HardwareComponent;
use App\Modules\Hardware\Domain\Entity\HardwareManufacturer;
use App\Modules\Hardware\Domain\Repository\HardwareManufacturerRepositoryInterface;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

final class DoctrineHardwareManufacturerRepository extends ServiceEntityRepository implements HardwareManufacturerRepositoryInterface
{
    use HardwareRepositoryPersistenceTrait;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, HardwareManufacturer::class);
    }

    /**
     * Finds a hardware component by its unique identifier.
     *
     * @param string $id The component UUID.
     *
     * @return HardwareManufacturer|null The matching component, or null if not found.
     */
    public function findById(string $id): ?HardwareManufacturer
    {
        $entity = $this->find($id);
        return $entity instanceof HardwareManufacturer ? $entity : null;
    }

    /**
     * Finds a hardware component by its normalized code.
     *
     * The code is trimmed and converted to lowercase before searching.
     *
     * @param string $code The hardware component code.
     *
     * @return HardwareManufacturer|null The matching component, or null if not found.
     */
    public function findByCode(string $code): ?HardwareManufacturer
    {

        $entity = $this->findOneBy(['code' => strtolower(trim($code)),]);

        return $entity instanceof HardwareManufacturer ? $entity : null;
    }

    public function findAllActive(): array
    {
        return $this->findBy(['active' => true], ['name' => 'ASC']);
    }

    /**
     * Returns all manufacturers ordered by name.
     *
     * @return list<HardwareManufacturer>
     */
    public function findAll(): array
    {
        /** @var list<HardwareManufacturer> $manufacturers */
        $manufacturers = $this->findBy([], ['name' => 'ASC']);

        return $manufacturers;
    }
}
