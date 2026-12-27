<?php

declare(strict_types=1);

namespace App\Modules\Deployment\Domain\Enum;

enum DeploymentStrategy: string
{
    case OTA = 'OTA';
    case USB_SERIAL = 'USB_SERIAL';

    public function requiresNetwork(): bool
    {
        return $this === self::OTA;
    }

    public function requiresPhysicalConnection(): bool
    {
        return $this === self::USB_SERIAL;
    }
}
