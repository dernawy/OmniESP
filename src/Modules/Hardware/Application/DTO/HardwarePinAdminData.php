<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Application\DTO;

use App\Modules\Hardware\Domain\Entity\HardwareModel;
use App\Modules\Hardware\Domain\Entity\HardwarePin;
use App\Modules\Hardware\Domain\Enum\HardwarePinCapability;
use App\Modules\Hardware\Domain\Enum\HardwarePinType;

final class HardwarePinAdminData
{
    public ?HardwareModel $hardwareModel = null;
    public string $identifier = '';
    public ?string $label = null;
    public ?int $physicalNumber = null;
    public HardwarePinType $type = HardwarePinType::GPIO;

    /** @var list<HardwarePinCapability> */
    public array $capabilities = [];

    public ?int $maximumVoltageMillivolts = null;
    public bool $bootStrapping = false;
    public bool $reserved = false;
    public bool $active = true;
    public ?string $notes = null;

    public static function fromEntity(HardwarePin $pin): self
    {
        $data = new self();
        $data->hardwareModel = $pin->getHardwareModel();
        $data->identifier = $pin->getIdentifier();
        $data->label = $pin->getLabel();
        $data->physicalNumber = $pin->getPhysicalNumber();
        $data->type = $pin->getType();
        $data->capabilities = $pin->getCapabilities();
        $data->maximumVoltageMillivolts = $pin->getMaximumVoltageMillivolts();
        $data->bootStrapping = $pin->isBootStrapping();
        $data->reserved = $pin->isReserved();
        $data->active = $pin->isActive();
        $data->notes = $pin->getNotes();

        return $data;
    }
}
