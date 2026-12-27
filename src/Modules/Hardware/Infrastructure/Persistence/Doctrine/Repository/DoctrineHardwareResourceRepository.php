<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Infrastructure\Persistence\Doctrine\Repository;

use App\Modules\Hardware\Domain\Entity\HardwareModel;
use App\Modules\Hardware\Domain\Entity\HardwareResource;
use App\Modules\Hardware\Domain\Repository\HardwareResourceRepositoryInterface;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Doctrine implementation of the hardware resource repository.
 *
 * Provides resource persistence, lookup and retrieval operations.
 * Common persistence operations are delegated to the shared
 * HardwareRepositoryPersistenceTrait.
 *
 * @extends ServiceEntityRepository<HardwareResource>
 */
final class DoctrineHardwareResourceRepository extends ServiceEntityRepository implements HardwareResourceRepositoryInterface
{
    use HardwareRepositoryPersistenceTrait;

    /**
     * Initializes the repository for HardwareResource entities.
     */
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, HardwareResource::class);
    }

    /**
     * Finds a hardware resource using its identifier.
     *
     * @param string $id The resource UUID.
     *
     * @return HardwareResource|null The matching resource, or null.
     */
    public function findById(string $id): ?HardwareResource
    {
        $entity = $this->find($id);

        return $entity instanceof HardwareResource ? $entity : null;
    }

    /**
     * Finds a resource by its normalized code and hardware model.
     *
     * Resource codes are normalized to uppercase, consistently
     * with the HardwareResource domain entity.
     *
     * @param string $code The resource code.
     * @param HardwareModel $model The owning hardware model.
     *
     * @return HardwareResource|null The matching resource, or null.
     */
    public function findByCodeAndModel(string $code, HardwareModel $model,): ?HardwareResource {

        $normalizedCode = strtoupper(trim($code));

        $entity = $this->findOneBy(['code' => $normalizedCode, 'hardwareModel' => $model,]);

        return $entity instanceof HardwareResource ? $entity : null;
    }

    /**
     * Retrieves every registered hardware resource.
     *
     * Both active and inactive resources are included so administrators
     * can inspect and manage the complete resource catalog.
     *
     * Results are ordered alphabetically by resource name and code.
     *
     * @return list<HardwareResource>
     */
    public function findAll(): array
    {
        /** @var list<HardwareResource> $resources */
        $resources = $this->findBy([], ['name' => 'ASC', 'code' => 'ASC',]);

        return $resources;
    }

    /**
     * Retrieves active resources belonging to a hardware model.
     *
     * Results are ordered alphabetically by name.
     *
     * @return list<HardwareResource>
     */
    public function findActiveByModel(HardwareModel $model): array
    {
        /** @var list<HardwareResource> $resources */
        $resources = $this->findBy(['hardwareModel' => $model, 'active' => true,], ['name' => 'ASC',]);

        return $resources;
    }
}
