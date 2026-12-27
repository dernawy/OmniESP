<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Infrastructure\Persistence\Doctrine\Repository;

use App\Modules\Hardware\Domain\Entity\HardwareInterfacePinAssignment;
use App\Modules\Hardware\Domain\Repository\HardwareInterfacePinAssignmentRepositoryInterface;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Doctrine repository for hardware interface pin assignments.
 *
 * Provides persistence and retrieval operations for the relationship
 * between a hardware interface and its physical pins.
 *
 * @extends ServiceEntityRepository<HardwareInterfacePinAssignment>
 */
final class DoctrineHardwareInterfacePinAssignmentRepository extends ServiceEntityRepository implements HardwareInterfacePinAssignmentRepositoryInterface
{
    use HardwareRepositoryPersistenceTrait;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, HardwareInterfacePinAssignment::class);
    }

    /**
     * Returns all pin assignments belonging to an interface.
     *
     * The results are ordered by signal name for predictable administration.
     *
     * @return list<HardwareInterfacePinAssignment>
     */
    public function findByInterfaceId(string $interfaceId): array
    {
        $assignments = $this->createQueryBuilder('assignment')
            ->innerJoin('assignment.hardwareInterface', 'hardwareInterface')
            ->addSelect('hardwareInterface')
            ->innerJoin('assignment.hardwarePin', 'hardwarePin')
            ->addSelect('hardwarePin')
            ->where('hardwareInterface.id = :interfaceId')
            ->setParameter('interfaceId', $interfaceId)
            ->orderBy('assignment.signalName', 'ASC')
            ->addOrderBy('hardwarePin.identifier', 'ASC')
            ->getQuery()
            ->getResult();

        return array_values(array_filter($assignments, static fn (mixed $assignment): bool => $assignment instanceof HardwareInterfacePinAssignment));
    }

    /**
     * Finds an assignment by its UUID.
     */
    public function findById(string $id): ?HardwareInterfacePinAssignment
    {
        $assignment = $this->find($id);

        return $assignment instanceof HardwareInterfacePinAssignment ? $assignment : null;
    }
}
