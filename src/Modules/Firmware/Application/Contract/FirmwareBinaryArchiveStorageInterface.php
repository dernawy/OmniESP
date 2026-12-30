<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Application\Contract;

interface FirmwareBinaryArchiveStorageInterface
{
    /**
     * Stores all verified binary artifacts belonging to one firmware.
     *
     * Each entry must contain:
     *
     * @param list<array{
     *     buildJobId: string,
     *     fileName: string,
     *     contents: string,
     *     sizeBytes: int,
     *     sha256: string,
     *     latestSuccessful: bool
     * }> $artifacts
     */
    public function store(string $firmwareId, array $artifacts): void;

    /** Returns the latest successful firmware.bin, if available. */
    public function readLatestBinary(string $firmwareId): ?string;

    /** Returns the complete ZIP containing all archived .bin files. */
    public function readZip(string $firmwareId): ?string;

    /** Returns whether a verified archive exists for the firmware. */
    public function hasArchive(string $firmwareId): bool;

    /** Permanently deletes only this firmware's archive. */
    public function delete(string $firmwareId): void;
}
