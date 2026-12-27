<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Domain\Enum;

/**
 * Identifies the type of target for which firmware is generated.
 */
enum FirmwareTargetType: string
{
    case MCU = 'mcu';
    case LINUX_SBC = 'linux_sbc';
}
