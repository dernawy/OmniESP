<?php

declare(strict_types=1);

namespace App\Modules\Device\Application\Service;

use App\Modules\Device\Application\Contract\ProjectReferenceValidatorInterface;
use App\Modules\Project\Application\Contract\ProjectTransactionInterface;
use App\Modules\Device\Domain\Entity\Device;
use App\Modules\Device\Domain\Repository\DeviceRepositoryInterface;
use App\Modules\Device\Domain\ValueObject\DeviceName;
use DomainException;
use Symfony\Component\Uid\Uuid;

/**
 * Coordinates logical device creation, retrieval and lifecycle management.
 */
final readonly class DeviceManagementService
{
    public function __construct(private DeviceRepositoryInterface $deviceRepository, private ProjectReferenceValidatorInterface $projectValidator, private ProjectTransactionInterface $transaction,) {
    }

    /**
     * Creates a logical device for an existing project.
     *
     * @throws DomainException When the project does not exist.
     */
    public function create(string $projectId, DeviceName $name,): Device {

        $projectId = $this->normalizeUuid($projectId, 'project');

        return $this->transaction->transactional(function () use ($projectId, $name): Device {
            $this->projectValidator->lockExistingProject($projectId);
            if ($this->deviceRepository->countByProject($projectId) >= 3) {
                throw new DomainException('The Free plan allows up to 3 devices per project.');
            }
            $device = Device::create($projectId, $name);
            $this->deviceRepository->save($device);
            return $device;
        });
    }

    /**
     * Retrieves a device by its UUID.
     *
     * @throws DomainException When the identifier is invalid or device is missing.
     */
    public function getById(string $deviceId): Device
    {
        $deviceId = $this->normalizeUuid($deviceId, 'device');

        return $this->deviceRepository->findById($deviceId) ?? throw new DomainException(sprintf('Device "%s" was not found.', $deviceId));
    }

    /**
     * Retrieves a device only when it belongs to the specified project.
     *
     * @throws DomainException When either identifier is invalid
     *                         or the device does not belong to the project.
     */
    public function getByIdAndProject(string $deviceId, string $projectId,): Device {

        $deviceId = $this->normalizeUuid($deviceId, 'device');
        $projectId = $this->normalizeUuid($projectId, 'project');

        return $this->deviceRepository->findByIdAndProject($deviceId, $projectId) ?? throw new DomainException('The device does not exist in the specified project.');
    }

    /**
     * Lists devices belonging to a project.
     *
     * @return list<Device>
     *
     * @throws DomainException When the project identifier is invalid.
     */
    public function listByProject(string $projectId): array
    {
        $projectId = $this->normalizeUuid($projectId, 'project');

        $this->projectValidator->assertExists($projectId);

        return $this->deviceRepository->findByProject($projectId);
    }

    /**
     * Lists active devices belonging to a project.
     *
     * @return list<Device>
     *
     * @throws DomainException When the project identifier is invalid.
     */
    public function listActiveByProject(string $projectId): array
    {
        $projectId = $this->normalizeUuid($projectId, 'project');

        $this->projectValidator->assertExists($projectId);

        return $this->deviceRepository->findActiveByProject($projectId);
    }

    /**
     * Renames a device belonging to the specified project.
     */
    public function rename(string $deviceId, string $projectId, DeviceName $name,): void {

        $device = $this->getByIdAndProject($deviceId, $projectId);

        $device->rename($name);

        $this->deviceRepository->save($device);
    }

    /**
     * Activates a device belonging to the specified project.
     */
    public function activate(string $deviceId, string $projectId): void
    {
        $device = $this->getByIdAndProject($deviceId, $projectId);

        $device->activate();

        $this->deviceRepository->save($device);
    }

    /**
     * Deactivates a device belonging to the specified project.
     */
    public function deactivate(string $deviceId, string $projectId): void
    {
        $device = $this->getByIdAndProject($deviceId, $projectId);

        $device->deactivate();

        $this->deviceRepository->save($device);
    }

    /**
     * Archives a device belonging to the specified project.
     */
    public function archive(string $deviceId, string $projectId): void
    {
        $device = $this->getByIdAndProject($deviceId, $projectId);

        $device->archive();

        $this->deviceRepository->save($device);
    }

    /**
     * Validates and normalizes a UUID identifier.
     *
     * @throws DomainException When the identifier is invalid.
     */
    private function normalizeUuid(string $id, string $type): string
    {
        $id = strtolower(trim($id));

        if (!Uuid::isValid($id)) {
            throw new DomainException(sprintf('Invalid %s identifier.', $type));
        }

        return $id;
    }
}
