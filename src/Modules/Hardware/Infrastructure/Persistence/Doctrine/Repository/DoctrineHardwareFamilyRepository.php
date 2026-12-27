<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Infrastructure\Persistence\Doctrine\Repository;

use App\Modules\Hardware\Domain\Entity\HardwareComponent;
use App\Modules\Hardware\Domain\Entity\HardwareFamily;
use App\Modules\Hardware\Domain\Entity\HardwareResource;
use App\Modules\Hardware\Domain\Repository\HardwareFamilyRepositoryInterface;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

final class DoctrineHardwareFamilyRepository extends ServiceEntityRepository implements HardwareFamilyRepositoryInterface
{
    use HardwareRepositoryPersistenceTrait;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, HardwareFamily::class);
    }

    /**
     * Finds a hardware component by its normalized code.
     *
     * The code is trimmed and converted to lowercase before searching.
     *
     * @param string $code The hardware component code.
     *
     * @return HardwareFamily|null The matching component, or null if not found.
     */
    public function findById(string $id): ?HardwareFamily
    {
        $entity = $this->find($id);
        return $entity instanceof HardwareFamily ? $entity : null;
    }
    /**
     * Finds a hardware component by its normalized code.
     *
     * The code is trimmed and converted to lowercase before searching.
     *
     * @param string $code The hardware component code.
     *
     * @return HardwareFamily|null The matching component, or null if not found.
     */
    public function findByCode(string $code): ?HardwareFamily
    {

        $entity = $this->findOneBy(['code' => strtolower(trim($code)),]);

        return $entity instanceof HardwareFamily ? $entity : null;
    }

    public function findAllActive(): array
    {
        return $this->findBy(['active' => true], ['sortOrder' => 'ASC', 'name' => 'ASC']);
    }

    /**
     * Returns all hardware families, including inactive families.
     *
     * The ordering remains consistent with the hardware catalog.
     *
     * @return list<HardwareFamily>
     */
    public function findAll(): array
    {
        /** @var list<HardwareFamily> $families */
        $families = $this->findBy([], ['sortOrder' => 'ASC', 'name' => 'ASC',]);

        return $families;
    }
}
