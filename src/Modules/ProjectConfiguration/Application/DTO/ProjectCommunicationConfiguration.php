<?php

declare(strict_types=1);

namespace App\Modules\ProjectConfiguration\Application\DTO;

final readonly class ProjectCommunicationConfiguration
{
    public function __construct(
        public string $connectionId,
        public string $projectId,
        public string $sourceDeviceId,
        public string $targetDeviceId,
        public string $protocol,
        public string $communicationMode,
        public string $sourceTxPin,
        public string $sourceRxPin,
        public string $targetTxPin,
        public string $targetRxPin,
        public int $baudRate,
        public int $dataBits,
        public string $parity,
        public int $stopBits,
    ) {
    }
}
