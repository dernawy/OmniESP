<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Application\Service\Admin;

use App\Modules\Hardware\Application\DTO\HardwareResourceAdminData;
use App\Modules\Hardware\Domain\Entity\HardwareModel;
use App\Modules\Hardware\Domain\Entity\HardwareResource;
use App\Modules\Hardware\Domain\Repository\HardwareResourceRepositoryInterface;
use DomainException;

/**
 * Provides application operations for hardware resource administration.
 *
 * Resources belong to a specific hardware model. Their model, code, type,
 * and physical associations are immutable after creation.
 */
final readonly class HardwareResourceAdminService
{
    public function __construct(private HardwareResourceRepositoryInterface $resourceRepository,) {
    }

    /**
     * Creates and persists a hardware resource.
     *
     * The resource code is checked within its hardware model because the
     * repository defines uniqueness lookup using both values.
     *
     * @throws DomainException When required form data is missing or the
     *                         resource code already exists for the model.
     */
    public function create(HardwareResourceAdminData $data,): HardwareResource {

        if ($data->hardwareModel === null || $data->type === null || $data->sharingPolicy === null) {
            throw new DomainException('The hardware model, resource type, and sharing policy are required.');
        }

        $normalizedCode = strtoupper(trim($data->code));

        if ($normalizedCode === '') {
            throw new DomainException('A hardware resource code is required.');
        }

        if ($this->resourceRepository->findByCodeAndModel($normalizedCode, $data->hardwareModel) !== null) {

            throw new DomainException(sprintf('A resource with code "%s" already exists for this hardware model.', $normalizedCode));
        }

        $resource = new HardwareResource(hardwareModel: $data->hardwareModel, code: $normalizedCode, name: $data->name, type: $data->type, sharingPolicy: $data->sharingPolicy, hardwarePin: $data->hardwarePin, hardwareInterface: $data->hardwareInterface, capacity: $data->capacity, capacityUnit: $data->capacityUnit, description: $data->description,);

        // The resource unit is managed separately from capacityUnit.
        $resource->setUnit($data->unit);

        if (!$data->active) {
            $resource->deactivate();
        }

        $this->resourceRepository->save($resource);

        return $resource;
    }

    /**
     * Updates the mutable details of an existing hardware resource.
     *
     * The model, code, type, hardware pin, and hardware interface are
     * immutable and are deliberately not taken from the submitted DTO.
     */
    public function update(HardwareResource $resource, HardwareResourceAdminData $data,): void {

        if ($data->sharingPolicy === null) {
            throw new DomainException('A resource sharing policy is required.');
        }

        $resource->updateDetails(name: $data->name, sharingPolicy: $data->sharingPolicy, capacity: $data->capacity, capacityUnit: $data->capacityUnit, description: $data->description,);

        // Unit is a separate mutable property in the domain entity.
        $resource->setUnit($data->unit);

        $this->synchronizeActivation($resource, $data->active);

        $this->resourceRepository->save($resource);
    }

    /**
     * Finds a hardware resource by its identifier.
     */
    public function findById(string $id): ?HardwareResource
    {
        return $this->resourceRepository->findById($id);
    }

    /**
     * Retrieves all hardware resources for administration.
     *
     * Includes active and inactive resources.
     *
     * @return list<HardwareResource>
     */
    public function findAll(): array
    {
        return $this->resourceRepository->findAll();
    }

    /**
     * Returns active resources associated with a hardware model.
     *
     * @return list<HardwareResource>
     */
    public function findActiveByModel(HardwareModel $hardwareModel,): array {

        return $this->resourceRepository->findActiveByModel($hardwareModel);
    }

    /**
     * Synchronizes the entity activation state with the submitted value.
     */
    private function synchronizeActivation(HardwareResource $resource, bool $active,): void {

        if ($active && !$resource->isActive()) {
            $resource->activate();

            return;
        }

        if (!$active && $resource->isActive()) {
            $resource->deactivate();
        }
    }
}
