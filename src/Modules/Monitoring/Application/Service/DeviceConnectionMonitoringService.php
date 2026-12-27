<?php


declare(strict_types=1);

namespace App\Modules\Monitoring\Application\Service;

use App\Modules\Monitoring\Domain\Entity\DeviceConnection;
use App\Modules\Monitoring\Domain\Enum\DeviceConnectionStatus;
use App\Modules\Monitoring\Domain\Repository\DeviceConnectionRepositoryInterface;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use Symfony\Component\Uid\Uuid;

final readonly class DeviceConnectionMonitoringService
{
    public function __construct(
        private DeviceConnectionRepositoryInterface $connectionRepository,
        private int $offlineThresholdSeconds = 120,
    ) {
        if ($this->offlineThresholdSeconds < 1 || $this->offlineThresholdSeconds > 86400) {
            throw new InvalidArgumentException(
                'Offline threshold must be between 1 and 86400 seconds.'
            );
        }
    }

    public function recordHeartbeat(
        string $deviceId,
        ?DateTimeImmutable $receivedAt = null,
    ): DeviceConnection {
        $this->assertValidDeviceId($deviceId);

        $receivedAt ??= new DateTimeImmutable('now', new DateTimeZone('UTC'));

        $connection = $this->connectionRepository->findByDeviceId($deviceId);

        if ($connection === null) {
            $connection = DeviceConnection::create($deviceId);
        }

        $connection->recordHeartbeat($receivedAt);

        $this->connectionRepository->save($connection);

        return $connection;
    }

    public function markOfflineDevices(
        ?DateTimeImmutable $now = null,
        int $limit = 100,
    ): int {
        if ($limit < 1 || $limit > 500) {
            throw new InvalidArgumentException(
                'Limit must be between 1 and 500.'
            );
        }

        $now ??= new DateTimeImmutable('now', new DateTimeZone('UTC'));

        $cutoff = $now->modify(
            sprintf('-%d seconds', $this->offlineThresholdSeconds)
        );

        $connections = $this->connectionRepository->findStaleOnlineConnections(
            $cutoff,
            $limit,
        );

        $markedCount = 0;

        foreach ($connections as $connection) {
            if ($connection->getStatus() !== DeviceConnectionStatus::ONLINE) {
                continue;
            }

            $lastHeartbeatAt = $connection->getLastHeartbeatAt();

            if ($lastHeartbeatAt === null || $lastHeartbeatAt > $cutoff) {
                continue;
            }

            $connection->markOffline($now);

            $this->connectionRepository->save($connection);

            ++$markedCount;
        }

        return $markedCount;
    }

    public function getConnectionStatus(string $deviceId): DeviceConnectionStatus
    {
        $this->assertValidDeviceId($deviceId);

        return $this->connectionRepository->findByDeviceId($deviceId)?->getStatus()
            ?? DeviceConnectionStatus::UNKNOWN;
    }

    public function getOfflineThresholdSeconds(): int
    {
        return $this->offlineThresholdSeconds;
    }

    private function assertValidDeviceId(string $deviceId): void
    {
        if (!Uuid::isValid($deviceId)) {
            throw new InvalidArgumentException(
                'Device ID must be a valid UUID.'
            );
        }
    }
}
