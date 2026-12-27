<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Application\Service;

use App\Modules\Hardware\Application\DTO\HardwareModelAdminData;
use App\Modules\Hardware\Domain\Entity\HardwareModel;
use App\Modules\Hardware\Domain\Repository\HardwareModelRepositoryInterface;
use Doctrine\ORM\EntityManagerInterface;
use DomainException;
use InvalidArgumentException;

/**
 * Coordinates hardware model administration operations.
 *
 * Responsibilities:
 * - Create hardware models using active manufacturers and families.
 * - Prevent duplicate manufacturer/model-code combinations.
 * - Update mutable model properties.
 * - Preserve immutable manufacturer, family and model-code values.
 * - Apply the domain activation and deactivation rules.
 *
 * Persistence is handled through the Hardware repository.
 */
final readonly class HardwareModelAdministrationService
{
    public function __construct(private HardwareModelRepositoryInterface $modelRepository, private EntityManagerInterface $entityManager,) {
    }

    /**
     * Creates a new hardware model.
     *
     * The domain entity independently verifies that the selected
     * manufacturer and family are active.
     *
     * @throws DomainException When required relationships are missing
     *                         or the model code already exists.
     * @throws InvalidArgumentException When domain validation fails.
     */
    public function create(HardwareModelAdminData $data): HardwareModel
    {
        if ($data->manufacturer === null || $data->family === null) {
            throw new DomainException('A manufacturer and hardware family are required.');
        }

        if ($data->supportLevel === null) {
            throw new DomainException('A support level is required.');
        }

        $existingModel = $this->modelRepository->findByManufacturerAndModelCode($data->manufacturer, $data->modelCode);

        if ($existingModel !== null) {
            throw new DomainException('This manufacturer already has a model with the specified code.');
        }

        $model = new HardwareModel(manufacturer: $data->manufacturer, family: $data->family, modelCode: $data->modelCode, name: $data->name, supportLevel: $data->supportLevel, description: $data->description, datasheetUrl: $data->datasheetUrl, documentationUrl: $data->documentationUrl,);

        if (!$data->isActive) {
            $model->deactivate();
        }

        $this->modelRepository->save($model);
        $this->entityManager->flush();

        return $model;
    }

    /**
     * Updates the mutable properties of an existing model.
     *
     * Manufacturer, family and model code are intentionally
     * excluded from the update operation.
     *
     * @throws DomainException When the model does not exist
     *                         or required data is missing.
     * @throws InvalidArgumentException When domain validation fails.
     */
    public function update(string $modelId, HardwareModelAdminData $data,): HardwareModel {

        $model = $this->modelRepository->findById($modelId);

        if ($model === null) {
            throw new DomainException('Hardware model not found.');
        }

        if ($data->supportLevel === null) {
            throw new DomainException('A support level is required.');
        }

        $model->rename($data->name);
        $model->changeSupportLevel($data->supportLevel);
        $model->updateDescription($data->description);
        $model->updateDatasheetUrl($data->datasheetUrl);
        $model->updateDocumentationUrl($data->documentationUrl);

        if ($data->isActive) {
            $model->activate();
        }
        else
        {
            $model->deactivate();
        }

        $this->modelRepository->save($model);
        $this->entityManager->flush();

        return $model;
    }
}
