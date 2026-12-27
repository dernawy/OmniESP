<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Domain\Repository;

/**
 * Defines basic persistence operations for Hardware records.
 *
 * @template T of object
 */
interface HardwareRecordRepositoryInterface
{
    /** @param T $entity */
    public function save(object $entity): void;

    /** @param T $entity */
    public function remove(object $entity): void;

    /** @return T|null */
    public function findById(string $id): ?object;
}
