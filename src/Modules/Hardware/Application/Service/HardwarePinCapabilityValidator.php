<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Application\Service;

use App\Modules\Hardware\Application\Contract\HardwarePinCapabilityValidatorInterface;
use App\Modules\Hardware\Domain\Enum\HardwarePinCapability;
use App\Modules\Hardware\Domain\Repository\HardwareModelRepositoryInterface;
use App\Modules\Hardware\Domain\Repository\HardwarePinRepositoryInterface;
use InvalidArgumentException;

final readonly class HardwarePinCapabilityValidator implements HardwarePinCapabilityValidatorInterface
{
    public function __construct(
        private HardwareModelRepositoryInterface $hardwareModelRepository,
        private HardwarePinRepositoryInterface $hardwarePinRepository,
    ) {
    }

    public function assertUartTransmitPin(
        string $hardwareModelId,
        string $pinIdentifier,
    ): void {
        $this->assertCapability(
            $hardwareModelId,
            $pinIdentifier,
            HardwarePinCapability::UART_TX,
        );
    }

    public function assertUartReceivePin(
        string $hardwareModelId,
        string $pinIdentifier,
    ): void {
        $this->assertCapability(
            $hardwareModelId,
            $pinIdentifier,
            HardwarePinCapability::UART_RX,
        );
    }

    private function assertCapability(
        string $hardwareModelId,
        string $pinIdentifier,
        HardwarePinCapability $requiredCapability,
    ): void {
        $hardwareModelId = trim($hardwareModelId);
        $pinIdentifier = trim($pinIdentifier);

        if ($hardwareModelId === '') {
            throw new InvalidArgumentException(
                'A hardware model identifier is required.',
            );
        }

        if ($pinIdentifier === '') {
            throw new InvalidArgumentException(
                'A hardware pin identifier is required.',
            );
        }

        $hardwareModel = $this->hardwareModelRepository->findById(
            $hardwareModelId,
        );

        if ($hardwareModel === null) {
            throw new InvalidArgumentException(
                sprintf('Hardware model "%s" does not exist.', $hardwareModelId),
            );
        }

        if (!$hardwareModel->isActive()) {
            throw new InvalidArgumentException(
                sprintf('Hardware model "%s" is inactive.', $hardwareModelId),
            );
        }

        $pin = $this->hardwarePinRepository->findByIdentifierAndModel(
            $pinIdentifier,
            $hardwareModel,
        );

        if ($pin === null) {
            throw new InvalidArgumentException(sprintf(
                'Pin "%s" does not exist on hardware model "%s".',
                $pinIdentifier,
                $hardwareModel->getModelCode(),
            ));
        }

        if (!$pin->isActive()) {
            throw new InvalidArgumentException(sprintf(
                'Pin "%s" is inactive.',
                $pinIdentifier,
            ));
        }

        if (!$pin->canCarrySignal()) {
            throw new InvalidArgumentException(sprintf(
                'Pin "%s" cannot carry communication signals.',
                $pinIdentifier,
            ));
        }

        if (!$pin->hasCapability($requiredCapability)) {
            throw new InvalidArgumentException(sprintf(
                'Pin "%s" does not support UART capability "%s".',
                $pinIdentifier,
                $requiredCapability->value,
            ));
        }
    }
}
