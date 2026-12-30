<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Application\Contract;

interface FirmwareBinaryArchiveStorageInterface
{
    /**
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

    public function readLatestBinary(string $firmwareId): ?string;

    public function readZip(string $firmwareId): ?string;

    /**
     * Returns the verified ZIP path without loading the ZIP into memory.
     */
    public function getZipFilePath(string $firmwareId): ?string;

    public function hasArchive(string $firmwareId): bool;

    public function delete(string $firmwareId): void;
}
