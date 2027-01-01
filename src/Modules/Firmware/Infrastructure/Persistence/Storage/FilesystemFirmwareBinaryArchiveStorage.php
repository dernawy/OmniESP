<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Infrastructure\Persistence\Storage;

use App\Modules\Firmware\Application\Contract\FirmwareBinaryArchiveStorageInterface;
use FilesystemIterator;
use Random\RandomException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use ZipArchive;

final readonly class FilesystemFirmwareBinaryArchiveStorage implements FirmwareBinaryArchiveStorageInterface
{
    public function __construct(private string $archiveRoot,) {

        if (trim($this->archiveRoot) === '') {
            throw new RuntimeException('Firmware binary archive root cannot be empty.');
        }
    }

    /**
     * @throws RandomException
     * @throws \JsonException
     */
    public function store(string $firmwareId, iterable $artifacts): void
    {
        $this->assertFirmwareId($firmwareId);

        if (!class_exists(ZipArchive::class)) {
            throw new RuntimeException(
                'PHP ZIP support is required to archive firmware binaries.',
            );
        }

        $this->ensureRoot();

        $root = realpath($this->archiveRoot);

        if ($root === false) {
            throw new RuntimeException(
                'Unable to resolve firmware archive storage.',
            );
        }

        $destination = $root . DIRECTORY_SEPARATOR . $firmwareId;

        if (file_exists($destination) || is_link($destination)) {
            throw new RuntimeException(
                'A firmware binary archive already exists.',
            );
        }

        $temporaryDirectory = $root
            . DIRECTORY_SEPARATOR
            . '.tmp-'
            . $firmwareId
            . '-'
            . bin2hex(random_bytes(12));

        if (!mkdir($temporaryDirectory, 0700)) {
            throw new RuntimeException(
                'Unable to create temporary firmware archive storage.',
            );
        }

        $zipPath = $temporaryDirectory
            . DIRECTORY_SEPARATOR
            . 'firmware-binaries.zip';

        $zip = new ZipArchive();
        $zipOpened = false;
        $latestBinary = null;
        $latestBinaryChecksum = null;
        $manifestFiles = [];
        $zipEntries = [];
        $entryNames = [];
        $binaryCount = 0;
        $totalBinaryBytes = 0;

        try {
            if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE,) !== true) {
                throw new RuntimeException('Unable to create the firmware binary ZIP.',);
            }

            $zipOpened = true;

            foreach ($artifacts as $index => $artifact) {
                $this->validateArtifact($artifact);

                ++$binaryCount;

                if ($binaryCount > 1000) {
                    throw new RuntimeException('The firmware archive exceeds the 1,000 binary-file limit.',);
                }

                if ($artifact['sizeBytes'] > 25 * 1024 * 1024) {
                    throw new RuntimeException('A binary artifact exceeds the 25 MB per-file archive limit.',);
                }

                if ($artifact['sizeBytes'] > 100 * 1024 * 1024 - $totalBinaryBytes) {
                    throw new RuntimeException('The firmware archive exceeds the 100 MB total binary limit.',);
                }

                $contents = $artifact['contents'];
                $checksum = hash('sha256', $contents);
                $size = strlen($contents);

                if ($size !== $artifact['sizeBytes'] || !hash_equals(strtolower($artifact['sha256']), $checksum,)) {
                    throw new RuntimeException(sprintf('Binary artifact "%s" failed archive integrity verification.', $artifact['fileName'],),);
                }

                $entryName = sprintf('builds/%s/%04d-%s', strtolower($artifact['buildJobId']), $index, $artifact['fileName'],);

                if (isset($entryNames[$entryName])) {
                    throw new RuntimeException('Duplicate binary archive entry detected.',);
                }

                if (!$zip->addFromString($entryName, $contents)) {
                    throw new RuntimeException('Unable to add a binary artifact to the ZIP.',);
                }

                // Retain metadata only. Do not retain binary contents.
                $zipEntries[$entryName] = ['sha256' => $checksum, 'sizeBytes' => $size,];

                $entryNames[$entryName] = true;

                $manifestFiles[] = [
                    'build_job_id' => strtolower($artifact['buildJobId']),
                    'file_name' => $artifact['fileName'],
                    'archive_path' => $entryName,
                    'size_bytes' => $size,
                    'sha256' => $checksum,
                    'latest_successful' => $artifact['latestSuccessful'],
                ];

                if ($artifact['latestSuccessful']) {
                    if ($latestBinary !== null) {
                        throw new RuntimeException(
                            'More than one latest successful firmware binary was selected.',
                        );
                    }

                    // At most one binary is retained separately, and it is
                    // already bounded by the 25 MB per-file limit.
                    $latestBinary = $contents;
                    $latestBinaryChecksum = $checksum;
                }

                $totalBinaryBytes += $size;

                unset($contents);
            }

            if ($binaryCount === 0) {
                throw new RuntimeException('There are no binary artifacts to archive.',);
            }

            if (!$zip->close()) {
                throw new RuntimeException('Unable to finalize the firmware binary ZIP.',);
            }

            $zipOpened = false;
            unset($zip);

            $this->verifyZip($zipPath, $zipEntries);

            if ($latestBinary !== null) {
                $binaryPath = $temporaryDirectory . DIRECTORY_SEPARATOR . 'firmware.bin';

                $this->writeSecureFile($binaryPath, $latestBinary);

                $storedChecksum = hash_file('sha256', $binaryPath);
                $storedSize = filesize($binaryPath);

                if ($storedChecksum === false || $storedSize === false || !hash_equals($latestBinaryChecksum, $storedChecksum) || $storedSize !== strlen($latestBinary)) {
                    throw new RuntimeException('The latest firmware binary failed verification.',);
                }
            }

            $zipChecksum = hash_file('sha256', $zipPath);
            $zipSize = filesize($zipPath);

            if ($zipChecksum === false || $zipSize === false) {
                throw new RuntimeException('Unable to verify the completed firmware ZIP.',);
            }

            $manifest = [
                'firmware_id' => strtolower($firmwareId),
                'created_at' => (new \DateTimeImmutable())->format(DATE_ATOM),
                'files' => $manifestFiles,
                'latest_binary' => $latestBinary === null ? null : [
                    'file_name' => 'firmware.bin',
                    'size_bytes' => strlen($latestBinary),
                    'sha256' => $latestBinaryChecksum,
                ],
                'zip' => [
                    'file_name' => 'firmware-binaries.zip',
                    'size_bytes' => $zipSize,
                    'sha256' => $zipChecksum,
                ],
            ];

            $manifestContents = json_encode($manifest, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,);

            $this->writeSecureFile($temporaryDirectory . DIRECTORY_SEPARATOR . 'manifest.json', $manifestContents,);

            $this->publishTemporaryDirectory($temporaryDirectory, $destination,);

        }
        finally {
            if ($zipOpened) {
                $zip->close();
            }

            if (is_dir($temporaryDirectory)) {
                $this->removeTemporaryDirectory($temporaryDirectory);
            }
        }
    }

    /**
     * Executes an archive operation while holding an exclusive lock for
     * this firmware. Lock files deliberately remain in the storage root:
     * deleting an archive must never delete the lock used by waiting
     * requests.
     *
     * @template T
     * @param callable(): T $operation
     * @return T
     */
    public function synchronized(string $firmwareId, callable $operation): mixed
    {
        $this->assertFirmwareId($firmwareId);
        $this->ensureRoot();

        $root = realpath($this->archiveRoot);

        if ($root === false || is_link($this->archiveRoot)) {
            throw new RuntimeException(
                'Unable to resolve safe firmware archive lock storage.',
            );
        }

        $lockPath = $root
            . DIRECTORY_SEPARATOR
            . '.firmware-binary-archive-'
            . strtolower($firmwareId)
            . '.lock';

        if (is_link($lockPath)) {
            throw new RuntimeException(
                'Refusing to use a symbolic-link firmware archive lock.',
            );
        }

        $handle = @fopen($lockPath, 'c+b');

        if ($handle === false) {
            throw new RuntimeException(
                'Unable to open the firmware archive lock.',
            );
        }

        $locked = false;

        try {
            clearstatcache(true, $lockPath);

            if (is_link($lockPath) || !is_file($lockPath)) {
                throw new RuntimeException(
                    'The firmware archive lock is not a safe regular file.',
                );
            }

            $resolvedLockPath = realpath($lockPath);

            if (
                $resolvedLockPath === false
                || dirname($resolvedLockPath) !== $root
            ) {
                throw new RuntimeException(
                    'The firmware archive lock is outside its storage root.',
                );
            }

            if (!flock($handle, LOCK_EX | LOCK_NB)) {
                throw new RuntimeException(
                    'A firmware binary archive operation is already in progress. Retry this operation shortly.',
                );
            }

            $locked = true;

            return $operation();
        } finally {
            if ($locked) {
                flock($handle, LOCK_UN);
            }

            fclose($handle);
        }
    }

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
    public function matches(string $firmwareId, iterable $artifacts): bool
    {
        $directory = $this->resolveArchiveDirectory($firmwareId);

        if ($directory === null) {
            return false;
        }

        $manifest = $this->readManifest($directory);

        if (
            !isset($manifest['files'])
            || !is_array($manifest['files'])
            || !isset($manifest['zip'])
            || !is_array($manifest['zip'])
        ) {
            throw new RuntimeException(
                'The existing firmware archive manifest is incomplete.',
            );
        }

        $expectedFiles = [];
        $expectedZipEntries = [];
        $latestBinaryMetadata = null;
        $entryNames = [];
        $binaryCount = 0;
        $totalBinaryBytes = 0;

        foreach ($artifacts as $index => $artifact) {
            $this->validateArtifact($artifact);

            ++$binaryCount;

            if ($binaryCount > 1000) {
                throw new RuntimeException(
                    'The expected archive exceeds the 1,000 binary-file limit.',
                );
            }

            if ($artifact['sizeBytes'] > 25 * 1024 * 1024) {
                throw new RuntimeException(
                    'A binary artifact exceeds the 25 MB per-file archive limit.',
                );
            }

            if (
                $artifact['sizeBytes']
                > 100 * 1024 * 1024 - $totalBinaryBytes
            ) {
                throw new RuntimeException(
                    'The expected archive exceeds the 100 MB total binary limit.',
                );
            }

            $contents = $artifact['contents'];
            $checksum = hash('sha256', $contents);
            $size = strlen($contents);

            if (
                $size !== $artifact['sizeBytes']
                || !hash_equals(
                    strtolower($artifact['sha256']),
                    $checksum,
                )
            ) {
                throw new RuntimeException(
                    'The expected binary artifact failed integrity verification.',
                );
            }

            $entryName = sprintf(
                'builds/%s/%04d-%s',
                strtolower($artifact['buildJobId']),
                $index,
                $artifact['fileName'],
            );

            if (isset($entryNames[$entryName])) {
                throw new RuntimeException(
                    'Duplicate binary archive entry detected.',
                );
            }

            $entryNames[$entryName] = true;

            $expectedZipEntries[$entryName] = [
                'sha256' => $checksum,
                'sizeBytes' => $size,
            ];

            $expectedFiles[] = [
                'build_job_id' => strtolower($artifact['buildJobId']),
                'file_name' => $artifact['fileName'],
                'archive_path' => $entryName,
                'size_bytes' => $size,
                'sha256' => $checksum,
                'latest_successful' => $artifact['latestSuccessful'],
            ];

            if ($artifact['latestSuccessful']) {
                if ($latestBinaryMetadata !== null) {
                    throw new RuntimeException(
                        'More than one latest successful firmware binary was selected.',
                    );
                }

                $latestBinaryMetadata = [
                    'file_name' => 'firmware.bin',
                    'size_bytes' => $size,
                    'sha256' => $checksum,
                ];
            }

            $totalBinaryBytes += $size;

            unset($contents);
        }

        if ($binaryCount === 0) {
            return false;
        }

        if ($manifest['files'] !== $expectedFiles) {
            return false;
        }

        if (($manifest['latest_binary'] ?? null) !== $latestBinaryMetadata) {
            return false;
        }

        if (
            ($manifest['zip']['file_name'] ?? null)
            !== 'firmware-binaries.zip'
        ) {
            return false;
        }

        // Verify ZIP metadata using filesystem hashing. Do not load the
        // complete ZIP into memory.
        $zipPath = $this->getZipFilePath($firmwareId);

        if ($zipPath === null) {
            return false;
        }

        $this->verifyZip($zipPath, $expectedZipEntries);

        $latestBinaryPath = $directory
            . DIRECTORY_SEPARATOR
            . 'firmware.bin';

        if ($latestBinaryMetadata === null) {
            if (
                file_exists($latestBinaryPath)
                || is_link($latestBinaryPath)
            ) {
                return false;
            }

            return true;
        }

        if (
            is_link($latestBinaryPath)
            || !is_file($latestBinaryPath)
            || !is_readable($latestBinaryPath)
        ) {
            return false;
        }

        $storedSize = filesize($latestBinaryPath);
        $storedChecksum = hash_file('sha256', $latestBinaryPath);

        return (
            $storedSize !== false
            && $storedChecksum !== false
            && $storedSize === $latestBinaryMetadata['size_bytes']
            && hash_equals(
                $latestBinaryMetadata['sha256'],
                $storedChecksum,
            )
        );
    }

    public function readLatestBinary(string $firmwareId): ?string
    {
        $directory = $this->resolveArchiveDirectory($firmwareId);

        if ($directory === null) {
            return null;
        }

        $manifest = $this->readManifest($directory);
        $metadata = $manifest['latest_binary'] ?? null;

        if (!is_array($metadata)) {
            return null;
        }

        $path = $directory . DIRECTORY_SEPARATOR . 'firmware.bin';

        if (is_link($path) || !is_file($path) || !is_readable($path)) {
            throw new RuntimeException('The archived firmware binary is unavailable.');
        }

        $contents = file_get_contents($path);

        if ($contents === false) {
            throw new RuntimeException('Unable to read the archived firmware binary.');
        }

        if (
            strlen($contents) !== ($metadata['size_bytes'] ?? -1)
            || !hash_equals(
                (string) ($metadata['sha256'] ?? ''),
                hash('sha256', $contents),
            )
        ) {
            throw new RuntimeException('The archived firmware binary failed integrity verification.');
        }

        return $contents;
    }

    public function getZipFilePath(string $firmwareId): ?string
    {
        $directory = $this->resolveArchiveDirectory($firmwareId);

        if ($directory === null) {
            return null;
        }

        $manifest = $this->readManifest($directory);
        $metadata = $manifest['zip'] ?? null;

        if (!is_array($metadata)) {
            throw new RuntimeException('The firmware archive manifest has no ZIP metadata.',);
        }

        $path = $directory . DIRECTORY_SEPARATOR . 'firmware-binaries.zip';

        if (is_link($path) || !is_file($path) || !is_readable($path)) {
            throw new RuntimeException('The archived firmware ZIP is unavailable.',);
        }

        $resolvedPath = realpath($path);
        $resolvedDirectory = realpath($directory);

        if ($resolvedPath === false || $resolvedDirectory === false || dirname($resolvedPath) !== $resolvedDirectory) {
            throw new RuntimeException('The archived firmware ZIP is outside its storage directory.',);
        }

        $size = filesize($resolvedPath);
        $checksum = hash_file('sha256', $resolvedPath);

        if ($size === false || $checksum === false || !isset($metadata['size_bytes'], $metadata['sha256']) || !is_int($metadata['size_bytes']) || !is_string($metadata['sha256']) || $size !== $metadata['size_bytes'] || !hash_equals(strtolower($metadata['sha256']), $checksum)) {
            throw new RuntimeException('The archived firmware ZIP failed integrity verification.',);
        }

        return $resolvedPath;
    }

    public function readZip(string $firmwareId): ?string
    {
        $directory = $this->resolveArchiveDirectory($firmwareId);

        if ($directory === null) {
            return null;
        }

        $manifest = $this->readManifest($directory);
        $metadata = $manifest['zip'] ?? null;

        if (!is_array($metadata)) {
            throw new RuntimeException('The firmware archive manifest has no ZIP metadata.');
        }

        $path = $directory . DIRECTORY_SEPARATOR . 'firmware-binaries.zip';

        if (is_link($path) || !is_file($path) || !is_readable($path)) {
            throw new RuntimeException('The archived firmware ZIP is unavailable.');
        }

        $contents = file_get_contents($path);

        if ($contents === false) {
            throw new RuntimeException('Unable to read the archived firmware ZIP.');
        }

        if (
            strlen($contents) !== ($metadata['size_bytes'] ?? -1)
            || !hash_equals(
                (string) ($metadata['sha256'] ?? ''),
                hash('sha256', $contents),
            )
        ) {
            throw new RuntimeException('The archived firmware ZIP failed integrity verification.');
        }

        return $contents;
    }

    public function hasArchive(string $firmwareId): bool
    {
        $directory = $this->resolveArchiveDirectory($firmwareId);

        if ($directory === null) {
            return false;
        }

        $manifestPath = $directory . DIRECTORY_SEPARATOR . 'manifest.json';

        if (is_link($manifestPath) || !is_file($manifestPath)) {
            return false;
        }

        $this->readManifest($directory);

        return true;
    }

    public function delete(string $firmwareId): void
    {
        $this->assertFirmwareId($firmwareId);

        $root = realpath($this->archiveRoot);

        if ($root === false) {
            return;
        }

        if (is_link($this->archiveRoot)) {
            throw new RuntimeException('Firmware archive root must not be a symbolic link.');
        }

        $directory = $root . DIRECTORY_SEPARATOR . $firmwareId;

        if (is_link($directory)) {
            throw new RuntimeException('Refusing to delete a symbolic-link firmware archive.');
        }

        if (!is_dir($directory)) {
            return;
        }

        $resolved = realpath($directory);

        if ($resolved === false || dirname($resolved) !== $root) {
            throw new RuntimeException('Firmware archive directory is outside its storage root.');
        }

        $this->removeTemporaryDirectory($resolved);
    }


    /**
     * @param array<string, array{sha256: string, sizeBytes: int}> $expectedEntries
     */
    private function verifyZip(string $zipPath, array $expectedEntries): void
    {
        if (
            is_link($zipPath)
            || !is_file($zipPath)
            || !is_readable($zipPath)
        ) {
            throw new RuntimeException(
                'The completed firmware ZIP is unavailable.',
            );
        }

        $zip = new ZipArchive();

        if (
            $zip->open(
                $zipPath,
                ZipArchive::RDONLY | ZipArchive::CHECKCONS,
            ) !== true
        ) {
            throw new RuntimeException(
                'The completed firmware ZIP is invalid.',
            );
        }

        try {
            if ($zip->numFiles !== count($expectedEntries)) {
                throw new RuntimeException(
                    'The completed firmware ZIP has an unexpected entry count.',
                );
            }

            foreach ($expectedEntries as $entryName => $expected) {
                $contents = $zip->getFromName($entryName);

                if (
                    $contents === false
                    || strlen($contents) !== $expected['sizeBytes']
                    || !hash_equals(
                        $expected['sha256'],
                        hash('sha256', $contents),
                    )
                ) {
                    throw new RuntimeException(
                        sprintf(
                            'ZIP entry "%s" failed integrity verification.',
                            $entryName,
                        ),
                    );
                }

                unset($contents);
            }
        } finally {
            $zip->close();
        }
    }

    /**
     * Publishes a fully verified archive with one atomic directory rename.
     *
     * Windows may temporarily deny directory renames while another
     * process scans newly created files. Retry those transient failures
     * without ever exposing a partially populated permanent archive.
     */
    private function publishTemporaryDirectory(
        string $temporaryDirectory,
        string $destination,
    ): void {
        $maximumAttempts = PHP_OS_FAMILY === 'Windows' ? 8 : 1;

        for ($attempt = 0; $attempt < $maximumAttempts; ++$attempt) {
            clearstatcache(true, $temporaryDirectory);
            clearstatcache(true, $destination);

            if (file_exists($destination) || is_link($destination)) {
                throw new RuntimeException(
                    'A firmware binary archive already exists.',
                );
            }

            if (@rename($temporaryDirectory, $destination)) {
                return;
            }

            if (
                !is_dir($temporaryDirectory)
                || is_link($temporaryDirectory)
            ) {
                break;
            }

            if ($attempt < $maximumAttempts - 1) {
                $delayMicroseconds = min(
                    1_000_000,
                    100_000 * (2 ** $attempt),
                );

                usleep($delayMicroseconds);
            }
        }

        throw new RuntimeException(
            'Unable to finalize the permanent firmware archive.',
        );
    }

    private function readManifest(string $directory): array
    {
        $path = $directory . DIRECTORY_SEPARATOR . 'manifest.json';

        if (is_link($path) || !is_file($path) || !is_readable($path)) {
            throw new RuntimeException('The firmware archive manifest is unavailable.');
        }

        $contents = file_get_contents($path);

        if ($contents === false) {
            throw new RuntimeException('Unable to read the firmware archive manifest.');
        }

        try {
            $manifest = json_decode($contents, true, 16, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new RuntimeException('The firmware archive manifest is invalid.', previous: $exception);
        }

        if (
            !is_array($manifest)
            || !isset($manifest['firmware_id'])
            || !is_string($manifest['firmware_id'])
        ) {
            throw new RuntimeException('The firmware archive manifest has an invalid structure.');
        }

        if (strtolower($manifest['firmware_id']) !== basename($directory)) {
            throw new RuntimeException('The firmware archive manifest belongs to another firmware.');
        }

        return $manifest;
    }

    private function resolveArchiveDirectory(string $firmwareId): ?string
    {
        $this->assertFirmwareId($firmwareId);

        $root = realpath($this->archiveRoot);

        if ($root === false) {
            return null;
        }

        if (is_link($this->archiveRoot)) {
            throw new RuntimeException('Firmware archive root must not be a symbolic link.');
        }

        $directory = $root . DIRECTORY_SEPARATOR . $firmwareId;

        if (is_link($directory)) {
            throw new RuntimeException('Firmware archive directory must not be a symbolic link.');
        }

        if (!is_dir($directory)) {
            return null;
        }

        $resolved = realpath($directory);

        if ($resolved === false || dirname($resolved) !== $root) {
            throw new RuntimeException('Firmware archive directory is outside its storage root.');
        }

        return $resolved;
    }

    private function ensureRoot(): void
    {
        if (is_link($this->archiveRoot)) {
            throw new RuntimeException('Firmware archive root must not be a symbolic link.');
        }

        if (!is_dir($this->archiveRoot)) {
            if (!mkdir($this->archiveRoot, 0700, true) && !is_dir($this->archiveRoot)) {
                throw new RuntimeException('Unable to create firmware archive storage.');
            }
        }

        if (is_link($this->archiveRoot) || !is_writable($this->archiveRoot)) {
            throw new RuntimeException('Firmware archive storage is not a safe writable directory.');
        }
    }

    private function writeSecureFile(string $path, string $contents): void
    {
        if (file_exists($path) || is_link($path)) {
            throw new RuntimeException('Refusing to overwrite an existing firmware archive file.');
        }

        $written = file_put_contents($path, $contents, LOCK_EX);

        if ($written === false || $written !== strlen($contents)) {
            throw new RuntimeException('Unable to write a firmware archive file.');
        }

        if (!chmod($path, 0600)) {
            throw new RuntimeException('Unable to secure firmware archive file permissions.');
        }
    }

    private function validateArtifact(array $artifact): void
    {
        foreach (['buildJobId', 'fileName', 'contents', 'sizeBytes', 'sha256', 'latestSuccessful'] as $key) {
            if (!array_key_exists($key, $artifact)) {
                throw new RuntimeException('A binary archive entry is missing required metadata.');
            }
        }

        if (
            !is_string($artifact['buildJobId'])
            || preg_match(
                '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/iD',
                $artifact['buildJobId'],
            ) !== 1
        ) {
            throw new RuntimeException('A binary archive entry has an invalid BuildJob identifier.');
        }

        if (
            !is_string($artifact['fileName'])
            || $artifact['fileName'] === ''
            || basename($artifact['fileName']) !== $artifact['fileName']
            || str_contains($artifact['fileName'], "\0")
            || strtolower(pathinfo($artifact['fileName'], PATHINFO_EXTENSION)) !== 'bin'
        ) {
            throw new RuntimeException('A binary archive entry has an invalid filename.');
        }

        if (
            !is_string($artifact['contents'])
            || !is_int($artifact['sizeBytes'])
            || $artifact['sizeBytes'] < 0
            || !is_string($artifact['sha256'])
            || preg_match('/^[a-f0-9]{64}$/iD', $artifact['sha256']) !== 1
            || !is_bool($artifact['latestSuccessful'])
        ) {
            throw new RuntimeException('A binary archive entry has invalid integrity metadata.');
        }
    }

    private function removeTemporaryDirectory(string $directory): void
    {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator(
                $directory,
                FilesystemIterator::SKIP_DOTS,
            ),
            RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($iterator as $item) {
            $path = $item->getPathname();

            if ($item->isLink()) {
                throw new RuntimeException('Refusing to remove a symbolic link from firmware archive storage.');
            }

            if ($item->isFile()) {
                if (!unlink($path)) {
                    throw new RuntimeException('Unable to remove a firmware archive file.');
                }

                continue;
            }

            if ($item->isDir() && !rmdir($path)) {
                throw new RuntimeException('Unable to remove a firmware archive directory.');
            }
        }

        if (!rmdir($directory)) {
            throw new RuntimeException('Unable to remove firmware archive storage.');
        }
    }

    private function assertFirmwareId(string $firmwareId): void
    {
        if (
            preg_match(
                '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/iD',
                $firmwareId,
            ) !== 1
        ) {
            throw new RuntimeException('Invalid firmware identifier for binary archive storage.');
        }
    }
}
