<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Infrastructure\Persistence\Storage;

use App\Modules\Firmware\Application\Contract\FirmwareArtifactStorageInterface;
use App\Modules\Firmware\Domain\ValueObject\FirmwareSourceFile;
use App\Modules\Firmware\Domain\ValueObject\FirmwareSourceFileMetadata;
use Symfony\Component\Uid\Uuid;

/**
 * Stores firmware source artifacts in attempt-isolated directories.
 *
 * Directory structure:
 *
 * var/firmware-artifacts/{firmwareId}/{attemptId}/
 *
 * Each attempt has a separate lock file outside its artifact directory.
 */
final class FilesystemFirmwareArtifactStorage implements FirmwareArtifactStorageInterface
{
    private string $storageDirectory;

    /**
     * @var array<string, resource>
     */
    private array $workerLockHandles = [];

    public function __construct(string $storageDirectory)
    {
        $this->storageDirectory = $storageDirectory;
    }

    /**
     * Stores a source file atomically within its generation attempt.
     */
    public function store(string $firmwareId, string $attemptId, FirmwareSourceFile $file): void {

        $this->assertIdentifiers($firmwareId, $attemptId);

        $metadata = new FirmwareSourceFileMetadata($file->getPath(), $file->getChecksum(), $file->getSize());

        if (!$metadata->matchesContent($file->getContent())) {
            throw new \InvalidArgumentException('The source file content does not match its metadata.');
        }

        $this->withAttemptLock($firmwareId, $attemptId, LOCK_EX, function () use ($firmwareId, $attemptId, $file): void {

                $directory = $this->getAttemptDirectory($firmwareId, $attemptId, true);

                $destination = $this->resolveFilePath($directory, $file->getPath(), true);

                if (file_exists($destination) || is_link($destination)) {
                    throw new \RuntimeException('A source file already exists at this path for the generation attempt.');
                }

                $temporaryFile = tempnam($directory, '.firmware-');

                if ($temporaryFile === false) {
                    throw new \RuntimeException('Unable to create a temporary firmware artifact file.');
                }

                try {
                    $written = file_put_contents($temporaryFile, $file->getContent(), LOCK_EX);

                    if ($written === false || $written !== $file->getSize()) {
                        throw new \RuntimeException('Unable to write the complete firmware source file.');
                    }

                    if (!chmod($temporaryFile, 0600)) {
                        throw new \RuntimeException('Unable to secure the firmware source file permissions.');
                    }

                    if (!rename($temporaryFile, $destination)) {
                        throw new \RuntimeException('Unable to move the firmware source file into its destination.');
                    }
                }
                finally {
                    if (is_file($temporaryFile) && !is_link($temporaryFile)) {
                        @unlink($temporaryFile);
                    }
                }
            }
        );
    }

    /**
     * Reads a source file from one generation attempt.
     */
    public function read(string $firmwareId, string $attemptId, string $relativePath): ?string {

        $this->assertIdentifiers($firmwareId, $attemptId);

        return $this->withAttemptLock($firmwareId, $attemptId, LOCK_SH, function () use ($firmwareId, $attemptId, $relativePath): ?string {

                $directory = $this->getAttemptDirectory($firmwareId, $attemptId, false);

                if ($directory === null) {
                    return null;
                }

                $path = $this->resolveFilePath($directory, $relativePath, false);

                if (!file_exists($path)) {
                    return null;
                }

                if (is_link($path) || !is_file($path)) {
                    throw new \RuntimeException('The requested firmware artifact is not a regular file.');
                }

                $content = file_get_contents($path);

                if ($content === false) {
                    throw new \RuntimeException('Unable to read the firmware source file.');
                }

                return $content;
            }
        );
    }

    /**
     * Returns all regular source files belonging to one generation attempt.
     *
     * The attempt is protected by a shared lock while its files are read.
     * Symbolic links and unexpected filesystem entries are rejected.
     *
     * @return list<FirmwareSourceFile>
     */
    public function listFiles(string $firmwareId, string $attemptId,): array {
        $this->assertIdentifiers($firmwareId, $attemptId);

        return $this->withAttemptLock(
            $firmwareId,
            $attemptId,
            LOCK_SH,
            function () use ($firmwareId, $attemptId): array {
                $directory = $this->getAttemptDirectory($firmwareId, $attemptId, false,);

                if ($directory === null) {
                    return [];
                }

                $files = [];

                $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS,), \RecursiveIteratorIterator::LEAVES_ONLY,);

                foreach ($iterator as $item) {
                    if ($item->isLink()) {
                        throw new \RuntimeException('Symbolic links are not allowed in firmware artifact storage.',);
                    }

                    if ($item->isDir()) {
                        continue;
                    }

                    if (!$item->isFile()) {
                        throw new \RuntimeException('Firmware artifact storage contains an unexpected filesystem entry.',);
                    }

                    if (count($files) >= 10000) {
                        throw new \RuntimeException('The firmware generation attempt contains too many source files.',);
                    }

                    $absolutePath = $item->getPathname();

                    $relativePath = substr($absolutePath, strlen($directory) + 1,);

                    $relativePath = str_replace(DIRECTORY_SEPARATOR, '/', $relativePath,);

                    $content = file_get_contents($absolutePath);

                    if ($content === false) {
                        throw new \RuntimeException('Unable to read a firmware source artifact.',);
                    }

                    $files[] = new FirmwareSourceFile($relativePath, $content,);
                }

                usort($files, static fn (FirmwareSourceFile $left, FirmwareSourceFile $right,): int => strcmp($left->getPath(), $right->getPath(),),);

                return $files;
            },
        );
    }

    /**
     * Deletes only the artifacts for the specified generation attempt.
     */
    public function delete(string $firmwareId, string $attemptId): void {
        $this->assertIdentifiers($firmwareId, $attemptId);

        $this->withAttemptLock($firmwareId, $attemptId, LOCK_EX, function () use ($firmwareId, $attemptId): void {

            $directory = $this->getAttemptDirectory($firmwareId, $attemptId, false);

            if ($directory === null) {
                return;
            }

            $this->removeDirectoryContents($directory);

            if (!rmdir($directory)) {
                throw new \RuntimeException('Unable to remove the firmware generation attempt directory.');
            }
        });
    }

    public function deleteForFirmware(string $firmwareId): void
    {
        if (!Uuid::isValid($firmwareId)) throw new \InvalidArgumentException('Firmware identifier must be a valid UUID.');
        $root = $this->getStorageRoot(false);
        if ($root === null) return;
        $directory = $root . DIRECTORY_SEPARATOR . strtolower($firmwareId);
        if (is_link($directory)) throw new \RuntimeException('Firmware artifact directories must not be symbolic links.');
        if (!is_dir($directory)) return;
        $real = realpath($directory);
        if ($real === false || dirname($real) !== $root) throw new \RuntimeException('Firmware artifacts are outside their configured storage root.');
        $this->removeDirectoryContents($real);
        if (!rmdir($real)) throw new \RuntimeException('Unable to remove the firmware artifact directory.');
    }

    /**
     * Checks for a regular file in the specified generation attempt.
     */
    public function exists(string $firmwareId, string $attemptId, string $relativePath): bool {

        $this->assertIdentifiers($firmwareId, $attemptId);

        return $this->withAttemptLock($firmwareId, $attemptId, LOCK_SH, function () use ($firmwareId, $attemptId, $relativePath): bool {

            $directory = $this->getAttemptDirectory($firmwareId, $attemptId, false);

            if ($directory === null) {
                return false;
            }

            $path = $this->resolveFilePath($directory, $relativePath, false);

            if (!file_exists($path)) {
                return false;
            }

            if (is_link($path) || !is_file($path)) {
                throw new \RuntimeException('The requested firmware artifact is not a regular file.');
            }

            return true;
        });
    }

    /**
     * Validates both UUID identifiers.
     */
    private function assertIdentifiers(string $firmwareId, string $attemptId): void {

        if (!Uuid::isValid($firmwareId) || !Uuid::isValid($attemptId)) {
            throw new \InvalidArgumentException('Firmware and generation-attempt identifiers must be valid UUIDs.');
        }
    }

    /**
     * Returns a safe attempt directory, optionally creating it.
     */
    private function getAttemptDirectory(string $firmwareId, string $attemptId, bool $create): ?string {

        $root = $this->getStorageRoot($create);

        if ($root === null) {
            return null;
        }

        $firmwareDirectory = $root . DIRECTORY_SEPARATOR . $firmwareId;

        if (!is_dir($firmwareDirectory)) {

            if (!$create) {
                return null;
            }

            if (!mkdir($firmwareDirectory, 0700) && !is_dir($firmwareDirectory)) {
                throw new \RuntimeException('Unable to create the firmware artifact directory.');
            }
        }

        if (is_link($firmwareDirectory)) {
            throw new \RuntimeException('Firmware artifact directories must not be symbolic links.');
        }

        $attemptDirectory = $firmwareDirectory . DIRECTORY_SEPARATOR . $attemptId;

        if (!is_dir($attemptDirectory)) {

            if (!$create) {
                return null;
            }

            if (!mkdir($attemptDirectory, 0700) && !is_dir($attemptDirectory)) {
                throw new \RuntimeException('Unable to create the generation attempt directory.');
            }
        }

        if (is_link($attemptDirectory)) {
            throw new \RuntimeException('Generation attempt directories must not be symbolic links.');
        }

        $realPath = realpath($attemptDirectory);
        $realFirmwarePath = realpath($firmwareDirectory);

        if ($realPath === false || $realFirmwarePath === false || dirname($realPath) !== $realFirmwarePath) {
            throw new \RuntimeException('The generation attempt directory is outside its expected location.');
        }

        return $realPath;
    }

    /**
     * Returns the canonical storage root.
     */
    private function getStorageRoot(bool $create): ?string
    {
        if (!is_dir($this->storageDirectory)) {

            if (!$create) {
                return null;
            }

            if (
                !mkdir($this->storageDirectory, 0700, true) && !is_dir($this->storageDirectory)) {
                throw new \RuntimeException('Unable to create the firmware artifact storage root.');
            }
        }

        if (is_link($this->storageDirectory)) {
            throw new \RuntimeException('The firmware artifact storage root must not be a symbolic link.');
        }

        $realPath = realpath($this->storageDirectory);

        if ($realPath === false || !is_dir($realPath)) {
            throw new \RuntimeException('The firmware artifact storage root is invalid.');
        }

        return $realPath;
    }

    /**
     * Resolves a safe relative file path and creates parent directories when requested.
     */
    private function resolveFilePath(string $attemptDirectory, string $relativePath, bool $createDirectories): string {

        new FirmwareSourceFileMetadata($relativePath, str_repeat('0', 64), 0);

        $segments = explode('/', $relativePath);
        $filename = array_pop($segments);
        $currentDirectory = $attemptDirectory;

        foreach ($segments as $segment) {

            $currentDirectory .= DIRECTORY_SEPARATOR . $segment;

            if (!is_dir($currentDirectory)) {

                if (!$createDirectories) {
                    return $currentDirectory . DIRECTORY_SEPARATOR . $filename;
                }

                if (!mkdir($currentDirectory, 0700) && !is_dir($currentDirectory)) {
                    throw new \RuntimeException('Unable to create a firmware source subdirectory.');
                }
            }

            if (is_link($currentDirectory)) {
                throw new \RuntimeException('Firmware source directories must not be symbolic links.');
            }

            $realDirectory = realpath($currentDirectory);

            if ($realDirectory === false || !str_starts_with($realDirectory . DIRECTORY_SEPARATOR, $attemptDirectory . DIRECTORY_SEPARATOR)) {
                throw new \RuntimeException('The firmware source path escapes its generation directory.');
            }

            $currentDirectory = $realDirectory;
        }

        return $currentDirectory . DIRECTORY_SEPARATOR . $filename;
    }

    /**
     * Runs an operation while holding the lock for one generation attempt.
     */
    private function withAttemptLock(string $firmwareId, string $attemptId, int $lockMode, callable $operation): mixed {

        $root = $this->getStorageRoot(true);

        $firmwareDirectory = $root . DIRECTORY_SEPARATOR . $firmwareId;

        if (!is_dir($firmwareDirectory)) {

            if (!mkdir($firmwareDirectory, 0700) && !is_dir($firmwareDirectory)) {
                throw new \RuntimeException('Unable to create the firmware lock directory.');
            }
        }

        if (is_link($firmwareDirectory)) {
            throw new \RuntimeException('Firmware lock directories must not be symbolic links.');
        }

        $lockDirectory = $firmwareDirectory . DIRECTORY_SEPARATOR . '.locks';

        if (!is_dir($lockDirectory)) {

            if (!mkdir($lockDirectory, 0700) && !is_dir($lockDirectory)) {
                throw new \RuntimeException('Unable to create the generation lock directory.');
            }
        }

        if (is_link($lockDirectory)) {
            throw new \RuntimeException('Generation lock directories must not be symbolic links.');
        }

        $lockPath = $lockDirectory . DIRECTORY_SEPARATOR . $attemptId . '.lock';
        $lockHandle = fopen($lockPath, 'c');

        if ($lockHandle === false) {
            throw new \RuntimeException('Unable to open the firmware generation lock.');
        }

        try {
            if (!flock($lockHandle, $lockMode)) {
                throw new \RuntimeException('Unable to acquire the firmware generation lock.');
            }

            return $operation();
        }
        finally {
            flock($lockHandle, LOCK_UN);
            fclose($lockHandle);
        }
    }

    /**
     * Recursively removes files and directories without following symbolic links.
     */
    private function removeDirectoryContents(string $directory): void
    {
        $entries = scandir($directory);

        if ($entries === false) {
            throw new \RuntimeException('Unable to inspect the firmware artifact directory.');
        }

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $path = $directory . DIRECTORY_SEPARATOR . $entry;

            if (is_link($path)) {
                throw new \RuntimeException('Symbolic links are not allowed in firmware artifact storage.');
            }

            if (is_dir($path)) {
                $this->removeDirectoryContents($path);

                if (!rmdir($path)) {
                    throw new \RuntimeException('Unable to remove a firmware source subdirectory.');
                }

                continue;
            }

            if (!is_file($path) || !unlink($path)) {
                throw new \RuntimeException('Unable to remove a firmware source artifact.');
            }
        }
    }

    /**
     * Acquires an exclusive lock for the lifetime of a generation worker.
     *
     * The operating system releases this lock automatically if the process exits.
     */
    public function acquireWorkerLock(string $firmwareId, string $attemptId): bool {
        $this->assertIdentifiers($firmwareId, $attemptId);

        $key = $firmwareId . ':' . $attemptId;

        if (isset($this->workerLockHandles[$key])) {
            return true;
        }

        $root = $this->getStorageRoot(true);

        $firmwareDirectory = $root . DIRECTORY_SEPARATOR . $firmwareId;

        if (!is_dir($firmwareDirectory)) {
            if (!mkdir($firmwareDirectory, 0700) && !is_dir($firmwareDirectory)) {
                throw new \RuntimeException('Unable to create the firmware worker lock directory.');
            }
        }

        if (is_link($firmwareDirectory)) {
            throw new \RuntimeException('Firmware worker lock directories must not be symbolic links.');
        }

        $lockDirectory = $firmwareDirectory . DIRECTORY_SEPARATOR . '.worker-locks';

        if (!is_dir($lockDirectory)) {
            if (!mkdir($lockDirectory, 0700) && !is_dir($lockDirectory)) {
                throw new \RuntimeException('Unable to create the worker lock directory.');
            }
        }

        if (is_link($lockDirectory)) {
            throw new \RuntimeException('Worker lock directories must not be symbolic links.');
        }

        $lockPath = $lockDirectory . DIRECTORY_SEPARATOR . $attemptId . '.lock';
        $handle = fopen($lockPath, 'c');

        if ($handle === false) {
            throw new \RuntimeException('Unable to open the generation worker lock.');
        }

        if (!flock($handle, LOCK_EX | LOCK_NB)) {
            fclose($handle);

            return false;
        }

        $this->workerLockHandles[$key] = $handle;

        return true;
    }

    /**
     * Releases the generation worker lock held by this storage instance.
     */
    public function releaseWorkerLock(string $firmwareId, string $attemptId): void {
        $this->assertIdentifiers($firmwareId, $attemptId);

        $key = $firmwareId . ':' . $attemptId;
        $handle = $this->workerLockHandles[$key] ?? null;

        if (!is_resource($handle)) {
            return;
        }

        flock($handle, LOCK_UN);
        fclose($handle);

        unset($this->workerLockHandles[$key]);
    }
}
