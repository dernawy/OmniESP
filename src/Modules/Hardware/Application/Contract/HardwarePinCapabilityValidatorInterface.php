<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Application\Contract;

/**
 * Exposes hardware pin capability validation to other modules.
 *
 * Callers use scalar identifiers and do not depend on Hardware entities.
 */
interface HardwarePinCapabilityValidatorInterface
{
    /**
     * Ensures that a pin supports UART transmission.
     */
    public function assertUartTransmitPin(string $hardwareModelId, string $pinIdentifier,): void;

    /**
     * Ensures that a pin supports UART reception.
     */
    public function assertUartReceivePin(string $hardwareModelId, string $pinIdentifier,): void;
}
