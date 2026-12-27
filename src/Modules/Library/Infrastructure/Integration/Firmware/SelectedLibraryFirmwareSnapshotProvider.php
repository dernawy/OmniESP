<?php

declare(strict_types=1);

namespace App\Modules\Library\Infrastructure\Integration\Firmware;

use App\Modules\Firmware\Application\Contract\FirmwareSelectedLibrarySnapshotProviderInterface;
use App\Modules\Library\Domain\Repository\ProjectLibrarySelectionRepositoryInterface;
use App\Modules\Library\Domain\Repository\UserLibraryRepositoryInterface;
use App\Modules\Library\Domain\Repository\UserLibraryVersionRepositoryInterface;
use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Symfony\Component\Uid\Uuid;

final readonly class SelectedLibraryFirmwareSnapshotProvider implements FirmwareSelectedLibrarySnapshotProviderInterface
{
    private const MAX_FILES = 1000;
    private const MAX_FILE_BYTES = 25 * 1024 * 1024;
    private const MAX_TOTAL_BYTES = 100 * 1024 * 1024;
    private const MAX_PATH_LENGTH = 512;

    public function __construct(private ProjectLibrarySelectionRepositoryInterface $selectionRepository, private UserLibraryRepositoryInterface $libraryRepository, private UserLibraryVersionRepositoryInterface $versionRepository, private string $storageRoot,) {
    }

    public function createSnapshotForProject(string $projectId): array
    {
        if (!Uuid::isValid($projectId)) {
            throw new \InvalidArgumentException('Invalid project identifier.');
        }

        // Retrieve project selections before accessing the filesystem.
        $selections = $this->selectionRepository->findByProjectId($projectId);

        // No selected libraries means no filesystem snapshot is required.
        if ($selections === []) {
            return [];
        }

        // The storage root is required only when libraries are selected.
        $root = $this->resolveStorageRoot();

        $libraries = [];

        foreach ($selections as $selection) {
            $libraryId = $selection->getLibraryId();
            $versionId = $selection->getVersionId();

            $library = $this->libraryRepository->findById($libraryId);
            $version = $this->versionRepository->findByIdAndLibraryId(
                $versionId,
                $libraryId,
            );

            if ($library === null || $version === null || !$version->isAvailable()) {
                throw new \DomainException(
                    'A selected library version is no longer available.',
                );
            }

            $archive = $version->getArchive();

            $expectedStorageKey = $libraryId . '/' . $versionId . '/archive.zip';

            if ($archive->storageKey() !== $expectedStorageKey) {
                throw new RuntimeException(
                    'A selected library has an invalid archive storage reference.',
                );
            }

            $versionRelativePath = $libraryId . '/' . $versionId;

            $versionDirectory = $this->assertSafeDirectoryPath(
                $root,
                $versionRelativePath,
            );

            $archivePath = $versionDirectory . DIRECTORY_SEPARATOR . 'archive.zip';

            $this->assertContainedRegularFile($root, $archivePath);

            $archiveChecksum = hash_file('sha256', $archivePath);

            if (
                $archiveChecksum === false
                || !hash_equals($archive->sha256(), $archiveChecksum)
            ) {
                throw new RuntimeException(
                    'A selected library archive failed checksum verification.',
                );
            }

            $contentDirectory = $this->assertSafeDirectoryPath(
                $root,
                $versionRelativePath . '/content',
            );

            $files = $this->createFileManifest($root, $contentDirectory);

            [$files, $archiveRootDirectory] = $this->normalizeLibraryRootDirectory(
                $files,
            );

            $this->assertPlatformIoLibraryLayout($files);

            // Verify that normalized extracted paths still match the original ZIP.
            $this->assertExtractedContentMatchesArchive(
                $archivePath,
                $files,
                $archiveRootDirectory,
            );

            $libraries[] = [
                'library_id' => $libraryId,
                'library_name' => $library->getName()->value(),
                'version_id' => $versionId,
                'version' => $version->getVersion()->value(),
                'archive_storage_key' => $archive->storageKey(),
                'archive_sha256' => $archive->sha256(),
                'files' => $files,
            ];
        }

        usort(
            $libraries,
            static fn (array $left, array $right): int =>
            strcmp($left['library_id'], $right['library_id']),
        );

        return $libraries;
    }

    /**
     * Removes a single enclosing directory from a library archive layout.
     *
     * Only normalizes when every file is contained inside the same
     * top-level directory. Archives with root-level files or multiple
     * top-level directories are left unchanged.
     *
     * @param list<array{path: string, size: int, sha256: string}> $files
     *
     * @return array{
     *     0: list<array{path: string, size: int, sha256: string}>,
     *     1: string|null
     * }
     */
    private function normalizeLibraryRootDirectory(array $files): array
    {
        if ($files === []) {
            return [$files, null];
        }

        $rootDirectory = null;

        foreach ($files as $file) {
            $path = $file['path'];
            $separatorPosition = strpos($path, '/');

            // A root-level file means there is no single enclosing directory.
            if ($separatorPosition === false || $separatorPosition === 0) {
                return [$files, null];
            }

            $currentRootDirectory = substr($path, 0, $separatorPosition);

            if ($rootDirectory === null) {
                $rootDirectory = $currentRootDirectory;
                continue;
            }

            if ($currentRootDirectory !== $rootDirectory) {
                return [$files, null];
            }
        }

        if ($rootDirectory === null) {
            return [$files, null];
        }

        $normalizedFiles = [];

        foreach ($files as $file) {

            $prefix = $rootDirectory . '/';

            if (!str_starts_with($file['path'], $prefix)) {
                throw new RuntimeException('The selected library archive has an inconsistent root directory.',);
            }

            $relativePath = substr($file['path'], strlen($prefix));

            $this->assertSafeRelativePath($relativePath);

            $normalizedFiles[] = ['path' => $relativePath, 'storage_path' => $file['path'], 'size' => $file['size'], 'sha256' => $file['sha256'],];
        }

        return [$normalizedFiles, $rootDirectory];
    }

    /**
     * Verifies that every extracted file matches the contents of the
     * checksum-verified original ZIP archive.
     *
     * @param list<array{path: string, size: int, sha256: string}> $files
     */
    private function assertExtractedContentMatchesArchive(
        string $archivePath,
        array $files,
        ?string $archiveRootDirectory = null,
    ): void {
        $zip = new \ZipArchive();

        if ($zip->open($archivePath, \ZipArchive::CHECKCONS) !== true) {
            throw new RuntimeException(
                'Unable to inspect the selected library ZIP archive.',
            );
        }

        $archiveFiles = [];

        try {
            if ($zip->numFiles > self::MAX_FILES) {
                throw new RuntimeException(
                    'The selected library archive contains too many entries.',
                );
            }

            for ($index = 0; $index < $zip->numFiles; ++$index) {
                $stat = $zip->statIndex($index);

                if (
                    !is_array($stat)
                    || !isset($stat['name'], $stat['size'])
                    || !is_string($stat['name'])
                    || !is_int($stat['size'])
                ) {
                    throw new RuntimeException(
                        'The selected library archive contains an unreadable entry.',
                    );
                }

                $name = $stat['name'];

                if (str_ends_with($name, '/')) {
                    continue;
                }

                $this->assertSafeRelativePath($name);

                $relativePath = $name;

                if ($archiveRootDirectory !== null) {
                    $prefix = $archiveRootDirectory . '/';

                    if (!str_starts_with($name, $prefix)) {
                        throw new RuntimeException(
                            'The selected library archive contains a file outside its enclosing directory.',
                        );
                    }

                    $relativePath = substr($name, strlen($prefix));

                    $this->assertSafeRelativePath($relativePath);
                }

                $collisionKey = strtolower($relativePath);

                if (isset($archiveFiles[$collisionKey])) {
                    throw new RuntimeException(
                        'The selected library archive contains duplicate file paths.',
                    );
                }

                if ($stat['size'] > self::MAX_FILE_BYTES) {
                    throw new RuntimeException(
                        'A selected library archive entry exceeds the permitted size.',
                    );
                }

                $stream = $zip->getStreamIndex($index);

                if ($stream === false) {
                    throw new RuntimeException(
                        'Unable to read a file from the selected library archive.',
                    );
                }

                $hashContext = hash_init('sha256');
                $size = 0;

                try {
                    while (!feof($stream)) {
                        $chunk = fread($stream, 1024 * 1024);

                        if ($chunk === false) {
                            throw new RuntimeException(
                                'Unable to read a selected library archive entry.',
                            );
                        }

                        if ($chunk === '') {
                            if (feof($stream)) {
                                break;
                            }

                            throw new RuntimeException(
                                'A selected library archive stream stopped unexpectedly.',
                            );
                        }

                        $size += strlen($chunk);

                        if ($size > self::MAX_FILE_BYTES) {
                            throw new RuntimeException(
                                'A selected library archive entry exceeds the permitted size.',
                            );
                        }

                        hash_update($hashContext, $chunk);
                    }
                } finally {
                    fclose($stream);
                }

                if ($size !== $stat['size']) {
                    throw new RuntimeException(
                        'A selected library archive entry has an inconsistent size.',
                    );
                }

                $archiveFiles[$collisionKey] = [
                    'path' => $relativePath,
                    'size' => $size,
                    'sha256' => hash_final($hashContext),
                ];
            }
        } finally {
            $zip->close();
        }

        if (count($archiveFiles) !== count($files)) {
            throw new RuntimeException(
                'The extracted library file list does not match the original ZIP archive.',
            );
        }

        foreach ($files as $file) {
            $path = $file['path'];
            $collisionKey = strtolower($path);
            $archiveFile = $archiveFiles[$collisionKey] ?? null;

            if (
                $archiveFile === null
                || $archiveFile['path'] !== $path
                || $archiveFile['size'] !== $file['size']
                || !hash_equals($archiveFile['sha256'], $file['sha256'])
            ) {
                throw new RuntimeException(
                    sprintf(
                        'Extracted library file "%s" does not match the original ZIP archive.',
                        $path,
                    ),
                );
            }
        }
    }

    /**
     * Ensures the uploaded archive has a usable PlatformIO library layout
     * at its root, rather than an extra enclosing ZIP directory.
     *
     * @param list<array{path: string, size: int, sha256: string}> $files
     */
    private function assertPlatformIoLibraryLayout(array $files): void
    {
        $supportedSourceExtensions = [
            'h',
            'hh',
            'hpp',
            'hxx',
            'c',
            'cc',
            'cpp',
            'cxx',
            's',
            'S',
        ];

        foreach ($files as $file) {

            $path = $file['path'];

            if ($path === 'library.json' || $path === 'library.properties' || str_starts_with($path, 'src/')) {
                return;
            }

            if (!str_contains($path, '/')) {
                $extension = pathinfo($path, PATHINFO_EXTENSION);

                if (in_array($extension, $supportedSourceExtensions, true)) {
                    return;
                }
            }
        }

        throw new \DomainException('The uploaded ZIP does not contain a PlatformIO library layout at its root. ' . 'Include a src/ directory, a root-level C/C++ source or header, ' . 'or a library.json/library.properties manifest.',);
    }

    /**
     * @return list<array{path: string, size: int, sha256: string}>
     */
    private function createFileManifest(string $root, string $contentDirectory,): array {

        if (is_link($contentDirectory) || !is_dir($contentDirectory)) {
            throw new RuntimeException('A selected library has no valid extracted content directory.',);
        }

        $realContentDirectory = realpath($contentDirectory);

        if ($realContentDirectory === false || !str_starts_with($realContentDirectory . DIRECTORY_SEPARATOR, $root . DIRECTORY_SEPARATOR,)) {
            throw new RuntimeException('A selected library content directory escapes its storage root.',);
        }

        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($realContentDirectory, FilesystemIterator::SKIP_DOTS,), RecursiveIteratorIterator::LEAVES_ONLY,);

        $files = [];
        $totalBytes = 0;

        foreach ($iterator as $item) {

            if ($item->isLink()) {
                throw new RuntimeException('Symbolic links are not allowed in selected library content.',);
            }

            if ($item->isDir()) {
                continue;
            }

            if (!$item->isFile()) {
                throw new RuntimeException('Selected library content contains an unsupported filesystem entry.',);
            }

            if (count($files) >= self::MAX_FILES) {
                throw new RuntimeException('A selected library contains too many files.',);
            }

            $absolutePath = $item->getPathname();

            $relativePath = substr($absolutePath, strlen($realContentDirectory) + 1,);

            $relativePath = str_replace(DIRECTORY_SEPARATOR, '/', $relativePath,);

            $this->assertSafeRelativePath($relativePath);

            $size = filesize($absolutePath);

            if ($size === false || $size > self::MAX_FILE_BYTES) {
                throw new RuntimeException('A selected library file exceeds the permitted size.',);
            }

            $totalBytes += $size;

            if ($totalBytes > self::MAX_TOTAL_BYTES) {
                throw new RuntimeException('A selected library exceeds the permitted total size.',);
            }

            $checksum = hash_file('sha256', $absolutePath);

            if ($checksum === false) {
                throw new RuntimeException('Unable to calculate a selected library file checksum.',);
            }

            $files[] = ['path' => $relativePath, 'size' => $size, 'sha256' => $checksum,];
        }

        usort($files, static fn (array $left, array $right): int => strcmp($left['path'], $right['path']),);

        if ($files === []) {
            throw new RuntimeException('A selected library does not contain any files.',);
        }

        return $files;
    }

    private function assertSafeRelativePath(string $path): void
    {
        if (
            $path === ''
            || strlen($path) > self::MAX_PATH_LENGTH
            || str_contains($path, "\0")
            || str_contains($path, '\\')
            || str_starts_with($path, '/')
            || str_contains($path, ':')
            || preg_match('/[\x00-\x1F\x7F]/', $path) === 1
        ) {
            throw new RuntimeException(
                'A selected library contains an unsafe file path.',
            );
        }

        foreach (explode('/', $path) as $segment) {
            if (
                $segment === ''
                || $segment === '.'
                || $segment === '..'
                || str_ends_with($segment, '.')
                || str_ends_with($segment, ' ')
                || preg_match(
                    '/^(CON|PRN|AUX|NUL|COM[1-9]|LPT[1-9])(?:\.|$)/i',
                    $segment,
                ) === 1
            ) {
                throw new RuntimeException(
                    'A selected library contains an unsafe file path segment.',
                );
            }
        }
    }

    private function assertContainedRegularFile(string $root, string $path,): void {

        if (is_link($path) || !is_file($path)) {
            throw new RuntimeException('A selected library archive is missing or is not a regular file.',);
        }

        $realPath = realpath($path);

        if ($realPath === false || !str_starts_with($realPath, $root . DIRECTORY_SEPARATOR,)) {
            throw new RuntimeException('A selected library archive escapes its storage root.',);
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

        return $root;
    }

    private function assertSafeDirectoryPath(string $root, string $relativePath,): string {

        $this->assertSafeRelativePath($relativePath);

        $currentPath = $root;

        foreach (explode('/', $relativePath) as $segment) {

            $currentPath .= DIRECTORY_SEPARATOR . $segment;

            if (is_link($currentPath) || !is_dir($currentPath)) {
                throw new \RuntimeException('A selected library directory is missing or unsafe.',);
            }

            $realPath = realpath($currentPath);

            if ($realPath === false) {
                throw new \RuntimeException('A selected library directory cannot be resolved.',);
            }

            $normalizedRoot = rtrim($root, DIRECTORY_SEPARATOR);
            $normalizedRealPath = rtrim($realPath, DIRECTORY_SEPARATOR);

            if (!str_starts_with($normalizedRealPath . DIRECTORY_SEPARATOR, $normalizedRoot . DIRECTORY_SEPARATOR,)) {
                throw new \RuntimeException('A selected library directory escapes its storage root.',);
            }
        }

        return $currentPath;
    }
}
