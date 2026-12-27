<?php

declare(strict_types=1);

namespace App\Modules\Monitoring\Domain\Entity;

use App\Modules\Monitoring\Domain\Enum\DeviceConnectionStatus;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'device_connections')]
#[ORM\UniqueConstraint(name: 'uniq_device_connections_device', columns: ['device_id'])]
#[ORM\Index(name: 'idx_device_connections_status', columns: ['status'])]
#[ORM\Index(name: 'idx_device_connections_heartbeat', columns: ['last_heartbeat_at'])]
final class DeviceConnection
{
    #[ORM\Id]
    #[ORM\Column(type: 'guid')]
    private string $id;

    #[ORM\Column(name: 'device_id', type: 'guid')]
    private string $deviceId;

    #[ORM\Column(
        name: 'status',
        type: 'string',
        length: 20,
        enumType: DeviceConnectionStatus::class
    )]
    private DeviceConnectionStatus $status;

    #[ORM\Column(name: 'last_heartbeat_at', type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $lastHeartbeatAt = null;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'updated_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $updatedAt;

    private function __construct(string $deviceId)
    {
        $this->assertValidUuid($deviceId, 'Device ID');

        $now = new \DateTimeImmutable();

        $this->id = Uuid::v7()->toRfc4122();
        $this->deviceId = $deviceId;
        $this->status = DeviceConnectionStatus::UNKNOWN;
        $this->createdAt = $now;
        $this->updatedAt = $now;
    }

    public static function create(string $deviceId): self
    {
        return new self($deviceId);
    }

    public function recordHeartbeat(?\DateTimeImmutable $receivedAt = null): void
    {
        $receivedAt ??= new \DateTimeImmutable();

        if (
            $this->lastHeartbeatAt !== null
            && $receivedAt < $this->lastHeartbeatAt
        ) {
            throw new \DomainException(
                'A heartbeat cannot be older than the last recorded heartbeat.'
            );
        }

        $this->lastHeartbeatAt = $receivedAt;
        $this->status = DeviceConnectionStatus::ONLINE;
        $this->updatedAt = $receivedAt;
    }

    public function markOffline(?\DateTimeImmutable $markedAt = null): void
    {
        $markedAt ??= new \DateTimeImmutable();

        if (
            $this->lastHeartbeatAt !== null
            && $markedAt < $this->lastHeartbeatAt
        ) {
            throw new \DomainException(
                'A device cannot be marked offline before its last heartbeat.'
            );
        }

        $this->status = DeviceConnectionStatus::OFFLINE;
        $this->updatedAt = $markedAt;
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getDeviceId(): string
    {
        return $this->deviceId;
    }

    public function getStatus(): DeviceConnectionStatus
    {
        return $this->status;
    }

    public function getLastHeartbeatAt(): ?\DateTimeImmutable
    {
        return $this->lastHeartbeatAt;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    private function assertValidUuid(string $value, string $field): void
    {
        if (!Uuid::isValid($value)) {
            throw new \DomainException(sprintf('%s must be a valid UUID.', $field));
        }
    }
}
