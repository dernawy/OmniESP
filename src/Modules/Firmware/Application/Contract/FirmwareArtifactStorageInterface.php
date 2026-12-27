<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Application\Contract;

use App\Modules\Firmware\Domain\ValueObject\FirmwareSourceFile;

interface FirmwareArtifactStorageInterface
{
    public function store(string $firmwareId, string $attemptId, FirmwareSourceFile $file,): void;

    public function read(string $firmwareId, string $attemptId, string $relativePath,): ?string;

    /**
     * Returns every generated source file belonging to one generation attempt.
     *
     * @return list<FirmwareSourceFile>
     */
    public function listFiles(string $firmwareId, string $attemptId,): array;

    public function delete(string $firmwareId, string $attemptId,): void;

    /** Deletes every safely stored generation attempt belonging to a firmware. */
    public function deleteForFirmware(string $firmwareId): void;

    public function exists(string $firmwareId, string $attemptId, string $relativePath,): bool;

    public function acquireWorkerLock(string $firmwareId, string $attemptId,): bool;

    public function releaseWorkerLock(string $firmwareId, string $attemptId,): void;
}
