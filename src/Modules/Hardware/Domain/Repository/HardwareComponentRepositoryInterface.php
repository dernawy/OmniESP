<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Domain\Repository;

use App\Modules\Hardware\Domain\Entity\HardwareComponent;

interface HardwareComponentRepositoryInterface
{
    public function save(HardwareComponent $component): void;

    public function remove(HardwareComponent $component): void;

    public function findById(string $id): ?HardwareComponent;

    public function findByCode(string $code): ?HardwareComponent;

    /** @return list<HardwareComponent> */
    public function findAllActive(): array;
}
