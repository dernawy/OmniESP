<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Domain\Repository;

use App\Modules\Firmware\Domain\Entity\FirmwareConfigurationRevision;

interface FirmwareConfigurationRevisionRepositoryInterface
{
    public function findById(string $id): ?FirmwareConfigurationRevision;

    public function findByIdForUpdate(string $id): ?FirmwareConfigurationRevision;

    public function findLatestForFirmware(string $firmwareId): ?FirmwareConfigurationRevision;

    public function nextRevisionNumber(string $firmwareId): int;

    /**
     * @return list<FirmwareConfigurationRevision>
     */
    public function findAllForFirmware(string $firmwareId): array;

    public function save(FirmwareConfigurationRevision $revision): void;
}
