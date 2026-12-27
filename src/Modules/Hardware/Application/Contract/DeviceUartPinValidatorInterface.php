<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Application\Contract;

interface DeviceUartPinValidatorInterface
{
    /**
     * Verifies that the specified device's assigned hardware model
     * supports the selected UART transmit pin.
     */
    public function assertUartTransmitPin(string $projectId, string $deviceId, string $pinIdentifier,): void;

    /**
     * Verifies that the specified device's assigned hardware model
     * supports the selected UART receive pin.
     */
    public function assertUartReceivePin(string $projectId, string $deviceId, string $pinIdentifier,): void;
}
