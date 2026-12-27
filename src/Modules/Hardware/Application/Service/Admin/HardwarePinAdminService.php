<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Application\Service\Admin;

use App\Modules\Hardware\Application\DTO\HardwarePinAdminData;
use App\Modules\Hardware\Domain\Entity\HardwareModel;
use App\Modules\Hardware\Domain\Entity\HardwarePin;
use App\Modules\Hardware\Domain\Repository\HardwarePinRepositoryInterface;
use Doctrine\ORM\EntityManagerInterface;
use DomainException;

final readonly class HardwarePinAdminService
{
    public function __construct(
        private HardwarePinRepositoryInterface $pinRepository,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * Creates and persists a hardware pin.
     */
    public function create(HardwarePinAdminData $data): HardwarePin
    {
        if ($data->hardwareModel === null || $data->type === null) {
            throw new DomainException(
                'The hardware model and pin type are required.',
            );
        }

        $normalizedIdentifier = strtoupper(trim($data->identifier));

        if ($normalizedIdentifier === '') {
            throw new DomainException(
                'A hardware pin identifier is required.',
            );
        }

        $this->assertIdentifierIsAvailable(
            $normalizedIdentifier,
            $data->hardwareModel,
        );

        $pin = new HardwarePin(
            hardwareModel: $data->hardwareModel,
            identifier: $normalizedIdentifier,
            type: $data->type,
            physicalNumber: $data->physicalNumber,
            label: $this->resolveLabel(
                $data->label,
                $normalizedIdentifier,
            ),
            capabilities: $data->capabilities,
            maximumVoltageMillivolts: $data->maximumVoltageMillivolts,
            bootStrapping: $data->bootStrapping,
            reserved: $data->reserved,
            notes: $data->notes,
        );

        if (!$data->active) {
            $pin->deactivate();
        }

        $this->pinRepository->save($pin);

        // Persist the pin before the controller redirects.
        $this->entityManager->flush();

        return $pin;
    }

    /**
     * Updates mutable information for an existing hardware pin.
     */
    public function update(
        HardwarePin $pin,
        HardwarePinAdminData $data,
    ): void {
        $pin->updateDetails(
            label: $this->resolveLabel(
                $data->label,
                $pin->getIdentifier(),
            ),
            physicalNumber: $data->physicalNumber,
            notes: $data->notes,
        );

        $pin->updateCapabilities($data->capabilities);

        $pin->updateMaximumVoltage(
            $data->maximumVoltageMillivolts,
        );

        $pin->setBootStrapping($data->bootStrapping);
        $pin->setReserved($data->reserved);

        $this->synchronizeActivation($pin, $data->active);

        $this->pinRepository->save($pin);

        // Persist changes to existing pins as well.
        $this->entityManager->flush();
    }

    /**
     * Retrieves all hardware pins for administration.
     *
     * @return list<HardwarePin>
     */
    public function findAll(): array
    {
        return $this->pinRepository->findAll();
    }

    /**
     * Retrieves pins belonging to a specific hardware model.
     *
     * @return list<HardwarePin>
     */
    public function findByModel(HardwareModel $model): array
    {
        return $this->pinRepository->findByModel($model);
    }

    public function findById(string $id): ?HardwarePin
    {
        $entity = $this->pinRepository->findById($id);

        if ($entity === null) {
            return null;
        }

        if (!$entity instanceof HardwarePin) {
            throw new DomainException(
                'The repository returned an unexpected entity type for a hardware pin.',
            );
        }

        return $entity;
    }

    private function assertIdentifierIsAvailable(
        string $identifier,
        HardwareModel $model,
    ): void {
        if (
            $this->pinRepository->findByIdentifierAndModel(
                $identifier,
                $model,
            ) !== null
        ) {
            throw new DomainException(
                sprintf(
                    'A pin with identifier "%s" already exists for this hardware model.',
                    $identifier,
                ),
            );
        }
    }

    private function resolveLabel(
        ?string $label,
        string $fallback,
    ): string {
        $normalizedLabel = trim($label ?? '');

        return $normalizedLabel !== ''
            ? $normalizedLabel
            : $fallback;
    }

    private function synchronizeActivation(
        HardwarePin $pin,
        bool $active,
    ): void {
        if ($active && !$pin->isActive()) {
            $pin->activate();

            return;
        }

        if (!$active && $pin->isActive()) {
            $pin->deactivate();
        }
    }
}
