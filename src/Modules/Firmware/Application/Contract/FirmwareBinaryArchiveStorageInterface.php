<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Application\Contract;

interface FirmwareBinaryArchiveStorageInterface
{
    /**
     * Stores all verified binary artifacts belonging to one firmware.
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

    /**
     * Checks whether an existing archive exactly matches the expected
     * artifacts and verifies its ZIP and standalone binary contents.
     *
     * This method must never modify or replace the existing archive.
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
    public function matches(string $firmwareId, array $artifacts): bool;

    /** Returns the latest successful firmware.bin, if available. */
    public function readLatestBinary(string $firmwareId): ?string;

    /** Returns the complete ZIP containing all archived .bin files. */
    public function readZip(string $firmwareId): ?string;

    /** Returns whether an archive directory with a valid manifest exists. */
    public function hasArchive(string $firmwareId): bool;

    /** Permanently deletes only this firmware's archive. */
    public function delete(string $firmwareId): void;
}
