<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Infrastructure\Persistence\Doctrine\Repository;

use App\Modules\Hardware\Domain\Entity\DeviceHardwareAssignment;
use App\Modules\Hardware\Domain\Repository\DeviceHardwareAssignmentRepositoryInterface;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineDeviceHardwareAssignmentRepository implements DeviceHardwareAssignmentRepositoryInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function findById(string $id): ?DeviceHardwareAssignment
    {
        return $this->entityManager
            ->getRepository(DeviceHardwareAssignment::class)
            ->find($id);
    }

    public function findByDeviceId(string $deviceId): ?DeviceHardwareAssignment
    {
        return $this->entityManager
            ->getRepository(DeviceHardwareAssignment::class)
            ->findOneBy([
                'deviceId' => $deviceId,
            ]);
    }

    public function findByProjectId(string $projectId): array
    {
        return $this->entityManager
            ->getRepository(DeviceHardwareAssignment::class)
            ->findBy(
                ['projectId' => $projectId],
                ['createdAt' => 'ASC'],
            );
    }

    public function save(DeviceHardwareAssignment $assignment): void
    {
        $this->entityManager->persist($assignment);
        $this->entityManager->flush();
    }

    public function remove(DeviceHardwareAssignment $assignment): void
    {
        $this->entityManager->remove($assignment);
        $this->entityManager->flush();
    }
}
