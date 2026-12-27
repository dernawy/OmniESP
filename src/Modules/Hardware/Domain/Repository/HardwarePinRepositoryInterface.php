<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Domain\Repository;

use App\Modules\Hardware\Domain\Entity\HardwareModel;
use App\Modules\Hardware\Domain\Entity\HardwarePin;

/**
 * Defines persistence operations for hardware pins.
 *
 * Pins belong to individual hardware models.
 */
interface HardwarePinRepositoryInterface extends HardwareRecordRepositoryInterface
{
    /**
     * Finds a pin by identifier within a hardware model.
     */
    public function findByIdentifierAndModel(string $identifier, HardwareModel $model,): ?HardwarePin;

    /**
     * Retrieves all hardware pins, including inactive pins.
     *
     * @return list<HardwarePin>
     */
    public function findAll(): array;

    /**
     * Retrieves pins belonging to a specific hardware model.
     *
     * Active and inactive pins are included.
     *
     * @return list<HardwarePin>
     */
    public function findByModel(HardwareModel $model): array;
}
