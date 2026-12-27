<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Application\Service\Admin;

use App\Modules\Hardware\Application\DTO\HardwareModelSpecificationAdminData;
use App\Modules\Hardware\Domain\Entity\HardwareModel;
use App\Modules\Hardware\Domain\Entity\HardwareModelSpecification;
use App\Modules\Hardware\Domain\Repository\HardwareModelSpecificationRepositoryInterface;
use App\Modules\Hardware\Domain\ValueObject\VoltageRange;
use DomainException;

/**
 * Provides application operations for hardware model specification
 * administration.
 *
 * Each hardware model can have only one technical specification.
 *
 * The service coordinates the DTO, domain entity, value objects and
 * repository without replacing the electrical validation rules
 * implemented by the domain model.
 */
final readonly class HardwareModelSpecificationAdminService
{
    public function __construct(
        private HardwareModelSpecificationRepositoryInterface $specificationRepository,
    ) {
    }

    /**
     * Creates and persists a specification for a hardware model.
     *
     * A hardware model cannot receive a second specification.
     *
     * @throws DomainException When the model is missing or already has
     *                         an associated specification.
     * @throws \InvalidArgumentException When domain validation fails.
     */
    public function create(
        HardwareModelSpecificationAdminData $data,
    ): HardwareModelSpecification {
        if ($data->hardwareModel === null) {
            throw new DomainException(
                'A hardware model must be selected.'
            );
        }

        $model = $data->hardwareModel;

        if (
            $model->getSpecification() !== null
            || $this->specificationRepository->findByHardwareModel($model) !== null
        ) {
            throw new DomainException(
                sprintf(
                    'Hardware model "%s" already has a technical specification.',
                    $model->getName()
                )
            );
        }

        $specification = new HardwareModelSpecification($model);

        $this->applyData($specification, $data);

        $this->specificationRepository->save($specification);

        return $specification;
    }

    /**
     * Updates an existing hardware model specification.
     *
     * The owning hardware model is immutable after creation.
     */
    public function update(
        HardwareModelSpecification $specification,
        HardwareModelSpecificationAdminData $data,
    ): void {
        $this->applyData($specification, $data);

        $this->specificationRepository->save($specification);
    }

    /**
     * Retrieves every specification for administration.
     *
     * @return list<HardwareModelSpecification>
     */
    public function findAll(): array
    {
        return $this->specificationRepository->findAll();
    }

    /**
     * Retrieves the specification belonging to a hardware model.
     */
    public function findByHardwareModel(
        HardwareModel $hardwareModel,
    ): ?HardwareModelSpecification {
        return $this->specificationRepository->findByHardwareModel(
            $hardwareModel
        );
    }

    /**
     * Finds a specification by its identifier.
     */
    public function findById(string $id): ?HardwareModelSpecification
    {
        $entity = $this->specificationRepository->findById($id);

        if ($entity === null) {
            return null;
        }

        if (!$entity instanceof HardwareModelSpecification) {
            throw new DomainException(
                'The repository returned an unexpected entity type for a hardware specification.'
            );
        }

        return $entity;
    }

    /**
     * Applies the submitted DTO values to a specification.
     *
     * Duplicate legacy and current memory/channel properties are
     * deliberately synchronized to prevent conflicting values.
     *
     * @throws DomainException When a voltage range is incomplete.
     * @throws \InvalidArgumentException When a domain value is invalid.
     */
    private function applyData(
        HardwareModelSpecification $specification,
        HardwareModelSpecificationAdminData $data,
    ): void {
        $specification
            ->setArchitecture($data->architecture)
            ->setProcessor($data->processor)
            ->setCpuFrequencyHz($data->cpuFrequencyHz)
            ->setFlashMemoryKb($data->flashMemoryKb);

        /*
         * The entity currently contains legacy and current RAM/ROM fields.
         * Both representations receive the same submitted value.
         */
        $specification->setRamMemoryKb($data->ramKb);
        $specification->setRamKb($data->ramKb);

        $specification->setRomMemoryKb($data->romKb);
        $specification->setRomKb($data->romKb);

        $specification
            ->setConnectivity($data->connectivity)
            ->setGpioCount($data->gpioCount);

        /*
         * Keep the older channel-count columns synchronized with the
         * current channel fields until those legacy mappings are safely
         * removed through a separate database migration.
         */
        $specification->setAdcChannelCount($data->adcChannels);
        $specification->setAdcChannels($data->adcChannels);

        $specification->setDacChannelCount($data->dacChannels);
        $specification->setDacChannels($data->dacChannels);

        $specification->setPwmChannelCount($data->pwmChannels);
        $specification->setPwmChannels($data->pwmChannels);

        $specification->setOperatingTemperatureRange(
            $data->minimumOperatingTemperatureCelsius,
            $data->maximumOperatingTemperatureCelsius
        );

        $specification->setOperatingVoltageRange(
            $this->createVoltageRange(
                $data->minimumOperatingVoltageMillivolts,
                $data->maximumOperatingVoltageMillivolts,
                'Operating voltage'
            )
        );

        $specification->setLogicVoltageRange(
            $this->createVoltageRange(
                $data->minimumLogicVoltageMillivolts,
                $data->maximumLogicVoltageMillivolts,
                'Logic voltage'
            )
        );

        $features = array_values(array_unique(array_filter(
            array_map(
                static fn (string $feature): string => trim($feature),
                $data->supportedFeatures
            ),
            static fn (string $feature): bool => $feature !== ''
        )));

        $specification
            ->setSupportedFeatures($features)
            ->setNotes($data->notes);
    }

    /**
     * Creates a VoltageRange from optional minimum and maximum values.
     *
     * Both values must be supplied together. When both are null,
     * no voltage range is defined.
     *
     * VoltageRange itself enforces non-negative values and ensures
     * that the maximum is not lower than the minimum.
     *
     * @throws DomainException When only one boundary is provided.
     * @throws \InvalidArgumentException When the range is invalid.
     */
    private function createVoltageRange(
        ?int $minimumMillivolts,
        ?int $maximumMillivolts,
        string $label,
    ): ?VoltageRange {
        if (
            ($minimumMillivolts === null)
            !== ($maximumMillivolts === null)
        ) {
            throw new DomainException(
                sprintf(
                    '%s requires both minimum and maximum values.',
                    $label
                )
            );
        }

        if ($minimumMillivolts === null) {
            return null;
        }

        return new VoltageRange(
            $minimumMillivolts,
            $maximumMillivolts
        );
    }
}
