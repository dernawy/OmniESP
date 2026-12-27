<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Domain\Repository;

use App\Modules\Hardware\Domain\Entity\HardwareFamily;
use App\Modules\Hardware\Domain\Entity\HardwareManufacturer;
use App\Modules\Hardware\Domain\Entity\HardwareModel;

interface HardwareModelRepositoryInterface
{
    public function save(HardwareModel $model): void;

    public function remove(HardwareModel $model): void;

    public function findById(string $id): ?HardwareModel;

    /** @return list<HardwareModel> */
    public function findAllActive(): array;

    /** @return list<HardwareModel> */
    public function findActiveByFamily(HardwareFamily $family): array;

    /** @return list<HardwareModel> */
    public function findActiveByManufacturer(HardwareManufacturer $manufacturer): array;

    /**
     * Returns all hardware models, including inactive models.
     *
     * @return list<HardwareModel>
     */
    public function findAll(): array;

    /**
     * Finds a model by manufacturer and manufacturer-specific model code.
     *
     * @param HardwareManufacturer $manufacturer Manufacturer.
     * @param string $modelCode Manufacturer-specific model identifier.
     */
    public function findByManufacturerAndModelCode(HardwareManufacturer $manufacturer, string $modelCode): ?HardwareModel;
}
