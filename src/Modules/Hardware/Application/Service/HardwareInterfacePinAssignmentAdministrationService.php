<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Application\Service;

use App\Modules\Hardware\Application\DTO\HardwareInterfacePinAssignmentAdminData;
use App\Modules\Hardware\Domain\Entity\HardwareInterfacePinAssignment;
use App\Modules\Hardware\Domain\Repository\HardwareInterfacePinAssignmentRepositoryInterface;
use App\Modules\Hardware\Domain\Repository\HardwareInterfaceRepositoryInterface;
use App\Modules\Hardware\Domain\Repository\HardwarePinRepositoryInterface;
use Doctrine\ORM\EntityManagerInterface;
use InvalidArgumentException;
use RuntimeException;

final readonly class HardwareInterfacePinAssignmentAdministrationService
{
    public function __construct(private HardwareInterfaceRepositoryInterface $interfaceRepository, private HardwarePinRepositoryInterface $pinRepository, private HardwareInterfacePinAssignmentRepositoryInterface $assignmentRepository, private EntityManagerInterface $entityManager,) {
    }

    /**
     * Creates a pin assignment for an existing hardware interface.
     *
     * The HardwareInterfacePinAssignment constructor enforces the domain
     * relationship between the interface, its model and the selected pin.
     */
    public function create(string $interfaceId, HardwareInterfacePinAssignmentAdminData $data): HardwareInterfacePinAssignment {

        $hardwareInterface = $this->interfaceRepository->findById($interfaceId);

        if ($hardwareInterface === null) {
            throw new RuntimeException('The hardware interface could not be found.');
        }

        if (!$hardwareInterface->isActive()) {
            throw new InvalidArgumentException('Cannot assign pins to an inactive hardware interface.');
        }

        if ($data->hardwarePin === null) {
            throw new InvalidArgumentException('A hardware pin is required.');
        }

        // Reload the selected pin through its repository instead of trusting
        // the form-submitted entity as the only source of truth.
        $hardwarePin = $this->pinRepository->findById($data->hardwarePin->getId());

        if ($hardwarePin === null) {
            throw new RuntimeException('The selected hardware pin could not be found.');
        }

        if (!$hardwarePin->isActive()) {
            throw new InvalidArgumentException('An inactive hardware pin cannot be assigned.');
        }

        // This is the exact location where the existing entity constructor
        // is used to create the assignment.
        $assignment = new HardwareInterfacePinAssignment($hardwareInterface, $hardwarePin, trim($data->signalName), $data->required, $data->default,);

        $this->assignmentRepository->save($assignment);
        $this->entityManager->flush();

        return $assignment;
    }

    /**
     * Updates the signal metadata of an existing assignment.
     *
     * The interface and pin remain unchanged during an update.
     */
    public function update(string $interfaceId, string $assignmentId, HardwareInterfacePinAssignmentAdminData $data): HardwareInterfacePinAssignment {

        $hardwareInterface = $this->interfaceRepository->findById($interfaceId);

        if ($hardwareInterface === null) {
            throw new RuntimeException('The hardware interface could not be found.');
        }

        $assignment = $this->assignmentRepository->findById($assignmentId);

        if ($assignment === null) {
            throw new RuntimeException('The pin assignment could not be found.');
        }

        if ($assignment->getHardwareInterface()->getId() !== $hardwareInterface->getId()) {
            throw new InvalidArgumentException('The assignment does not belong to the selected hardware interface.');
        }

        $assignment->update(trim($data->signalName), $data->required, $data->default,);

        $this->assignmentRepository->save($assignment);
        $this->entityManager->flush();

        return $assignment;
    }

    /**
     * Removes an assignment from an interface.
     */
    public function delete(string $interfaceId, string $assignmentId): void {

        $hardwareInterface = $this->interfaceRepository->findById($interfaceId);

        if ($hardwareInterface === null) {
            throw new RuntimeException('The hardware interface could not be found.');
        }

        $assignment = $this->assignmentRepository->findById($assignmentId);

        if ($assignment === null) {
            throw new RuntimeException('The pin assignment could not be found.');
        }

        if ($assignment->getHardwareInterface()->getId() !== $hardwareInterface->getId()) {
            throw new InvalidArgumentException('The assignment does not belong to the selected hardware interface.');
        }

        $this->assignmentRepository->remove($assignment);
        $this->entityManager->flush();
    }
}
