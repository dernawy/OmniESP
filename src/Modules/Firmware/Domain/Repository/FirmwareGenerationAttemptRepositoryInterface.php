<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Domain\Repository;

use App\Modules\Firmware\Domain\Entity\FirmwareGenerationAttempt;
use DateTimeImmutable;

interface FirmwareGenerationAttemptRepositoryInterface
{
    public function findById(string $id): ?FirmwareGenerationAttempt;

    public function findByIdForUpdate(string $id): ?FirmwareGenerationAttempt;

    /**
     * @return list<FirmwareGenerationAttempt>
     */
    public function findAllForFirmware(string $firmwareId, int $limit = 100): array;

    /**
     * @return list<FirmwareGenerationAttempt>
     */
    public function findExpiredLeases(DateTimeImmutable $now, int $limit = 50): array;

    public function hasActiveForFirmware(string $firmwareId): bool;

    public function save(FirmwareGenerationAttempt $attempt): void;
}
