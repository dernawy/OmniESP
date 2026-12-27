<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Domain\Repository;

use App\Modules\Hardware\Domain\Entity\HardwareInterfacePinAssignment;


interface HardwareInterfacePinAssignmentRepositoryInterface
{

    /**
     * Persists a hardware interface pin assignment.
     */
    public function save(HardwareInterfacePinAssignment $assignment): void;

    /**
     * Removes a hardware interface pin assignment.
     */
    public function remove(HardwareInterfacePinAssignment $assignment): void;

    /**
     * Returns all assignments belonging to a hardware interface.
     *
     * @return list<HardwareInterfacePinAssignment>
     */
    public function findByInterfaceId(string $interfaceId): array;

    /**
     * Finds an assignment by its identifier.
     */
    public function findById(string $id): ?HardwareInterfacePinAssignment;
}
