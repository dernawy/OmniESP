<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Application\Service\Admin;

use App\Modules\Hardware\Application\DTO\HardwareInterfaceAdminData;
use App\Modules\Hardware\Domain\Entity\HardwareInterface;
use App\Modules\Hardware\Domain\Entity\HardwareModel;
use App\Modules\Hardware\Domain\Repository\HardwareInterfaceRepositoryInterface;
use DomainException;

/**
 * Provides application operations for hardware interface administration.
 *
 * Hardware interfaces belong to individual hardware models.
 * Their model association, code, interface type and hardware peripheral
 * classification are immutable after creation.
 *
 * Mutable descriptive and technical information is managed through
 * the domain entity's updateDetails() method.
 */
final readonly class HardwareInterfaceAdminService
{
    public function __construct(private HardwareInterfaceRepositoryInterface $interfaceRepository,) {
    }

    /**
     * Creates and persists a hardware interface.
     *
     * @throws DomainException When required data is missing or an
     *                         interface code already exists.
     */
    public function create(HardwareInterfaceAdminData $data,): HardwareInterface {

        if ($data->hardwareModel === null || $data->type === null) {
            throw new DomainException('The hardware model and interface type are required.');
        }

        $normalizedCode = strtoupper(trim($data->code));

        if ($normalizedCode === '') {
            throw new DomainException('An interface code is required.');
        }

        $this->assertCodeIsAvailable($normalizedCode, $data->hardwareModel);

        $interface = new HardwareInterface(
            hardwareModel: $data->hardwareModel,
            code: $normalizedCode,
            type: $data->type,
            name: $data->name,
            description: $data->description,
            maximumFrequencyHz: $data->maximumFrequencyHz,
            hardwarePeripheral: $data->hardwarePeripheral,
            supportsMultipleDevices: $data->supportsMultipleDevices,
        );

        if (!$data->active) {
            $interface->deactivate();
        }

        $this->interfaceRepository->save($interface);

        return $interface;
    }

    /**
     * Updates the mutable details of an existing hardware interface.
     *
     * The hardware model, interface code, interface type and peripheral
     * classification are immutable and are deliberately not modified.
     */
    public function update(HardwareInterface $interface, HardwareInterfaceAdminData $data,): void {

        $interface->updateDetails(name: $data->name, description: $data->description, maximumFrequencyHz: $data->maximumFrequencyHz, supportsMultipleDevices: $data->supportsMultipleDevices,);

        $this->synchronizeActivation($interface, $data->active);

        $this->interfaceRepository->save($interface);
    }

    /**
     * Retrieves all hardware interfaces for administration.
     *
     * @return list<HardwareInterface>
     */
    public function findAll(): array
    {
        return $this->interfaceRepository->findAll();
    }

    /**
     * Retrieves interfaces belonging to a specific hardware model.
     *
     * @return list<HardwareInterface>
     */
    public function findByModel(HardwareModel $model): array
    {
        return $this->interfaceRepository->findByModel($model);
    }

    /**
     * Finds a hardware interface by its identifier.
     */
    public function findById(string $id): ?HardwareInterface
    {
        return $this->interfaceRepository->findById($id);
    }

    /**
     * Checks interface-code uniqueness within a hardware model.
     *
     * The database unique constraint remains the final protection
     * against concurrent duplicate insertions.
     *
     * @throws DomainException When the code already exists.
     */
    private function assertCodeIsAvailable(string $code, HardwareModel $model,): void {

        foreach ($this->interfaceRepository->findByModel($model) as $existingInterface) {
            if ($existingInterface->getCode() === $code) {
                throw new DomainException(
                    sprintf('An interface with code "%s" already exists for this hardware model.', $code)
                );
            }
        }
    }

    /**
     * Synchronizes the activation state of the interface.
     */
    private function synchronizeActivation(HardwareInterface $interface, bool $active,): void {

        if ($active && !$interface->isActive()) {
            $interface->activate();

            return;
        }

        if (!$active && $interface->isActive()) {
            $interface->deactivate();
        }
    }
}
