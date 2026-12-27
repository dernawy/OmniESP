<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Application\Service\Admin;

use App\Modules\Hardware\Application\DTO\HardwareComponentConnectionAdminData;
use App\Modules\Hardware\Domain\Entity\HardwareComponentConnection;
use App\Modules\Hardware\Domain\Repository\HardwareComponentConnectionRepositoryInterface;
use DomainException;

/**
 * Handles administration operations for hardware component connections.
 *
 * This service coordinates application-level operations while delegating
 * persistence to the repository and business-rule enforcement to the
 * HardwareComponentConnection domain entity.
 */
final readonly class HardwareComponentConnectionAdminService
{
    public function __construct(
        private HardwareComponentConnectionRepositoryInterface $connectionRepository,) {
    }

    /**
     * Creates and persists a component connection.
     *
     * The entity constructor remains responsible for enforcing domain
     * invariants, including model/interface ownership and signal rules.
     *
     * @throws DomainException When required form data is missing.
     */
    public function create(HardwareComponentConnectionAdminData $data,): HardwareComponentConnection {

        if ($data->component === null || $data->hardwareModel === null || $data->connectionType === null) {
            throw new DomainException('The component, hardware model, and connection type are required.');
        }

        $connection = new HardwareComponentConnection(component: $data->component, hardwareModel: $data->hardwareModel, connectionType: $data->connectionType, hardwareInterface: $data->hardwareInterface, signals: $data->signals, requiresPhysicalPins: $data->requiresPhysicalPins, notes: $data->notes,);

        if (!$data->active) {
            $connection->deactivate();
        }

        $this->connectionRepository->save($connection);

        return $connection;
    }

    /**
     * Updates the mutable connection configuration.
     *
     * The component and hardware model are immutable associations. The
     * submitted DTO values for those associations are therefore not used
     * when updating an existing connection.
     */
    public function update(HardwareComponentConnection $connection, HardwareComponentConnectionAdminData $data,): void {

        if ($data->connectionType === null) {
            throw new DomainException('A connection type is required.');
        }

        $connection->updateConnection(connectionType: $data->connectionType, hardwareInterface: $data->hardwareInterface, signals: $data->signals, requiresPhysicalPins: $data->requiresPhysicalPins, notes: $data->notes,);

        $this->synchronizeActivation($connection, $data->active);

        $this->connectionRepository->save($connection);
    }

    /**
     * Retrieves all component connections for administration.
     *
     * Active and inactive records are included. This allows administrators
     * to inspect the complete catalog and manage inactive connections.
     *
     * The repository contract declares the expected entity type. The
     * runtime checks provide an additional safeguard against an incorrectly
     * configured repository implementation.
     *
     * @return list<HardwareComponentConnection>
     *
     * @throws DomainException When the repository returns an unexpected type.
     */
    public function findAll(): array
    {
        $connections = $this->connectionRepository->findAll();

        foreach ($connections as $connection) {
            if (!$connection instanceof HardwareComponentConnection) {
                throw new DomainException('The repository returned an unexpected entity type for a component connection.');
            }
        }

        return $connections;
    }

    /**
     * Finds a component connection by its identifier.
     *
     * @throws DomainException When the repository returns an unexpected type.
     */
    public function findById(string $id): ?HardwareComponentConnection
    {
        $entity = $this->connectionRepository->findById($id);

        if ($entity === null) {
            return null;
        }

        if (!$entity instanceof HardwareComponentConnection) {
            throw new DomainException('The repository returned an unexpected entity type for a component connection.');
        }

        return $entity;
    }

    /**
     * Synchronizes the entity activation state with the submitted value.
     */
    private function synchronizeActivation(HardwareComponentConnection $connection, bool $active,): void {

        if ($active && !$connection->isActive()) {
            $connection->activate();

            return;
        }

        if (!$active && $connection->isActive()) {
            $connection->deactivate();
        }
    }
}
