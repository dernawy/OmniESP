<?php

declare(strict_types=1);

namespace App\Modules\Library\Infrastructure\Archive;

use App\Modules\Library\Application\Contract\LibraryArchiveProcessorInterface;
use App\Modules\Library\Application\DTO\LibraryArchiveProcessingResult;
use FilesystemIterator;
use Random\RandomException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use ZipArchive;

final readonly class SecureZipLibraryArchiveProcessor implements LibraryArchiveProcessorInterface
{
    private const CHUNK_SIZE = 1024 * 1024;

    public function __construct(private string $storageRoot, private int $maxArchiveBytes = 50 * 1024 * 1024, private int $maxEntries = 1000, private int $maxEntryBytes = 25 * 1024 * 1024, private int $maxTotalExtractedBytes = 100 * 1024 * 1024, private int $maxCompressionRatio = 100, private int $maxPathLength = 512,) {

        if (trim($this->storageRoot) === '') {
            throw new RuntimeException('Library storage root cannot be empty.');
        }

        if ($this->maxArchiveBytes < 1 || $this->maxEntries < 1 || $this->maxEntryBytes < 1 || $this->maxTotalExtractedBytes < 1 || $this->maxCompressionRatio < 1 || $this->maxPathLength < 32) {
            throw new RuntimeException('Library archive limits are invalid.');
        }
    }

    /**
     * @throws RandomException
     */
    public function process(string $archivePath, string $libraryId, string $versionId,): LibraryArchiveProcessingResult {

        $this->assertUuid($libraryId);
        $this->assertUuid($versionId);

        $source = $this->resolveArchiveSource($archivePath);
        $archiveSize = filesize($source);

        if ($archiveSize === false || $archiveSize < 1) {
            throw new RuntimeException('The uploaded library archive is empty or unreadable.');
        }

        if ($archiveSize > $this->maxArchiveBytes) {
            throw new RuntimeException('The uploaded library archive exceeds the permitted size.');
        }

        $sourceChecksum = hash_file('sha256', $source);

        if ($sourceChecksum === false) {
            throw new RuntimeException('Unable to calculate the library archive checksum.');
        }

        $root = $this->resolveStorageRoot();
        $libraryDirectory = $root . DIRECTORY_SEPARATOR . $libraryId;

        $this->createDirectory($libraryDirectory);

        $finalDirectory = $libraryDirectory . DIRECTORY_SEPARATOR . $versionId;

        if (file_exists($finalDirectory) || is_link($finalDirectory)) {
            throw new RuntimeException('Storage already exists for this library version.');
        }

        $stagingDirectory = $libraryDirectory . DIRECTORY_SEPARATOR . '.staging-' . bin2hex(random_bytes(16));

        if (!mkdir($stagingDirectory, 0700)) {
            throw new RuntimeException('Unable to create the library archive staging directory.');
        }

        $zip = new ZipArchive();
        $opened = false;

        try {

            $openResult = $zip->open($source, ZipArchive::CHECKCONS);

            if ($openResult !== true) {
                throw new RuntimeException('The uploaded file is not a valid, consistent ZIP archive.');
            }

            $opened = true;

            $entries = $this->inspectEntries($zip);

            $contentDirectory = $stagingDirectory . DIRECTORY_SEPARATOR . 'content';

            if (!mkdir($contentDirectory, 0700)) {
                throw new RuntimeException('Unable to create the library extraction directory.');
            }

            $extractedFiles = [];
            $totalExtractedBytes = 0;

            foreach ($entries as $entry) {

                if ($entry['directory']) {

                    $this->createExtractionDirectory($contentDirectory, $entry['path'],);

                    continue;
                }

                $bytesWritten = $this->extractFile($zip, $entry['index'], $contentDirectory, $entry['path'], $entry['size'], $totalExtractedBytes,);

                $totalExtractedBytes += $bytesWritten;
                $extractedFiles[] = $entry['path'];
            }

            if ($extractedFiles === []) {
                throw new RuntimeException('The ZIP archive does not contain any files.');
            }

            $zip->close();
            $opened = false;

            // Detect a source file that changed while it was being processed.
            $checksumAfterExtraction = hash_file('sha256', $source);

            if ($checksumAfterExtraction === false || !hash_equals($sourceChecksum, $checksumAfterExtraction)) {
                throw new RuntimeException('The uploaded archive changed during processing.');
            }

            $storedArchive = $stagingDirectory . DIRECTORY_SEPARATOR . 'archive.zip';

            if (!copy($source, $storedArchive)) {
                throw new RuntimeException('Unable to preserve the original library archive.');
            }

            if (!chmod($storedArchive, 0600)) {
                throw new RuntimeException('Unable to secure the stored library archive.');
            }

            $storedChecksum = hash_file('sha256', $storedArchive);
            $storedSize = filesize($storedArchive);

            if ($storedChecksum === false || !hash_equals($sourceChecksum, $storedChecksum) || $storedSize !== $archiveSize) {
                throw new RuntimeException('The stored library archive failed integrity verification.');
            }

            if (!rename($stagingDirectory, $finalDirectory)) {
                throw new RuntimeException('Unable to finalize library archive storage.');
            }

            return new LibraryArchiveProcessingResult(
                archiveStorageKey: $libraryId . '/' . $versionId . '/archive.zip',
                extractedStorageKey: $libraryId . '/' . $versionId . '/content',
                sha256: $sourceChecksum,
                archiveSizeBytes: $archiveSize,
                totalExtractedBytes: $totalExtractedBytes,
                fileCount: count($extractedFiles),
                extractedFiles: $extractedFiles,
            );
        }
        catch (\Throwable $exception) {
            if ($opened) {
                $zip->close();
            }

            $this->removeDirectory($stagingDirectory);

            if ($exception instanceof RuntimeException) {
                throw $exception;
            }

            throw new RuntimeException('The library archive could not be processed safely.', previous: $exception,);
        }
    }

    public function removeVersionStorage(string $libraryId, string $versionId,): void {

        $this->assertUuid($libraryId);
        $this->assertUuid($versionId);

        $root = $this->resolveStorageRoot();

        $libraryDirectory = $root . DIRECTORY_SEPARATOR . $libraryId;

        if (is_link($libraryDirectory)) {
            throw new RuntimeException('The library storage directory must not be a symbolic link.',);
        }

        if (!is_dir($libraryDirectory)) {
            return;
        }

        $realLibraryDirectory = realpath($libraryDirectory);

        if ($realLibraryDirectory === false || !str_starts_with($realLibraryDirectory . DIRECTORY_SEPARATOR, $root . DIRECTORY_SEPARATOR,)) {
            throw new RuntimeException('The library storage directory escapes its configured root.',);
        }

        $versionDirectory = $libraryDirectory . DIRECTORY_SEPARATOR . $versionId;

        if (is_link($versionDirectory)) {
            throw new RuntimeException('The library version storage must not be a symbolic link.',);
        }

        if (!file_exists($versionDirectory)) {
            return;
        }

        if (!is_dir($versionDirectory)) {
            throw new RuntimeException('The library version storage is not a directory.',);
        }

        $realVersionDirectory = realpath($versionDirectory);

        if ($realVersionDirectory === false || !str_starts_with($realVersionDirectory . DIRECTORY_SEPARATOR, $realLibraryDirectory . DIRECTORY_SEPARATOR,)) {
            throw new RuntimeException('The library version storage escapes its library directory.',);
        }

        $this->removeDirectory($versionDirectory);

        if (file_exists($versionDirectory) || is_link($versionDirectory)) {
            throw new RuntimeException('Unable to completely remove the processed library version storage.',);
        }
    }

    /**
     * @return list<array{
     *     index: int,
     *     path: string,
     *     directory: bool,
     *     size: int
     * }>
     */
    private function inspectEntries(ZipArchive $zip): array
    {
        if ($zip->numFiles < 1 || $zip->numFiles > $this->maxEntries) {
            throw new RuntimeException('The ZIP archive contains an invalid number of entries.',);
        }

        $entries = [];
        $pathTypes = [];
        $totalDeclaredBytes = 0;

        for ($index = 0; $index < $zip->numFiles; ++$index) {

            $stat = $zip->statIndex($index);

            if (!is_array($stat) || !isset($stat['name'], $stat['size'], $stat['comp_size'])) {
                throw new RuntimeException('The ZIP archive contains an unreadable entry.',);
            }

            $originalName = $stat['name'];

            if (!is_string($originalName) || $originalName === '') {
                throw new RuntimeException('The ZIP archive contains an invalid entry name.',);
            }

            if (isset($stat['encryption_method']) && (int) $stat['encryption_method'] !== ZipArchive::EM_NONE) {
                throw new RuntimeException('Encrypted library archive entries are not supported.',);
            }

            $isDirectory = str_ends_with($originalName, '/');

            $path = $this->normalizeEntryPath($originalName, $isDirectory,);

            $this->assertEntryFileType($zip, $index, $isDirectory,);

            $size = (int) $stat['size'];
            $compressedSize = (int) $stat['comp_size'];

            if ($size < 0 || $compressedSize < 0) {
                throw new RuntimeException('The ZIP archive contains invalid entry sizes.',);
            }

            if ($isDirectory && $size !== 0) {
                throw new RuntimeException('The ZIP archive contains an invalid directory entry.',);
            }

            if (!$isDirectory) {

                if ($size > $this->maxEntryBytes) {

                    throw new RuntimeException('A library archive entry exceeds the permitted file size.',);
                }

                $totalDeclaredBytes += $size;

                if ($totalDeclaredBytes > $this->maxTotalExtractedBytes) {
                    throw new RuntimeException(
                        'The expanded library archive exceeds the permitted total size.',);
                }

                if ($size > 0) {

                    if ($compressedSize === 0) {
                        throw new RuntimeException('The ZIP archive contains an invalid compression size.',);
                    }

                    if ($size / $compressedSize > $this->maxCompressionRatio) {
                        throw new RuntimeException('The ZIP archive contains an excessive compression ratio.',);
                    }
                }
            }

            $collisionKey = strtolower($path);

            if (array_key_exists($collisionKey, $pathTypes)) {
                throw new RuntimeException('The ZIP archive contains duplicate or case-colliding paths.',);
            }

            $pathTypes[$collisionKey] = $isDirectory;

            $entries[] = [
                'index' => $index,
                'path' => $path,
                'directory' => $isDirectory,
                'size' => $size,
            ];
        }

        /*
         * Validate the complete path hierarchy.
         *
         * Examples rejected:
         *   library.php
         *   library.php/src/file.cpp
         *
         *   Library/
         *   library/file.cpp
         *
         * The second example is rejected because paths are compared
         * case-insensitively for cross-platform filesystem safety.
         */
        foreach ($pathTypes as $path => $isDirectory) {

            $segments = explode('/', $path);

            array_pop($segments);

            $parent = '';

            foreach ($segments as $segment) {

                $parent = $parent === '' ? $segment : $parent . '/' . $segment;

                $parentKey = strtolower($parent);

                if (array_key_exists($parentKey, $pathTypes) && !$pathTypes[$parentKey]) {
                    throw new RuntimeException('The ZIP archive contains a file/directory path conflict.',);
                }
            }

            /*
             * Explicit directory entries and implicit parent directories
             * are both permitted. A duplicate explicit path was already
             * rejected during the first pass.
             */
            if ($isDirectory && $path === '') {
                throw new RuntimeException('The ZIP archive contains an invalid directory path.',);
            }
        }

        return $entries;
    }

    private function normalizeEntryPath(string $name, bool $isDirectory): string
    {
        if (strlen($name) > $this->maxPathLength || str_contains($name, '\\') || str_contains($name, "\0") || preg_match('/[\x00-\x1F\x7F]/', $name) === 1 || str_starts_with($name, '/') || preg_match('/^[a-zA-Z]:/', $name) === 1 || str_contains($name, ':')) {
            throw new RuntimeException('The ZIP archive contains an unsafe entry path.');
        }

        $path = $isDirectory ? substr($name, 0, -1) : $name;

        if ($path === '') {
            throw new RuntimeException('The ZIP archive contains an empty entry path.');
        }

        $segments = explode('/', $path);

        foreach ($segments as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..' || str_ends_with($segment, '.') || str_ends_with($segment, ' ') || preg_match('/^(CON|PRN|AUX|NUL|COM[1-9]|LPT[1-9])(?:\.|$)/i', $segment) === 1) {
                throw new RuntimeException('The ZIP archive contains an unsafe path segment.');
            }
        }

        return implode('/', $segments);
    }

    private function assertEntryFileType(ZipArchive $zip, int $index, bool $isDirectory,): void {

        $opsys = 0;
        $attributes = 0;

        if (!$zip->getExternalAttributesIndex($index, $opsys, $attributes)) {
            return;
        }

        if ($opsys !== ZipArchive::OPSYS_UNIX) {
            return;
        }

        $mode = ($attributes >> 16) & 0xFFFF;
        $type = $mode & 0170000;

        if ($type === 0) {
            return;
        }

        $allowedType = $isDirectory ? 0040000 : 0100000;

        if ($type !== $allowedType) {
            throw new RuntimeException('The ZIP archive contains a symbolic link or unsupported filesystem entry.',);
        }
    }

    private function extractFile(ZipArchive $zip, int $index, string $contentDirectory, string $relativePath, int $expectedSize, int $totalExtractedBytes,): int {

        $destination = $this->resolveExtractionPath($contentDirectory, $relativePath,);

        if (file_exists($destination) || is_link($destination)) {
            throw new RuntimeException('The ZIP archive attempts to overwrite an extracted path.');
        }

        $input = $zip->getStreamIndex($index);

        if ($input === false) {
            throw new RuntimeException('Unable to read a ZIP archive entry.');
        }

        $output = fopen($destination, 'xb');

        if ($output === false) {
            fclose($input);

            throw new RuntimeException('Unable to create an extracted library file.');
        }

        $written = 0;

        try {

            while (!feof($input)) {
                $chunk = fread($input, self::CHUNK_SIZE);

                if ($chunk === false) {
                    throw new RuntimeException('Unable to read a library archive entry.');
                }

                if ($chunk === '') {

                    if (feof($input)) {
                        break;
                    }

                    throw new RuntimeException('The ZIP archive stream stopped unexpectedly.');
                }

                $chunkLength = strlen($chunk);

                $written += $chunkLength;

                if ($written > $this->maxEntryBytes) {
                    throw new RuntimeException('An extracted library file exceeds the permitted size.');
                }

                if ($totalExtractedBytes + $written > $this->maxTotalExtractedBytes) {
                    throw new RuntimeException('The extracted library exceeds the permitted total size.');
                }

                $offset = 0;

                while ($offset < $chunkLength) {

                    $result = fwrite($output, substr($chunk, $offset));

                    if ($result === false || $result === 0) {
                        throw new RuntimeException('Unable to write an extracted library file.');
                    }

                    $offset += $result;
                }
            }

            if ($written !== $expectedSize) {
                throw new RuntimeException('An extracted library file does not match its declared size.');
            }

            if (!chmod($destination, 0600)) {
                throw new RuntimeException('Unable to secure an extracted library file.');
            }
        }
        catch (\Throwable $exception) {
            fclose($input);
            fclose($output);

            if (is_file($destination) || is_link($destination)) {
                @unlink($destination);
            }

            throw $exception;
        }

        fclose($input);
        fclose($output);

        return $written;
    }

    private function resolveExtractionPath(string $contentDirectory, string $relativePath,): string {

        $segments = explode('/', $relativePath);
        $fileName = array_pop($segments);
        $currentDirectory = $contentDirectory;

        foreach ($segments as $segment) {
            $currentDirectory .= DIRECTORY_SEPARATOR . $segment;
            $this->createDirectory($currentDirectory);
        }

        $realParent = realpath($currentDirectory);
        $realRoot = realpath($contentDirectory);

        if ($realParent === false || $realRoot === false || ($realParent !== $realRoot && !str_starts_with($realParent . DIRECTORY_SEPARATOR, $realRoot . DIRECTORY_SEPARATOR,))) {
            throw new RuntimeException('The extracted library path escapes its storage directory.');
        }

        return $realParent . DIRECTORY_SEPARATOR . $fileName;
    }

    private function createExtractionDirectory(string $contentDirectory, string $relativePath,): void {

        $this->resolveExtractionPath($contentDirectory, $relativePath . '/.directory-placeholder',);

        $directory = $contentDirectory . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);

        $this->createDirectory($directory);
    }

    private function resolveArchiveSource(string $archivePath): string
    {
        if (is_link($archivePath)) {
            throw new RuntimeException('The uploaded archive must not be a symbolic link.');
        }

        $source = realpath($archivePath);

        if ($source === false || !is_file($source) || !is_readable($source)) {
            throw new RuntimeException('The uploaded library archive is unavailable.');
        }

        return $source;
    }

    private function resolveStorageRoot(): string
    {
        if (is_link($this->storageRoot)) {
            throw new RuntimeException('Library storage root must not be a symbolic link.');
        }

        if (!is_dir($this->storageRoot)) {
            if (!mkdir($this->storageRoot, 0700, true) && !is_dir($this->storageRoot)) {
                throw new RuntimeException('Unable to create the library storage root.');
            }
        }

        if (is_link($this->storageRoot) || !is_writable($this->storageRoot)) {
            throw new RuntimeException('Library storage root is not a safe writable directory.');
        }

        $root = realpath($this->storageRoot);

        if ($root === false || !is_dir($root)) {
            throw new RuntimeException('Unable to resolve the library storage root.');
        }

        return $root;
    }

    private function createDirectory(string $directory): void
    {
        if (is_link($directory)) {
            throw new RuntimeException('Library storage directories must not be symbolic links.');
        }

        if (!is_dir($directory)) {
            if (!mkdir($directory, 0700) && !is_dir($directory)) {
                throw new RuntimeException('Unable to create a library storage directory.');
            }
        }

        if (is_link($directory) || !is_dir($directory)) {
            throw new RuntimeException('A library storage path is not a safe directory.');
        }
    }

    private function assertUuid(string $identifier): void
    {
        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/iD', $identifier,) !== 1) {
            throw new \InvalidArgumentException('Invalid library or version identifier.');
        }
    }

    private function removeDirectory(string $directory): void
    {
        if (!is_dir($directory) || is_link($directory)) {
            return;
        }

        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS,), RecursiveIteratorIterator::CHILD_FIRST,);

        foreach ($iterator as $item) {

            $path = $item->getPathname();

            if ($item->isLink() || $item->isFile()) {
                @unlink($path);
            }
            elseif ($item->isDir()) {
                @rmdir($path);
            }
        }

        @rmdir($directory);
    }
}
