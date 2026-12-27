<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Domain\Repository;

use App\Modules\Hardware\Domain\Entity\HardwareFamily;

interface HardwareFamilyRepositoryInterface
{
    public function save(HardwareFamily $family): void;

    public function remove(HardwareFamily $family): void;

    public function findById(string $id): ?HardwareFamily;

    public function findByCode(string $code): ?HardwareFamily;

    /** @return list<HardwareFamily> */
    public function findAllActive(): array;

    /**
     * Returns every hardware family, including inactive families,
     * ordered by catalog display order and name.
     *
     * @return list<HardwareFamily>
     */
    public function findAll(): array;
}
