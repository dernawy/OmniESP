<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Application\DTO;

use App\Modules\Hardware\Domain\Entity\HardwareInterfacePinAssignment;
use App\Modules\Hardware\Domain\Entity\HardwarePin;

final class HardwareInterfacePinAssignmentAdminData
{
    public ?HardwarePin $hardwarePin = null;

    public string $signalName = '';

    public bool $required = true;

    public bool $default = false;

    /**
     * Builds form data from an existing assignment.
     */
    public static function fromEntity(HardwareInterfacePinAssignment $assignment): self {
        $data = new self();
        $data->hardwarePin = $assignment->getHardwarePin();
        $data->signalName = $assignment->getSignalName();
        $data->required = $assignment->isRequired();
        $data->default = $assignment->isDefault();

        return $data;
    }
}
