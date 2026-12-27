<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Domain\Repository;

use App\Modules\Hardware\Domain\Entity\HardwareInterface;
use App\Modules\Hardware\Domain\Entity\HardwareModel;

/**
 * Defines persistence operations for hardware interfaces.
 */
interface HardwareInterfaceRepositoryInterface extends HardwareRecordRepositoryInterface
{
    /**
     * Retrieves all hardware interfaces.
     *
     * @return list<HardwareInterface>
     */
    public function findAll(): array;

    /**
     * Retrieves interfaces belonging to one hardware model.
     *
     * Active and inactive interfaces are included.
     *
     * @return list<HardwareInterface>
     */
    public function findByModel(HardwareModel $model): array;

    /**
     * Finds a hardware interface by its UUID.
     */
    public function findById(string $id): ?HardwareInterface;
}
