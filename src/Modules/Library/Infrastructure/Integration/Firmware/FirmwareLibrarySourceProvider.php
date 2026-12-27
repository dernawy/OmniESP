<?php

declare(strict_types=1);

namespace App\Modules\Library\Infrastructure\Integration\Firmware;

use App\Modules\Firmware\Application\Contract\FirmwareLibrarySourceProviderInterface;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationSnapshot;
use App\Modules\Firmware\Domain\ValueObject\FirmwareSourceFile;
use RuntimeException;
use Symfony\Component\Uid\Uuid;

final readonly class FirmwareLibrarySourceProvider implements FirmwareLibrarySourceProviderInterface
{
    private const MAX_FILES = 1000;
    private const MAX_FILE_BYTES = 25 * 1024 * 1024;
    private const MAX_TOTAL_BYTES = 100 * 1024 * 1024;

    public function __construct(private string $storageRoot,) {
    }

    public function provide(FirmwareGenerationSnapshot $snapshot,): iterable {

        $data = $snapshot->toArray();
        $libraries = $data['libraries'] ?? [];

        if (!is_array($libraries) || !array_is_list($libraries)) {
            throw new RuntimeException('The firmware snapshot contains an invalid library list.',);
        }

        if ($libraries === []) {
            return;
        }

        $root = $this->resolveStorageRoot();
        $writtenPaths = [];
        $totalBytes = 0;
        $fileCount = 0;

        foreach ($libraries as $library) {

            if (!is_array($library)) {
                throw new RuntimeException('The firmware snapshot contains an invalid library entry.',);
            }

            $libraryId = $library['library_id'] ?? null;
            $versionId = $library['version_id'] ?? null;
            $archiveStorageKey = $library['archive_storage_key'] ?? null;
            $archiveChecksum = $library['archive_sha256'] ?? null;
            $files = $library['files'] ?? null;

            if (!is_string($libraryId) || !Uuid::isValid($libraryId) || !is_string($versionId) || !Uuid::isValid($versionId) || !is_string($archiveStorageKey) || !is_string($archiveChecksum) || preg_match('/^[a-f0-9]{64}$/D', $archiveChecksum) !== 1 || !is_array($files) || !array_is_list($files)) {
                throw new RuntimeException('The firmware snapshot contains invalid selected-library metadata.',);
            }

            $libraryId = strtolower($libraryId);
            $versionId = strtolower($versionId);

            $expectedStorageKey = $libraryId . '/' . $versionId . '/archive.zip';

            if ($archiveStorageKey !== $expectedStorageKey) {
                throw new RuntimeException('The selected library archive reference is invalid.',);
            }

            $versionRelativePath = $libraryId . '/' . $versionId;

            $versionDirectory = $this->assertSafeDirectoryPath($root, $versionRelativePath,);

            $archivePath = $versionDirectory . DIRECTORY_SEPARATOR . 'archive.zip';

            $this->assertRegularFileInsideRoot($root, $archivePath);

            $actualArchiveChecksum = hash_file('sha256', $archivePath);

            if ($actualArchiveChecksum === false || !hash_equals($archiveChecksum, $actualArchiveChecksum)) {
                throw new RuntimeException('A selected library archive changed after the firmware snapshot was created.',);
            }

            $contentDirectory = $versionDirectory . DIRECTORY_SEPARATOR . 'content';

            if (is_link($contentDirectory) || !is_dir($contentDirectory)) {
                throw new RuntimeException('A selected library content directory is unavailable.',);
            }

            $realContentDirectory = realpath($contentDirectory);

            if ($realContentDirectory === false || !str_starts_with($realContentDirectory . DIRECTORY_SEPARATOR, $root . DIRECTORY_SEPARATOR,)) {
                throw new RuntimeException('A selected library content directory escapes its storage root.',);
            }

            foreach ($files as $file) {

                if (!is_array($file)) {
                    throw new RuntimeException('The firmware snapshot contains invalid library file metadata.',);
                }

                $relativePath = $file['path'] ?? null;
                $storageRelativePath = $file['storage_path'] ?? $relativePath;
                $expectedSize = $file['size'] ?? null;
                $expectedChecksum = $file['sha256'] ?? null;

                if (!is_string($relativePath) || !is_string($storageRelativePath) || !is_int($expectedSize) || $expectedSize < 0 || $expectedSize > self::MAX_FILE_BYTES || !is_string($expectedChecksum) || preg_match('/^[a-f0-9]{64}$/D', $expectedChecksum) !== 1) {
                    throw new RuntimeException('The firmware snapshot contains invalid library file metadata.',);
                }

                $this->assertSafeRelativePath($relativePath);
                $this->assertSafeRelativePath($storageRelativePath);

                $sourcePath = $realContentDirectory . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $storageRelativePath,);

                $this->assertRegularFileInsideRoot($realContentDirectory, $sourcePath,);

                $actualSize = filesize($sourcePath);

                if ($actualSize === false || $actualSize !== $expectedSize) {
                    throw new RuntimeException(sprintf('Selected library file "%s" changed size after the snapshot was created.', $relativePath,),);
                }

                $actualChecksum = hash_file('sha256', $sourcePath);

                if ($actualChecksum === false || !hash_equals($expectedChecksum, $actualChecksum)) {
                    throw new RuntimeException(sprintf('Selected library file "%s" failed checksum verification.', $relativePath,),);
                }

                $totalBytes += $actualSize;
                ++$fileCount;

                if ($fileCount > self::MAX_FILES || $totalBytes > self::MAX_TOTAL_BYTES) {
                    throw new RuntimeException('Selected libraries exceed the firmware source limits.',);
                }

                $targetPath = sprintf('lib/omni-user-%s/%s', $libraryId, $relativePath,);

                $collisionKey = strtolower($targetPath);

                if (isset($writtenPaths[$collisionKey])) {
                    throw new RuntimeException(sprintf('Selected libraries contain a conflicting generated path "%s".', $targetPath,),);
                }

                $writtenPaths[$collisionKey] = true;

                $contents = file_get_contents($sourcePath);

                if ($contents === false || strlen($contents) !== $expectedSize) {
                    throw new RuntimeException(sprintf('Unable to read selected library file "%s".', $relativePath,),);
                }

                yield new FirmwareSourceFile($targetPath, $contents,);
            }
        }
    }

    private function assertSafeRelativePath(string $path): void
    {
        if ($path === '' || strlen($path) > 512 || str_contains($path, "\0") || str_contains($path, '\\') || str_starts_with($path, '/') || str_contains($path, ':') || preg_match('/[\x00-\x1F\x7F]/', $path) === 1) {
            throw new RuntimeException('A selected library contains an unsafe relative path.',);
        }

        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..' || str_ends_with($segment, '.') || str_ends_with($segment, ' ') || preg_match('/^(CON|PRN|AUX|NUL|COM[1-9]|LPT[1-9])(?:\.|$)/i', $segment,) === 1) {
                throw new RuntimeException('A selected library contains an unsafe path segment.',);
            }
        }
    }

    private function assertRegularFileInsideRoot(string $root, string $path,): void {

        if (is_link($path) || !is_file($path)) {throw new RuntimeException('A selected library file is missing or is not a regular file.',);
        }

        $realPath = realpath($path);

        if ($realPath === false || !str_starts_with($realPath, $root . DIRECTORY_SEPARATOR,)) {
            throw new RuntimeException('A selected library file escapes its storage directory.',);
        }
    }

    private function resolveStorageRoot(): string
    {
        if (is_link($this->storageRoot) || !is_dir($this->storageRoot)) {
            throw new RuntimeException('Library storage root is unavailable or unsafe.',);
        }

        $root = realpath($this->storageRoot);

        if ($root === false || !is_dir($root)) {
            throw new RuntimeException('Unable to resolve the library storage root.',);
        }

        return rtrim($root, DIRECTORY_SEPARATOR);
    }

    private function assertSafeDirectoryPath(string $root, string $relativePath,): string {

        $this->assertSafeRelativePath($relativePath);

        $current = $root;

        foreach (explode('/', $relativePath) as $segment) {

            $current .= DIRECTORY_SEPARATOR . $segment;

            if (is_link($current) || !is_dir($current)) {
                throw new RuntimeException('A selected library directory is missing or unsafe.',);
            }

            $realPath = realpath($current);

            if ($realPath === false || !str_starts_with($realPath . DIRECTORY_SEPARATOR, $root . DIRECTORY_SEPARATOR,)) {
                throw new RuntimeException('A selected library directory escapes its storage root.',);
            }
        }

        return $current;
    }
}
