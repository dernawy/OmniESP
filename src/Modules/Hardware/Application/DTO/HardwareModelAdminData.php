<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Application\DTO;

use App\Modules\Hardware\Domain\Entity\HardwareFamily;
use App\Modules\Hardware\Domain\Entity\HardwareManufacturer;
use App\Modules\Hardware\Domain\Entity\HardwareModel;
use App\Modules\Hardware\Domain\Enum\HardwareSupportLevel;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Holds hardware model administration form data.
 *
 * The DTO separates presentation data from the domain entity.
 * Manufacturer, family and model code are immutable after creation.
 */
final class HardwareModelAdminData
{
    #[Assert\NotNull]
    public ?HardwareManufacturer $manufacturer = null;

    #[Assert\NotNull]
    public ?HardwareFamily $family = null;

    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    public string $modelCode = '';

    #[Assert\NotBlank]
    #[Assert\Length(max: 160)]
    public string $name = '';

    #[Assert\NotNull]
    public ?HardwareSupportLevel $supportLevel = HardwareSupportLevel::CATALOGUED;

    #[Assert\Length(max: 10000)]
    public ?string $description = null;

    #[Assert\Length(max: 2048)]
    #[Assert\Url(protocols: ['http', 'https'])]
    public ?string $datasheetUrl = null;

    #[Assert\Length(max: 2048)]
    #[Assert\Url(protocols: ['http', 'https'])]
    public ?string $documentationUrl = null;

    public bool $isActive = true;

    /**
     * Creates administration data from an existing hardware model.
     */
    public static function fromEntity(HardwareModel $model): self
    {
        $data = new self();

        $data->manufacturer = $model->getManufacturer();
        $data->family = $model->getFamily();
        $data->modelCode = $model->getModelCode();
        $data->name = $model->getName();
        $data->supportLevel = $model->getSupportLevel();
        $data->description = $model->getDescription();
        $data->datasheetUrl = $model->getDatasheetUrl();
        $data->documentationUrl = $model->getDocumentationUrl();
        $data->isActive = $model->isActive();

        return $data;
    }
}
