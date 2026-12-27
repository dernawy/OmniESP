<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Application\Service;


use App\Modules\Hardware\Application\Contract\DeviceUartPinValidatorInterface;
use App\Modules\Hardware\Domain\Enum\HardwarePinCapability;
use App\Modules\Hardware\Domain\Repository\DeviceHardwareAssignmentRepositoryInterface;
use App\Modules\Hardware\Domain\Repository\HardwareModelRepositoryInterface;
use App\Modules\Hardware\Domain\Repository\HardwarePinRepositoryInterface;
use App\Modules\ProjectConfiguration\Application\Contract\DeviceReferenceValidatorInterface;

final readonly class DeviceUartPinValidator implements DeviceUartPinValidatorInterface
{
    public function __construct(private DeviceHardwareAssignmentRepositoryInterface $assignmentRepository, private HardwareModelRepositoryInterface $hardwareModelRepository, private HardwarePinRepositoryInterface $hardwarePinRepository, private DeviceReferenceValidatorInterface $deviceReferenceValidator,) {
    }

    public function assertUartTransmitPin(string $projectId, string $deviceId, string $pinIdentifier,): void {

        $this->assertUartCapability($projectId, $deviceId, $pinIdentifier, HardwarePinCapability::UART_TX,);
    }

    public function assertUartReceivePin(string $projectId, string $deviceId, string $pinIdentifier,): void {

        $this->assertUartCapability($projectId, $deviceId, $pinIdentifier, HardwarePinCapability::UART_RX,);
    }

    private function assertUartCapability(string $projectId, string $deviceId, string $pinIdentifier, HardwarePinCapability $requiredCapability,): void {

        $this->deviceReferenceValidator->assertBelongsToProject($deviceId, $projectId,);

        $assignment = $this->assignmentRepository->findByDeviceId($deviceId,);

        if ($assignment === null) {
            throw new \DomainException(sprintf('Device "%s" has no assigned hardware model.', $deviceId,),);
        }

        if ($assignment->getProjectId() !== $projectId) {
            throw new \DomainException('The device hardware assignment belongs to another project.',);
        }

        $hardwareModel = $this->hardwareModelRepository->findById($assignment->getHardwareModelId(),);

        if ($hardwareModel === null) {
            throw new \DomainException('The assigned hardware model no longer exists.',);
        }

        if (!$hardwareModel->isActive()) {
            throw new \DomainException('The assigned hardware model is inactive.',);
        }

        $pinIdentifier = trim($pinIdentifier);

        if ($pinIdentifier === '') {
            throw new \InvalidArgumentException('A hardware pin identifier is required.',);
        }

        $pin = $this->hardwarePinRepository->findByIdentifierAndModel($pinIdentifier, $hardwareModel,);

        if ($pin === null) {
            throw new \DomainException(sprintf('Pin "%s" does not exist on hardware model "%s".', $pinIdentifier, $hardwareModel->getModelCode(),),);
        }

        if (!$pin->isActive()) {
            throw new \DomainException(sprintf('Pin "%s" is inactive.', $pinIdentifier),);
        }

        if ($pin->isReserved()) {
            throw new \DomainException(sprintf('Pin "%s" is reserved and cannot be assigned.', $pinIdentifier),);
        }

        if (!$pin->canCarrySignal()) {
            throw new \DomainException(sprintf('Pin "%s" cannot carry a communication signal.', $pinIdentifier),);
        }

        if (!in_array($requiredCapability, $pin->getCapabilities(), true)) {
            throw new \DomainException(
                sprintf('Pin "%s" does not support the required capability "%s".', $pinIdentifier, $requiredCapability->value,),
            );
        }
    }
}
