<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Domain\Repository;

use App\Modules\Hardware\Domain\Entity\HardwareManufacturer;

interface HardwareManufacturerRepositoryInterface
{
    public function save(HardwareManufacturer $manufacturer): void;

    public function remove(HardwareManufacturer $manufacturer): void;

    public function findById(string $id): ?HardwareManufacturer;

    public function findByCode(string $code): ?HardwareManufacturer;

    /** @return list<HardwareManufacturer> */
    public function findAllActive(): array;

    /**
     * Returns all manufacturers, including inactive entries.
     *
     * @return list<HardwareManufacturer>
     */
    public function findAll(): array;
}
