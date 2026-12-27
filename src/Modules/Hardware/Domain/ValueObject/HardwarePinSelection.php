<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Domain\ValueObject;

use App\Modules\Hardware\Domain\Entity\HardwarePin;

/**
 * Represents a physical pin assigned to a selected component signal.
 *
 * requiredVoltageMillivolts is optional because not every signal requires
 * a voltage-specific check. When supplied, it is compared with the
 * maximum voltage supported by the selected hardware pin.
 */
final readonly class HardwarePinSelection
{
    public function __construct(private string $consumerReference, private HardwarePin $pin, private string $signalName, private ?int $requiredVoltageMillivolts = null,) {

        if (trim($this->consumerReference) === '') {
            throw new \InvalidArgumentException('A consumer reference is required.');
        }

        if (trim($this->signalName) === '') {
            throw new \InvalidArgumentException('A signal name is required.');
        }

        if ($this->requiredVoltageMillivolts !== null && $this->requiredVoltageMillivolts <= 0) {
            throw new \InvalidArgumentException('The required voltage must be greater than zero millivolts.');
        }
    }

    public function getConsumerReference(): string
    {
        return $this->consumerReference;
    }

    public function getPin(): HardwarePin
    {
        return $this->pin;
    }

    public function getSignalName(): string
    {
        return $this->signalName;
    }

    public function getRequiredVoltageMillivolts(): ?int
    {
        return $this->requiredVoltageMillivolts;
    }
}
