<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Infrastructure\Persistence\Doctrine\Repository;

use App\Modules\Hardware\Domain\Entity\HardwareResourceAllocation;
use App\Modules\Hardware\Domain\Repository\HardwareResourceAllocationRepositoryInterface;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

final class DoctrineHardwareResourceAllocationRepository extends ServiceEntityRepository implements HardwareResourceAllocationRepositoryInterface
{
    use HardwareRepositoryPersistenceTrait;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, HardwareResourceAllocation::class);
    }

    public function findById(string $id): ?object
    {
        return $this->find($id);
    }
}
