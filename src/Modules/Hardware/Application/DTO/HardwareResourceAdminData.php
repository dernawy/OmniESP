<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Application\DTO;

use App\Modules\Hardware\Domain\Entity\HardwareInterface;
use App\Modules\Hardware\Domain\Entity\HardwareModel;
use App\Modules\Hardware\Domain\Entity\HardwarePin;
use App\Modules\Hardware\Domain\Entity\HardwareResource;
use App\Modules\Hardware\Domain\Enum\HardwareResourceSharingPolicy;
use App\Modules\Hardware\Domain\Enum\HardwareResourceType;

/**
 * Transfers hardware resource administration data.
 */
final class HardwareResourceAdminData
{
    public ?HardwareModel $hardwareModel = null;

    public ?HardwarePin $hardwarePin = null;

    public ?HardwareInterface $hardwareInterface = null;

    public string $code = '';

    public string $name = '';

    public ?HardwareResourceType $type = null;

    public ?HardwareResourceSharingPolicy $sharingPolicy = null;

    public ?int $capacity = null;

    public ?string $capacityUnit = null;

    public ?string $unit = null;

    public ?string $description = null;

    public bool $active = true;

    /**
     * Creates an administration DTO from an existing resource.
     */
    public static function fromEntity(HardwareResource $resource): self
    {
        $data = new self();

        $data->hardwareModel = $resource->getHardwareModel();
        $data->hardwarePin = $resource->getHardwarePin();
        $data->hardwareInterface = $resource->getHardwareInterface();
        $data->code = $resource->getCode();
        $data->name = $resource->getName();
        $data->type = $resource->getType();
        $data->sharingPolicy = $resource->getSharingPolicy();
        $data->capacity = $resource->getCapacity();
        $data->capacityUnit = $resource->getCapacityUnit();
        $data->unit = $resource->getUnit();
        $data->description = $resource->getDescription();
        $data->active = $resource->isActive();

        return $data;
    }
}
