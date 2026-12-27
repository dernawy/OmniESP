<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Domain\Repository;

use App\Modules\Hardware\Domain\Entity\HardwareModel;
use App\Modules\Hardware\Domain\Entity\HardwareResource;

/**
 * Defines persistence operations for hardware resources.
 *
 * Resources are associated with a specific hardware model.
 * Their codes are unique within that model.
 */
interface HardwareResourceRepositoryInterface
{
    /**
     * Persists a hardware resource.
     */
    public function save(HardwareResource $resource): void;

    /**
     * Removes a hardware resource.
     */
    public function remove(HardwareResource $resource): void;

    /**
     * Finds a resource by its identifier.
     */
    public function findById(string $id): ?HardwareResource;

    /**
     * Finds a resource by its code within a specific hardware model.
     */
    public function findByCodeAndModel(string $code, HardwareModel $model,): ?HardwareResource;

    /**
     * Retrieves all resources, including inactive resources.
     *
     * @return list<HardwareResource>
     */
    public function findAll(): array;

    /**
     * Retrieves active resources belonging to a hardware model.
     *
     * @return list<HardwareResource>
     */
    public function findActiveByModel(HardwareModel $model): array;
}
