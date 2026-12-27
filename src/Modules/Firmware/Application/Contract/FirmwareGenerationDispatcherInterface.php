<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Application\Contract;

use App\Modules\Firmware\Application\Message\GenerateFirmwareMessage;

interface FirmwareGenerationDispatcherInterface
{
    public function dispatch(GenerateFirmwareMessage $message): void;
}