<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Application\DTO;

use App\Modules\Hardware\Domain\Entity\HardwareComponent;
use App\Modules\Hardware\Domain\Enum\HardwareComponentCategory;

/**
 * Transfers hardware component administration data between
 * the presentation and application layers.
 */
final class HardwareComponentAdminData
{
    public string $code = '';

    public string $name = '';

    public ?HardwareComponentCategory $category = null;

    public ?string $manufacturerName = null;

    public ?string $modelReference = null;

    public ?string $description = null;

    public ?string $datasheetUrl = null;

    public bool $integratedComponent = false;

    public bool $active = true;

    /**
     * Creates an administration DTO from an existing component.
     */
    public static function fromEntity(HardwareComponent $component): self
    {
        $data = new self();

        $data->code = $component->getCode();
        $data->name = $component->getName();
        $data->category = $component->getCategory();
        $data->manufacturerName = $component->getManufacturerName();
        $data->modelReference = $component->getModelReference();
        $data->description = $component->getDescription();
        $data->datasheetUrl = $component->getDatasheetUrl();
        $data->integratedComponent = $component->isIntegratedComponent();
        $data->active = $component->isActive();

        return $data;
    }
}
