<?php

declare(strict_types=1);

namespace App\Modules\ProjectConfiguration\Infrastructure\Persistence\Doctrine\Repository;

use App\Modules\ProjectConfiguration\Domain\Entity\ProjectCommunicationConnection;
use App\Modules\ProjectConfiguration\Domain\Repository\ProjectCommunicationConnectionRepositoryInterface;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Doctrine implementation of the project communication connection repository.
 */
final readonly class DoctrineProjectCommunicationConnectionRepository implements ProjectCommunicationConnectionRepositoryInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * Finds a communication connection by its UUID.
     */
    public function findById(string $id): ?ProjectCommunicationConnection
    {
        $connection = $this->entityManager
            ->getRepository(ProjectCommunicationConnection::class)
            ->find($id);

        return $connection instanceof ProjectCommunicationConnection
            ? $connection
            : null;
    }

    /**
     * Finds all communication connections belonging to a project.
     *
     * @return list<ProjectCommunicationConnection>
     */
    public function findByProject(string $projectId): array
    {
        /** @var list<ProjectCommunicationConnection> $connections */
        $connections = $this->entityManager
            ->getRepository(ProjectCommunicationConnection::class)
            ->findBy(
                ['projectId' => $projectId],
                ['createdAt' => 'ASC'],
            );

        return $connections;
    }

    /**
     * Finds a connection between two devices in a project.
     *
     * Source and target device order is significant.
     */
    public function findByProjectAndDevices(
        string $projectId,
        string $sourceDeviceId,
        string $targetDeviceId,
    ): ?ProjectCommunicationConnection {
        $connection = $this->entityManager
            ->getRepository(ProjectCommunicationConnection::class)
            ->findOneBy([
                'projectId' => $projectId,
                'sourceDeviceId' => $sourceDeviceId,
                'targetDeviceId' => $targetDeviceId,
            ]);

        return $connection instanceof ProjectCommunicationConnection
            ? $connection
            : null;
    }

    /**
     * Persists a communication connection.
     */
    public function save(ProjectCommunicationConnection $connection): void
    {
        $this->entityManager->persist($connection);
        $this->entityManager->flush();
    }

    /**
     * Removes a communication connection.
     */
    public function remove(ProjectCommunicationConnection $connection): void
    {
        $this->entityManager->remove($connection);
        $this->entityManager->flush();
    }
}
