<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Infrastructure\Persistence\Doctrine\Repository;

use App\Modules\Hardware\Domain\Entity\HardwareFamily;
use App\Modules\Hardware\Domain\Entity\HardwareManufacturer;
use App\Modules\Hardware\Domain\Entity\HardwareModel;
use App\Modules\Hardware\Domain\Repository\HardwareModelRepositoryInterface;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

final class DoctrineHardwareModelRepository extends ServiceEntityRepository implements HardwareModelRepositoryInterface
{
    use HardwareRepositoryPersistenceTrait;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, HardwareModel::class);
    }

    /**
     * Finds a hardware component by its unique identifier.
     *
     * @param string $id The component UUID.
     *
     * @return HardwareModel|null The matching component, or null if not found.
     */
    public function findById(string $id): ?HardwareModel
    {
        $entity = $this->find($id);
        return $entity instanceof HardwareModel ? $entity : null;
    }

    public function findAllActive(): array
    {
        return $this->findBy(['isActive' => true], ['name' => 'ASC']);
    }

    public function findActiveByFamily(HardwareFamily $family): array
    {
        return $this->findBy(['family' => $family, 'isActive' => true], ['name' => 'ASC'],);
    }

    public function findActiveByManufacturer(HardwareManufacturer $manufacturer): array
    {
        return $this->findBy(['manufacturer' => $manufacturer, 'isActive' => true], ['name' => 'ASC'],);
    }

    /**
     * Returns all models, including inactive catalog entries.
     *
     * Models are ordered by manufacturer and model name.
     *
     * @return list<HardwareModel>
     */
    public function findAll(): array
    {
        /** @var list<HardwareModel> $models */
        $models = $this->findBy([], ['name' => 'ASC',]);

        return $models;
    }

    /**
     * Finds an existing model using its manufacturer and model code.
     *
     * The manufacturer-specific model code is unique only within
     * the manufacturer's catalog.
     */
    public function findByManufacturerAndModelCode(HardwareManufacturer $manufacturer, string $modelCode): ?HardwareModel {
        $model = $this->findOneBy(['manufacturer' => $manufacturer, 'modelCode' => trim($modelCode),]);

        return $model instanceof HardwareModel ? $model : null;
    }
}
