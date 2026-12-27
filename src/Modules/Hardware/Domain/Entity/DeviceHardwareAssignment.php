<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Domain\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'device_hardware_assignment')]
#[ORM\Index(
    name: 'idx_device_hardware_assignment_project',
    columns: ['project_id'],
)]
#[ORM\Index(
    name: 'idx_device_hardware_assignment_hardware_model',
    columns: ['hardware_model_id'],
)]
#[ORM\UniqueConstraint(
    name: 'uniq_device_hardware_assignment_device',
    columns: ['device_id'],
)]
class DeviceHardwareAssignment
{
    #[ORM\Id]
    #[ORM\Column(type: 'guid')]
    private string $id;

    #[ORM\Column(name: 'project_id', type: 'guid')]
    private string $projectId;

    #[ORM\Column(name: 'device_id', type: 'guid')]
    private string $deviceId;

    #[ORM\Column(name: 'hardware_model_id', type: 'guid')]
    private string $hardwareModelId;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'updated_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $updatedAt;

    public function __construct(
        string $projectId,
        string $deviceId,
        string $hardwareModelId,
    ) {
        $now = new \DateTimeImmutable();

        $this->id = Uuid::v4()->toRfc4122();
        $this->projectId = self::normalizeUuid($projectId, 'Project ID');
        $this->deviceId = self::normalizeUuid($deviceId, 'Device ID');
        $this->hardwareModelId = self::normalizeUuid(
            $hardwareModelId,
            'Hardware model ID',
        );

        $this->createdAt = $now;
        $this->updatedAt = $now;
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getProjectId(): string
    {
        return $this->projectId;
    }

    public function getDeviceId(): string
    {
        return $this->deviceId;
    }

    public function getHardwareModelId(): string
    {
        return $this->hardwareModelId;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /**
     * Replaces the primary hardware model assigned to this device.
     *
     * Device ownership and hardware model existence must be checked
     * by the application service before calling this method.
     */
    public function changeHardwareModel(string $hardwareModelId): void
    {
        $hardwareModelId = self::normalizeUuid(
            $hardwareModelId,
            'Hardware model ID',
        );

        if ($this->hardwareModelId === $hardwareModelId) {
            return;
        }

        $this->hardwareModelId = $hardwareModelId;
        $this->touch();
    }

    private function touch(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }

    private static function normalizeUuid(
        string $value,
        string $fieldName,
    ): string {
        $value = trim($value);

        if (!Uuid::isValid($value)) {
            throw new \InvalidArgumentException(
                sprintf('%s must be a valid UUID.', $fieldName),
            );
        }

        return Uuid::fromString($value)->toRfc4122();
    }
}
