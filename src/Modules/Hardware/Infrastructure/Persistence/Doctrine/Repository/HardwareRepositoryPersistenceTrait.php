<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Infrastructure\Persistence\Doctrine\Repository;


/**
 * Provides common persistence operations for Hardware Doctrine repositories.
 *
 * These operations deliberately do not flush. The application service
 * controls the transaction boundary and decides when changes are flushed.
 */
trait HardwareRepositoryPersistenceTrait
{
    public function save(object $entity): void
    {
        $this->getEntityManager()->persist($entity);
    }

    public function remove(object $entity): void
    {
        $this->getEntityManager()->remove($entity);
    }
}
