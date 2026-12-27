<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Infrastructure\Integration\ProjectConfiguration;

use App\Modules\Firmware\Application\Contract\FirmwareGenerationContextProviderInterface;
use App\Modules\Firmware\Application\Contract\FirmwareSelectedLibrarySnapshotProviderInterface;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationSnapshot;
use App\Modules\Project\Application\Contract\ProjectConfigurationSnapshotProviderInterface;
use App\Modules\ProjectConfiguration\Application\Contract\ProjectCommunicationConfigurationQueryInterface;

final readonly class FirmwareGenerationContextProvider implements FirmwareGenerationContextProviderInterface
{
    public function __construct(private ProjectConfigurationSnapshotProviderInterface $configurationSnapshotProvider, private ProjectCommunicationConfigurationQueryInterface $communicationConfigurationQuery, private FirmwareSelectedLibrarySnapshotProviderInterface $selectedLibrarySnapshotProvider,) {
    }

    public function createSnapshot(string $projectId, string $deviceId,): FirmwareGenerationSnapshot {

        $snapshot = $this->configurationSnapshotProvider->createSnapshot($projectId);

        if (($snapshot['project_id'] ?? null) !== $projectId || !isset($snapshot['features']) || !is_array($snapshot['features']) || !array_is_list($snapshot['features'])) {
            throw new \DomainException('The project configuration snapshot has an invalid structure.',);
        }

        $communications = [];

        foreach ($this->communicationConfigurationQuery->findActiveByProject($projectId) as $connection) {

            $isSource = $connection->sourceDeviceId === $deviceId;
            $isTarget = $connection->targetDeviceId === $deviceId;

            if (!$isSource && !$isTarget) {
                continue;
            }

            $communications[] = [
                'connection_id' => $connection->connectionId,
                'remote_device_id' => $isSource ? $connection->targetDeviceId : $connection->sourceDeviceId,
                'role' => $isSource ? 'source' : 'target',
                'protocol' => $connection->protocol,
                'communication_mode' => $connection->communicationMode,
                'tx_pin' => $isSource ? $connection->sourceTxPin : $connection->targetTxPin,
                'rx_pin' => $isSource ? $connection->sourceRxPin : $connection->targetRxPin,
                'baud_rate' => $connection->baudRate,
                'data_bits' => $connection->dataBits,
                'parity' => $connection->parity,
                'stop_bits' => $connection->stopBits,
            ];
        }

        usort($communications, static fn (array $a, array $b): int => strcmp($a['connection_id'], $b['connection_id'],),);

        $libraries = $this->selectedLibrarySnapshotProvider->createSnapshotForProject($projectId);

        if (!array_is_list($libraries)) {
            throw new \DomainException('The selected library snapshot must be a list.',);
        }

        $snapshot['device_id'] = $deviceId;
        $snapshot['communications'] = $communications;
        $snapshot['libraries'] = $libraries;

        return new FirmwareGenerationSnapshot($snapshot);
    }
}
