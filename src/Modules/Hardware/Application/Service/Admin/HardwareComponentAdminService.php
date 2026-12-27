<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Application\Service\Admin;

use App\Modules\Hardware\Application\DTO\HardwareComponentAdminData;
use App\Modules\Hardware\Domain\Entity\HardwareComponent;
use App\Modules\Hardware\Domain\Repository\HardwareComponentRepositoryInterface;
use DomainException;

/**
 * Provides application operations for hardware component administration.
 *
 * This service coordinates component creation, modification, activation,
 * deactivation, and retrieval. Persistence is delegated to the repository.
 */
final readonly class HardwareComponentAdminService
{
    public function __construct(
        private HardwareComponentRepositoryInterface $componentRepository,
    ) {
    }

    /**
     * Creates and persists a hardware component.
     *
     * The code is normalized before checking for an existing component,
     * matching the normalization performed by the domain entity.
     *
     * @throws DomainException When required data is missing or the code
     *                         already belongs to another component.
     */
    public function create(HardwareComponentAdminData $data): HardwareComponent
    {
        if ($data->category === null) {
            throw new DomainException(
                'A hardware component category is required.'
            );
        }

        $normalizedCode = strtoupper(trim($data->code));

        if ($normalizedCode === '') {
            throw new DomainException(
                'A hardware component code is required.'
            );
        }

        if ($this->componentRepository->findByCode($normalizedCode) !== null) {
            throw new DomainException(
                sprintf(
                    'A hardware component with code "%s" already exists.',
                    $normalizedCode
                )
            );
        }

        $component = new HardwareComponent(
            code: $normalizedCode,
            name: $data->name,
            category: $data->category,
            manufacturerName: $data->manufacturerName,
            modelReference: $data->modelReference,
            description: $data->description,
            datasheetUrl: $data->datasheetUrl,
            integratedComponent: $data->integratedComponent,
        );

        if (!$data->active) {
            $component->deactivate();
        }

        $this->componentRepository->save($component);

        return $component;
    }

    /**
     * Updates the mutable details and activation state of a component.
     *
     * The component code is intentionally not modified because it is
     * immutable in the domain entity.
     */
    public function update(
        HardwareComponent $component,
        HardwareComponentAdminData $data,
    ): void {
        if ($data->category === null) {
            throw new DomainException(
                'A hardware component category is required.'
            );
        }

        $component->updateDetails(
            name: $data->name,
            category: $data->category,
            manufacturerName: $data->manufacturerName,
            modelReference: $data->modelReference,
            description: $data->description,
            datasheetUrl: $data->datasheetUrl,
            integratedComponent: $data->integratedComponent,
        );

        $this->synchronizeActivation($component, $data->active);

        $this->componentRepository->save($component);
    }

    /**
     * Finds a component by its identifier.
     */
    public function findById(string $id): ?HardwareComponent
    {
        return $this->componentRepository->findById($id);
    }

    /**
     * Returns all active hardware components.
     *
     * @return list<HardwareComponent>
     */
    public function findAllActive(): array
    {
        return $this->componentRepository->findAllActive();
    }

    /**
     * Synchronizes the entity activation state with the submitted value.
     */
    private function synchronizeActivation(
        HardwareComponent $component,
        bool $active,
    ): void {
        if ($active && !$component->isActive()) {
            $component->activate();

            return;
        }

        if (!$active && $component->isActive()) {
            $component->deactivate();
        }
    }
}
