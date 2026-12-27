<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Application\DTO;

use App\Modules\Hardware\Domain\Entity\HardwareInterface;
use App\Modules\Hardware\Domain\Entity\HardwareModel;
use App\Modules\Hardware\Domain\Enum\HardwareInterfaceType;

final class HardwareInterfaceAdminData
{
    public ?HardwareModel $hardwareModel = null;
    public string $code = '';
    public HardwareInterfaceType $type = HardwareInterfaceType::UART;
    public string $name = '';
    public ?string $description = null;
    public ?int $maximumFrequencyHz = null;
    public bool $hardwarePeripheral = true;
    public bool $supportsMultipleDevices = false;
    public bool $active = true;

    public static function fromEntity(HardwareInterface $interface): self
    {
        $data = new self();
        $data->hardwareModel = $interface->getHardwareModel();
        $data->code = $interface->getCode();
        $data->type = $interface->getType();
        $data->name = $interface->getName();
        $data->description = $interface->getDescription();
        $data->maximumFrequencyHz = $interface->getMaximumFrequencyHz();
        $data->hardwarePeripheral = $interface->isHardwarePeripheral();
        $data->supportsMultipleDevices = $interface->supportsMultipleDevices();
        $data->active = $interface->isActive();

        return $data;
    }
}
