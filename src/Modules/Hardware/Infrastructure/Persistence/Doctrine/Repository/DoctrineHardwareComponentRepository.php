<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Infrastructure\Persistence\Doctrine\Repository;

use App\Modules\Hardware\Domain\Entity\HardwareComponent;
use App\Modules\Hardware\Domain\Repository\HardwareComponentRepositoryInterface;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

final class DoctrineHardwareComponentRepository extends ServiceEntityRepository implements HardwareComponentRepositoryInterface
{
    use HardwareRepositoryPersistenceTrait;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, HardwareComponent::class);
    }

    /**
     * Finds a hardware component by its unique identifier.
     *
     * @param string $id The component UUID.
     *
     * @return HardwareComponent|null The matching component, or null if not found.
     */
    public function findById(string $id): ?HardwareComponent
    {
        $entity = $this->find($id);
        return $entity instanceof HardwareComponent ? $entity : null;
    }

    /**
     * Finds a hardware component by its normalized code.
     *
     * The code is trimmed and converted to lowercase before searching.
     *
     * @param string $code The hardware component code.
     *
     * @return HardwareComponent|null The matching component, or null if not found.
     */
    public function findByCode(string $code): ?HardwareComponent
    {
        $entity = $this->findOneBy(['code' => strtolower(trim($code)),]);

        return $entity instanceof HardwareComponent ? $entity : null;
    }

    public function findAllActive(): array
    {
        return $this->findBy(['active' => true], ['name' => 'ASC']);
    }
}
