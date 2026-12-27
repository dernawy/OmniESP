<?php

declare(strict_types=1);

namespace App\Modules\ProjectConfiguration\Application\Service;

use App\Modules\ProjectConfiguration\Application\Contract\ProjectCommunicationConfigurationQueryInterface;
use App\Modules\ProjectConfiguration\Application\DTO\ProjectCommunicationConfiguration;
use App\Modules\ProjectConfiguration\Domain\Repository\ProjectCommunicationConnectionRepositoryInterface;

final readonly class ProjectCommunicationConfigurationQuery implements ProjectCommunicationConfigurationQueryInterface
{
    public function __construct(
        private ProjectCommunicationConnectionRepositoryInterface $connectionRepository,
    ) {
    }

    public function findActiveByProject(string $projectId): array
    {
        $configurations = [];

        foreach ($this->connectionRepository->findByProject($projectId) as $connection) {
            if (!$connection->isActive()) {
                continue;
            }

            $configurations[] = new ProjectCommunicationConfiguration(
                connectionId: $connection->getId(),
                projectId: $connection->getProjectId(),
                sourceDeviceId: $connection->getSourceDeviceId(),
                targetDeviceId: $connection->getTargetDeviceId(),
                protocol: $connection->getProtocol()->value,
                communicationMode: $connection->getCommunicationMode()->value,
                sourceTxPin: $connection->getSourceTxPin(),
                sourceRxPin: $connection->getSourceRxPin(),
                targetTxPin: $connection->getTargetTxPin(),
                targetRxPin: $connection->getTargetRxPin(),
                baudRate: $connection->getBaudRate(),
                dataBits: $connection->getDataBits(),
                parity: $connection->getParity()->value,
                stopBits: $connection->getStopBits(),
            );
        }

        return $configurations;
    }
}
