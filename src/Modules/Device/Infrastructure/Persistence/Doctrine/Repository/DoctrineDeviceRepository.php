<?php

declare(strict_types=1);

namespace App\Modules\Device\Infrastructure\Persistence\Doctrine\Repository;

use App\Modules\Device\Domain\Entity\Device;
use App\Modules\Device\Domain\Enum\DeviceStatus;
use App\Modules\Device\Domain\Repository\DeviceRepositoryInterface;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\DBAL\LockMode;

/**
 * Doctrine implementation of the logical device repository.
 */
final readonly class DoctrineDeviceRepository implements DeviceRepositoryInterface
{
    public function __construct(private EntityManagerInterface $entityManager,) {
    }

    /**
     * Finds a device by its UUID.
     */
    public function findById(string $id): ?Device
    {
        $device = $this->entityManager->find(Device::class, $id);

        return $device instanceof Device ? $device : null;
    }

    public function findByIdForUpdate(string $id): ?Device
    {
        if (!$this->entityManager->getConnection()->isTransactionActive()) throw new \LogicException('A transaction is required to lock a device.');
        $device = $this->entityManager->find(Device::class, $id, LockMode::PESSIMISTIC_WRITE);
        return $device instanceof Device ? $device : null;
    }

    public function countByProject(string $projectId): int
    {
        return (int) $this->entityManager->createQueryBuilder()->select('COUNT(device.id)')
            ->from(Device::class, 'device')->where('device.projectId = :projectId')
            ->setParameter('projectId', $projectId)->getQuery()->getSingleScalarResult();
    }

    /**
     * Finds a device only when it belongs to the specified project.
     */
    public function findByIdAndProject(string $deviceId, string $projectId): ?Device {

        $device = $this->entityManager
            ->getRepository(Device::class)
            ->findOneBy(['id' => $deviceId, 'projectId' => $projectId,]);

        return $device instanceof Device ? $device : null;
    }

    /**
     * Returns all devices belonging to a project, ordered by creation date.
     *
     * @return list<Device>
     */
    public function findByProject(string $projectId): array
    {
        return $this->entityManager
            ->getRepository(Device::class)
            ->findBy(['projectId' => $projectId], ['createdAt' => 'ASC']);
    }

    /**
     * Returns active devices belonging to a project.
     *
     * @return list<Device>
     */
    public function findActiveByProject(string $projectId): array
    {
        return $this->entityManager
            ->getRepository(Device::class)
            ->findBy(['projectId' => $projectId, 'status' => DeviceStatus::ACTIVE,], ['createdAt' => 'ASC']);
    }

    /**
     * Persists a device.
     */
    public function save(Device $device): void
    {
        $this->entityManager->persist($device);
        $this->entityManager->flush();
    }

    /**
     * Removes a device.
     */
    public function remove(Device $device): void
    {
        $this->entityManager->remove($device);
        $this->entityManager->flush();
    }

    /**
     * Returns devices ordered by creation date, newest first.
     *
     * Pagination is performed by Doctrine so the application does not
     * need to load the entire device collection into memory.
     *
     * @param int $limit Maximum number of devices to return.
     * @param int $offset Number of devices to skip.
     *
     * @return list<Device>
     *
     * @throws \InvalidArgumentException When the limit or offset is invalid.
     */
    public function findAllOrderedByCreatedAt(int $limit = 50, int $offset = 0,): array {

        if ($limit < 1 || $limit > 100) {
            throw new \InvalidArgumentException('The device listing limit must be between 1 and 100.');
        }

        if ($offset < 0) {
            throw new \InvalidArgumentException('The device listing offset cannot be negative.');
        }

        return $this->entityManager
            ->createQueryBuilder()
            ->select('device')
            ->from(Device::class, 'device')
            ->orderBy('device.createdAt', 'DESC')
            ->addOrderBy('device.id', 'ASC')
            ->setMaxResults($limit)
            ->setFirstResult($offset)
            ->getQuery()
            ->getResult();
    }
}
