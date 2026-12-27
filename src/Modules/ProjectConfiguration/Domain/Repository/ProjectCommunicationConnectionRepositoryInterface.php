<?php

declare(strict_types=1);

namespace App\Modules\ProjectConfiguration\Domain\Repository;

use App\Modules\ProjectConfiguration\Domain\Entity\ProjectCommunicationConnection;

/**
 * Defines persistence operations for project communication connections.
 */
interface ProjectCommunicationConnectionRepositoryInterface
{
    /**
     * Finds a communication connection by its UUID.
     */
    public function findById(string $id): ?ProjectCommunicationConnection;

    /**
     * Finds all communication connections belonging to a project.
     *
     * @return list<ProjectCommunicationConnection>
     */
    public function findByProject(string $projectId): array;

    /**
     * Finds an existing connection between two devices in a project.
     *
     * The source and target device order is significant.
     */
    public function findByProjectAndDevices(
        string $projectId,
        string $sourceDeviceId,
        string $targetDeviceId,
    ): ?ProjectCommunicationConnection;

    /**
     * Persists a communication connection.
     */
    public function save(ProjectCommunicationConnection $connection): void;

    /**
     * Removes a communication connection.
     */
    public function remove(ProjectCommunicationConnection $connection): void;
}
