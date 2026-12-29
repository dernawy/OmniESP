<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Infrastructure\Integration\PlatformIO;

use PharData;
use Psr\Cache\InvalidArgumentException;
use Random\RandomException;
use RecursiveIteratorIterator;
use RuntimeException;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Throwable;
use ZipArchive;

final readonly class PlatformIoBoardCatalogProvider
{
    private const CACHE_PREFIX = 'platformio_espressif32_board_catalog_v1_';

    private const MAX_ARCHIVE_ENTRIES = 10000;

    private const MAX_BOARD_FILES = 2000;

    private const MAX_BOARD_JSON_BYTES = 1048576;

    private const MAX_TOTAL_BOARD_JSON_BYTES = 20971520;

    public function __construct(
        private PlatformIoRegistryClient $registryClient,
        private CacheInterface $cache,
        private int $catalogTtlSeconds = 86400,
    ) {
    }

    /**
     * Returns the board catalog for one exact PlatformIO platform version.
     *
     * A framework filter is applied after loading the shared, complete
     * version-specific catalog.
     *
     * @return list<array{
     *     id: string,
     *     name: string,
     *     frameworks: list<string>,
     *     metadata: array<string, mixed>
     * }>
     * @throws InvalidArgumentException
     */
    public function getBoards(string $platformVersion, ?string $framework = null,): array {

        $platformVersion = trim($platformVersion);

        if ($platformVersion === '') {
            throw new RuntimeException('A PlatformIO platform version is required.',);
        }

        if ($framework !== null) {

            $framework = strtolower(trim($framework));

            if ($framework === '' || preg_match('/^[a-z0-9_-]+$/D', $framework) !== 1) {
                throw new RuntimeException('The selected framework identifier is invalid.',);
            }
        }

        $cacheKey = self::CACHE_PREFIX . hash('sha256', $platformVersion);

        $boards = $this->cache->get(
            $cacheKey,
            function (ItemInterface $item) use ($platformVersion): array {
                $item->expiresAfter($this->catalogTtlSeconds);

                return $this->downloadAndReadCatalog($platformVersion);
            },
        );

        if (!is_array($boards) || !array_is_list($boards)) {
            throw new RuntimeException('The cached PlatformIO board catalog has an invalid structure.',);
        }

        if ($framework === null) {
            return $boards;
        }

        return array_values(

            array_filter($boards, static function (array $board) use ($framework): bool {

                    foreach ($board['frameworks'] as $supportedFramework) {

                        if (strtolower($supportedFramework) === $framework) {
                            return true;
                        }
                    }

                    return false;
                },
            ),
        );
    }

    /**
     * @return list<array{
     *     id: string,
     *     name: string,
     *     frameworks: list<string>,
     *     metadata: array<string, mixed>
     * }>
     * @throws RandomException
     */
    private function downloadAndReadCatalog(string $platformVersion): array
    {
        $temporaryDirectory = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR,) . DIRECTORY_SEPARATOR . 'omniesp-platformio-boards-' . bin2hex(random_bytes(16));

        if (!mkdir($temporaryDirectory, 0700, true)) {
            throw new RuntimeException('A temporary directory for the PlatformIO board catalog could not be created.',);
        }

        $archivePath = null;

        try {

            $archivePath = $this->registryClient->downloadPlatformArchive($platformVersion, $temporaryDirectory,);

            return $this->readBoardDefinitions($archivePath);
        }
        catch (Throwable $exception) {

            if ($exception instanceof RuntimeException) {
                throw $exception;
            }

            throw new RuntimeException(sprintf('The board catalog for PlatformIO version "%s" could not be processed.', $platformVersion,), 0, $exception,);
        }
        finally {

            if (is_string($archivePath) && is_file($archivePath)) {
                unlink($archivePath);
            }

            if (is_dir($temporaryDirectory)) {
                rmdir($temporaryDirectory);
            }
        }
    }

    /**
     * @return list<array{
     *     id: string,
     *     name: string,
     *     frameworks: list<string>,
     *     metadata: array<string, mixed>
     * }>
     */
    private function readBoardDefinitions(string $archivePath): array
    {
        if (!is_file($archivePath)) {
            throw new RuntimeException('The temporary PlatformIO platform archive does not exist.',);
        }

        $extension = strtolower($archivePath);

        if (str_ends_with($extension, '.zip')) {
            return $this->readZipArchive($archivePath);
        }

        if (str_ends_with($extension, '.tar') || str_ends_with($extension, '.tar.gz') || str_ends_with($extension, '.tgz')) {
            return $this->readTarArchive($archivePath);
        }

        throw new RuntimeException('The PlatformIO platform archive format is not supported.',);
    }

    /**
     * Reads ZIP entries without extracting the archive.
     *
     * @return list<array{
     *     id: string,
     *     name: string,
     *     frameworks: list<string>,
     *     metadata: array<string, mixed>
     * }>
     */
    private function readZipArchive(string $archivePath): array
    {
        $archive = new ZipArchive();

        $result = $archive->open($archivePath);

        if ($result !== true) {
            throw new RuntimeException('The downloaded PlatformIO ZIP archive is invalid.',);
        }

        $boards = [];
        $totalBoardBytes = 0;
        $boardFileCount = 0;

        try {

            if ($archive->numFiles > self::MAX_ARCHIVE_ENTRIES) {
                throw new RuntimeException('The PlatformIO archive contains too many entries.',);
            }

            for ($index = 0; $index < $archive->numFiles; ++$index) {

                $entryName = $archive->getNameIndex($index);

                if (!is_string($entryName)) {
                    throw new RuntimeException('The PlatformIO ZIP archive contains an invalid entry name.',);
                }

                $relativePath = $this->normalizeArchivePath($entryName);

                $this->assertZipEntryIsNotUnsafe($archive, $index,);

                if (!$this->isBoardJsonPath($relativePath)) {
                    continue;
                }

                ++$boardFileCount;

                if ($boardFileCount > self::MAX_BOARD_FILES) {
                    throw new RuntimeException('The PlatformIO archive contains too many board definitions.',);
                }

                $statistics = $archive->statIndex($index);
                $entrySize = $statistics['size'] ?? null;

                if (!is_int($entrySize) || $entrySize < 1 || $entrySize > self::MAX_BOARD_JSON_BYTES) {
                    throw new RuntimeException('A PlatformIO board definition exceeds the permitted file size.',);
                }

                $totalBoardBytes += $entrySize;

                if ($totalBoardBytes > self::MAX_TOTAL_BOARD_JSON_BYTES) {
                    throw new RuntimeException('The PlatformIO board definitions exceed the permitted total size.',);
                }

                $content = $archive->getFromIndex($index);

                if (!is_string($content)) {
                    throw new RuntimeException('A PlatformIO board definition could not be read.',);
                }

                $this->addBoardDefinition($boards, $relativePath, $content,);
            }
        }
        finally {
            $archive->close();
        }

        return $this->finalizeCatalog($boards);
    }

    /**
     * Reads TAR/TAR.GZ entries without extracting the archive.
     *
     * @return list<array{
     *     id: string,
     *     name: string,
     *     frameworks: list<string>,
     *     metadata: array<string, mixed>
     * }>
     */
    private function readTarArchive(string $archivePath): array
    {
        try {
            $archive = new PharData($archivePath);
            $iterator = new RecursiveIteratorIterator($archive, RecursiveIteratorIterator::LEAVES_ONLY,);
        }
        catch (Throwable $exception) {
            throw new RuntimeException('The downloaded PlatformIO TAR archive is invalid.', 0, $exception,);
        }

        $boards = [];
        $totalBoardBytes = 0;
        $boardFileCount = 0;
        $entryCount = 0;

        foreach ($iterator as $entryKey => $entry) {

            ++$entryCount;

            if ($entryCount > self::MAX_ARCHIVE_ENTRIES) {
                throw new RuntimeException('The PlatformIO archive contains too many entries.',);
            }

            if (!$entry->isFile() && !$entry->isDir()) {
                throw new RuntimeException('The PlatformIO TAR archive contains an unsupported file entry.',);
            }

            if ($entry->isLink()) {
                throw new RuntimeException('The PlatformIO TAR archive contains a symbolic link.',);
            }

            $relativePath = $this->relativeTarEntryPath((string) $entryKey, $archivePath,);

            if (!$this->isBoardJsonPath($relativePath)) {
                continue;
            }

            ++$boardFileCount;

            if ($boardFileCount > self::MAX_BOARD_FILES) {
                throw new RuntimeException('The PlatformIO archive contains too many board definitions.',);
            }

            $entrySize = $entry->getSize();

            if ($entrySize < 1 || $entrySize > self::MAX_BOARD_JSON_BYTES) {
                throw new RuntimeException('A PlatformIO board definition exceeds the permitted file size.',);
            }

            $totalBoardBytes += $entrySize;

            if ($totalBoardBytes > self::MAX_TOTAL_BOARD_JSON_BYTES) {
                throw new RuntimeException('The PlatformIO board definitions exceed the permitted total size.',);
            }

            $content = $entry->getContent();

            if (!is_string($content)) {
                throw new RuntimeException('A PlatformIO board definition could not be read.',);
            }

            $this->addBoardDefinition($boards, $relativePath, $content,);
        }

        return $this->finalizeCatalog($boards);
    }

    private function assertZipEntryIsNotUnsafe(ZipArchive $archive, int $index,): void {

        $operatingSystem = 0;
        $attributes = 0;

        if (!$archive->getExternalAttributesIndex($index, $operatingSystem, $attributes,)) {
            return;
        }

        if ($operatingSystem !== ZipArchive::OPSYS_UNIX) {
            return;
        }

        $fileType = ($attributes >> 16) & 0170000;

        if ($fileType === 0120000) {
            throw new RuntimeException('The PlatformIO ZIP archive contains a symbolic link.',);
        }

        if ($fileType !== 0 && $fileType !== 0100000 && $fileType !== 0040000) {
            throw new RuntimeException('The PlatformIO ZIP archive contains an unsupported file type.',);
        }
    }

    private function relativeTarEntryPath(string $entryKey, string $archivePath,): string {

        $normalizedKey = str_replace('\\', '/', $entryKey);
        $archiveMarker = basename($archivePath) . '/';
        $position = strrpos($normalizedKey, $archiveMarker);

        if ($position === false) {
            throw new RuntimeException('A PlatformIO TAR entry has an invalid path.',);
        }

        $relativePath = substr($normalizedKey, $position + strlen($archiveMarker),);

        return $this->normalizeArchivePath($relativePath);
    }

    private function normalizeArchivePath(string $path): string
    {
        if ($path === '' || str_contains($path, "\0") || str_contains($path, '\\') || str_starts_with($path, '/') || preg_match('/^[a-z]:/i', $path) === 1) {
            throw new RuntimeException('The PlatformIO archive contains an unsafe entry path.',);
        }

        $segments = explode('/', $path);
        $normalizedSegments = [];

        foreach ($segments as $segment) {

            if ($segment === '..') {
                throw new RuntimeException('The PlatformIO archive contains a path traversal entry.',);
            }

            if ($segment === '' || $segment === '.') {
                continue;
            }

            $normalizedSegments[] = $segment;
        }

        if ($normalizedSegments === []) {
            return '';
        }

        return implode('/', $normalizedSegments);
    }

    private function isBoardJsonPath(string $relativePath): bool
    {
        $segments = explode('/', $relativePath);
        $lastIndex = count($segments) - 1;

        return $lastIndex >= 1 && $segments[$lastIndex - 1] === 'boards' && str_ends_with(strtolower($segments[$lastIndex]), '.json',);
    }

    /**
     * @param array<string, array{
     *     id: string,
     *     name: string,
     *     frameworks: list<string>,
     *     metadata: array<string, mixed>
     * }> $boards
     */
    private function addBoardDefinition(array &$boards, string $relativePath, string $content,): void {

        $segments = explode('/', $relativePath);
        $filename = $segments[count($segments) - 1];
        $identifier = substr($filename, 0, -5);

        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,127}$/D', $identifier,) !== 1) {
            throw new RuntimeException('A PlatformIO board definition has an invalid identifier.',);
        }

        if (isset($boards[$identifier])) {
            throw new RuntimeException(sprintf('The PlatformIO archive contains duplicate board identifier "%s".', $identifier,),);
        }

        try {
            $metadata = json_decode($content, true, 512, JSON_THROW_ON_ERROR,);
        }
        catch (Throwable $exception) {
            throw new RuntimeException(sprintf('The PlatformIO board definition "%s" contains invalid JSON.', $identifier,), 0, $exception,);
        }

        if (!is_array($metadata) || array_is_list($metadata)) {
            throw new RuntimeException(sprintf('The PlatformIO board definition "%s" has an invalid JSON structure.', $identifier,),);
        }

        $name = $metadata['name'] ?? $identifier;

        if (!is_string($name) || trim($name) === '') {
            throw new RuntimeException(sprintf('The PlatformIO board definition "%s" has an invalid name.', $identifier,),);
        }

        $frameworks = $metadata['frameworks'] ?? [];

        if (!is_array($frameworks) || !array_is_list($frameworks)) {
            throw new RuntimeException(sprintf('The PlatformIO board definition "%s" has an invalid framework list.', $identifier,),);
        }

        $normalizedFrameworks = [];

        foreach ($frameworks as $framework) {

            if (!is_string($framework) || trim($framework) === '') {
                throw new RuntimeException(sprintf('The PlatformIO board definition "%s" contains an invalid framework identifier.', $identifier,),);
            }

            $normalizedFrameworks[strtolower(trim($framework))] = strtolower(trim($framework));
        }

        $normalizedFrameworks = array_values($normalizedFrameworks);
        sort($normalizedFrameworks);

        $metadata['frameworks'] = $normalizedFrameworks;

        $boards[$identifier] = ['id' => $identifier, 'name' => trim($name), 'frameworks' => $normalizedFrameworks, 'metadata' => $metadata,];
    }

    /**
     * @param array<string, array{
     *     id: string,
     *     name: string,
     *     frameworks: list<string>,
     *     metadata: array<string, mixed>
     * }> $boards
     *
     * @return list<array{
     *     id: string,
     *     name: string,
     *     frameworks: list<string>,
     *     metadata: array<string, mixed>
     * }>
     */
    private function finalizeCatalog(array $boards): array
    {
        if ($boards === []) {
            throw new RuntimeException('The selected PlatformIO platform version contains no readable board JSON definitions.',);
        }

        $result = array_values($boards);

        usort($result, static function (array $left, array $right): int {$nameComparison = strnatcasecmp($left['name'], $right['name'],);

                return $nameComparison !== 0 ? $nameComparison : strcmp($left['id'], $right['id']);
            },
        );

        return $result;
    }
}
