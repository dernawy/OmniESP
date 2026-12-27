<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Domain\Repository;

use App\Modules\Hardware\Domain\Entity\HardwareModel;
use App\Modules\Hardware\Domain\Entity\HardwareModelSpecification;
use App\Modules\Hardware\Domain\Repository\HardwareRecordRepositoryInterface;

/**
 * Defines persistence operations for hardware model specifications.
 *
 * Each hardware model can have only one specification.
 *
 * @extends HardwareRecordRepositoryInterface<HardwareModelSpecification>
 */
interface HardwareModelSpecificationRepositoryInterface extends HardwareRecordRepositoryInterface
{
    /**
     * Retrieves all hardware model specifications.
     *
     * @return list<HardwareModelSpecification>
     */
    public function findAll(): array;

    /**
     * Finds the specification belonging to a hardware model.
     */
    public function findByHardwareModel(HardwareModel $hardwareModel): ?HardwareModelSpecification;
}
