<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Application\Contract;

interface FirmwareBinaryArchiveStorageInterface
{
    /**
     * Each item contains one binary's contents and integrity metadata.
     * Implementations must process entries incrementally.
     *
     * @param iterable<array{
     *     buildJobId: string,
     *     fileName: string,
     *     contents: string,
     *     sizeBytes: int,
     *     sha256: string,
     *     latestSuccessful: bool
     * }> $artifacts
     */
    public function store(string $firmwareId, iterable $artifacts): void;

    /**
     * Compares an existing archive with an incrementally supplied artifact
     * sequence. Implementations must not retain all binary contents.
     *
     * @param iterable<array{
     *     buildJobId: string,
     *     fileName: string,
     *     contents: string,
     *     sizeBytes: int,
     *     sha256: string,
     *     latestSuccessful: bool
     * }> $artifacts
     */
    public function matches(string $firmwareId, iterable $artifacts): bool;

    public function readLatestBinary(string $firmwareId): ?string;

    public function readZip(string $firmwareId): ?string;

    /**
     * Returns the verified ZIP path without loading the ZIP into memory.
     */
    public function getZipFilePath(string $firmwareId): ?string;

    public function hasArchive(string $firmwareId): bool;

    public function delete(string $firmwareId): void;
}
