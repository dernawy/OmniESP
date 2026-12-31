<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Infrastructure\Integration\PlatformIO;

use FilesystemIterator;
use Psr\Cache\InvalidArgumentException;
use Random\RandomException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Throwable;

final readonly class PlatformIoBoardCatalogProvider
{
    private const CACHE_PREFIX =
        'platformio_espressif32_board_catalog_v2_';

    private const VERSION_PATTERN =
        '/^(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)(?:-[0-9A-Za-z.-]+)?(?:\+[0-9A-Za-z.-]+)?$/D';

    private const MAX_BOARD_FILES = 2000;

    private const MAX_BOARD_JSON_BYTES = 1048576;

    private const MAX_TOTAL_BOARD_JSON_BYTES = 20971520;

    private const MAX_RELATIVE_PATH_LENGTH = 512;

    public function __construct(
        private PlatformIoCorePackageInstallerInterface $packageInstaller,
        private PlatformIoDiscoveryCatalogCache $catalogCache,
    ) {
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
    public function getBoards(string $platformVersion, ?string $framework = null, ?callable $onStage = null,): array {

        $platformVersion = trim($platformVersion);

        if (preg_match(self::VERSION_PATTERN, $platformVersion) !== 1) {
            throw new RuntimeException('A valid exact PlatformIO platform version is required.',);
        }

        if ($framework !== null) {

            $framework = strtolower(trim($framework));

            if ($framework === '' || preg_match('/^[a-z0-9_-]+$/D', $framework) !== 1) {
                throw new RuntimeException('The selected framework identifier is invalid.',);
            }
        }

        if ($onStage !== null) {
            $onStage('checking');
        }

        $catalog = $this->catalogCache->withVersionLock(
            $platformVersion, function () use ($platformVersion, $framework, $onStage,): array {

                $catalog = $this->catalogCache->read($platformVersion);

                if ($catalog === null) {
                    $catalog = [
                        'platformManifest' => null,
                        'boards' => [],
                        'frameworks' => [],
                        'partitionTables' => [],
                    ];
                }

                $needsInitialCatalog = $catalog['boards'] === [];
                $needsFramework = $framework !== null && !isset($catalog['frameworks'][$framework]);

                if (!$needsInitialCatalog && !$needsFramework) {

                    if ($onStage !== null) {
                        $onStage('cached_retrieval');
                    }

                    return $catalog;
                }

                if ($framework !== null) {
                    $catalog = $this->loadDiscoveryCatalog($platformVersion, $framework, $catalog, $onStage,);
                }
                else
                {
                    $catalog = $this->loadBoardCatalog($platformVersion, $catalog, $onStage,);
                }

                $this->catalogCache->write($platformVersion, $catalog,);

                return $catalog;
            },
        );

        $boards = $catalog['boards'];

        if (!is_array($boards) || !array_is_list($boards)) {
            throw new RuntimeException('The cached PlatformIO board catalog has an invalid structure.',);
        }

        if ($framework !== null) {
            $boards = array_values(array_filter($boards, static function (array $board) use ($framework): bool {return in_array($framework, $board['frameworks'], true,);},),);
        }

        if ($onStage !== null) {
            $onStage('success');
        }

        return $boards;
    }

    /**
     * Return whether each board has a discovered default and Huge Application
     * partition table.
     *
     * @return array<string, array{
     *     board_default: bool,
     *     huge_app: bool
     * }>
     */
    public function getPartitionAvailability(string $platformVersion, string $framework,): array {

        $catalog = $this->catalogCache->read($platformVersion);

        if ($catalog === null) {
            throw new RuntimeException('The PlatformIO discovery catalog is unavailable.');
        }

        $records = $catalog['partitionTables'][$framework] ?? null;

        if (!is_array($records)) {
            throw new RuntimeException('The selected framework has no partition discovery data.');
        }

        $availability = [];

        foreach ($records as $boardId => $record) {

            if (!is_string($boardId) || !is_array($record)) {
                continue;
            }

            $hugeApplication = $record['hugeApplication'] ?? null;

            $availability[$boardId] = [
                'board_default' => ($record['status'] ?? null) === 'available',
                'huge_app' => is_array($hugeApplication) && ($hugeApplication['status'] ?? null) === 'available',
            ];
        }

        return $availability;
    }

    /**
     * Retrieve one verified partition table from the exact version's cache.
     *
     * @return array<string, mixed>
     */
    public function getPartitionTable(string $platformVersion, string $framework, string $boardId, string $mode,): array {

        if (!in_array($mode, ['board_default', 'huge_app'], true)) {
            throw new RuntimeException('The requested partition-table mode is unsupported.');
        }

        $catalog = $this->catalogCache->read($platformVersion);

        if ($catalog === null) {
            throw new RuntimeException('The PlatformIO discovery catalog is unavailable.');
        }

        $record = $catalog['partitionTables'][$framework][$boardId] ?? null;

        if (!is_array($record)) {
            throw new RuntimeException('No partition-table data exists for the selected board.');
        }

        $table = $mode === 'board_default' ? $record : ($record['hugeApplication'] ?? null);

        if (!is_array($table) || ($table['status'] ?? null) !== 'available') {
            throw new RuntimeException('The selected partition table is unavailable for this board and platform version.');
        }

        $content = $table['content'] ?? null;
        $filename = $table['filename'] ?? null;
        $checksum = $table['sha256'] ?? null;
        $size = $table['sizeBytes'] ?? null;

        if (!is_string($content) || $content === '' || strlen($content) > 131072 || !is_string($filename) || $filename === '' || !is_string($checksum) || preg_match('/^[a-f0-9]{64}$/D', $checksum) !== 1 || !is_int($size) || $size !== strlen($content) || !hash_equals($checksum, hash('sha256', $content))) {
            throw new RuntimeException('The cached partition table failed integrity verification.');
        }

        return $table;
    }

    /**
     * @param array<string, mixed> $existingCatalog
     *
     * @return array<string, mixed>
     */
    private function loadDiscoveryCatalog(string $platformVersion, string $framework, array $existingCatalog, ?callable $onStage,): array {

        try {
            return $this->packageInstaller->withPlatformDiscoveryContext(
                $platformVersion,
                $framework,
                function (PlatformIoDiscoveryPackageContext $context) use (
                    $platformVersion,
                    $framework,
                    $existingCatalog,
                    $onStage,
                ): array {
                    if (
                        $context->platformVersion !== $platformVersion
                        || $context->framework !== $framework
                        || ($context->platformManifest['name'] ?? null) !== 'espressif32'
                        || ($context->platformManifest['version'] ?? null) !== $platformVersion
                        || ($context->frameworkManifest['name'] ?? null) !== $context->frameworkPackageName
                        || ($context->frameworkManifest['version'] ?? null) !== $context->frameworkPackageVersion
                    ) {
                        throw new RuntimeException(
                            'The installed PlatformIO discovery packages do not match the requested version and framework.',
                        );
                    }

                    if ($onStage !== null) {
                        $onStage('retrieving');
                    }

                    $boards = $this->readBoardDefinitions(
                        $context->boardsDirectory,
                    );

                    $frameworks = $existingCatalog['frameworks'] ?? [];
                    $partitionTables = $existingCatalog['partitionTables'] ?? [];

                    if (!is_array($frameworks)) {
                        $frameworks = [];
                    }

                    if (!is_array($partitionTables)) {
                        $partitionTables = [];
                    }

                    $frameworks[$framework] = [
                        'packageName' => $context->frameworkPackageName,
                        'packageVersion' => $context->frameworkPackageVersion,
                        'platformManifest' => $context->platformManifest,
                        'frameworkManifest' => $context->frameworkManifest,
                    ];

                    $partitionTables[$framework] = $this->discoverPartitionTables(
                        $context,
                        $boards,
                        $framework,
                    );

                    return [
                        'platformManifest' => $context->platformManifest,
                        'boards' => $boards,
                        'frameworks' => $frameworks,
                        'partitionTables' => $partitionTables,
                    ];
                },
                $onStage,
            );
        } catch (RuntimeException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw new RuntimeException(
                sprintf(
                    'The discovery catalog for PlatformIO version "%s" could not be processed.',
                    $platformVersion,
                ),
                0,
                $exception,
            );
        }
    }

    /**
     * Discover the effective default partition table for every board
     * supporting the selected framework.
     *
     * @param list<array{
     *     id: string,
     *     name: string,
     *     frameworks: list<string>,
     *     metadata: array<string, mixed>
     * }> $boards
     *
     * @return array<string, array<string, mixed>>
     */
    private function discoverPartitionTables(PlatformIoDiscoveryPackageContext $context, array $boards, string $framework,): array {

        $result = [];

        foreach ($boards as $board) {

            if (!in_array($framework, $board['frameworks'], true)) {
                continue;
            }

            $result[$board['id']] = $this->discoverBoardPartitionTable($context->frameworkDirectory, $board['metadata'], $framework,);
        }

        return $result;
    }

    /**
     * Discover the board default and Huge Application partition tables.
     *
     * @param array<string, mixed> $boardMetadata
     *
     * @return array<string, mixed>
     */
    private function discoverBoardPartitionTable(string $frameworkDirectory, array $boardMetadata, string $framework,): array {

        $build = $boardMetadata['build'] ?? [];

        if (!is_array($build)) {

            return [
                'status' => 'unavailable',
                'reason' => 'invalid_board_build_metadata',
                'hugeApplication' => ['status' => 'unavailable', 'reason' => 'invalid_board_build_metadata',],
            ];
        }

        if ($framework === 'arduino') {

            $default = $this->discoverArduinoPartitionTable($frameworkDirectory, $build,);

            $variant = $build['variant'] ?? '';

            $hugeApplication = $this->discoverHugeApplicationPartitionTable($frameworkDirectory, is_string($variant) ? $variant : '', ['variants/' . $variant . '/huge_app.csv', 'tools/partitions/huge_app.csv',],);
        }
        elseif ($framework === 'espidf') {

            $default = $this->discoverEspIdfPartitionTable($frameworkDirectory, $build,);

            $hugeApplication = $this->discoverHugeApplicationPartitionTable($frameworkDirectory, '', ['components/partition_table/huge_app.csv',],);
        }
        else
        {
            $default = ['status' => 'unsupported', 'reason' => 'framework_partition_lookup_not_supported',];

            $hugeApplication = ['status' => 'unsupported', 'reason' => 'framework_partition_lookup_not_supported',];
        }

        $default['hugeApplication'] = $hugeApplication;

        return $default;
    }

    /**
     * Discover a Huge Application preset only when the exact file exists
     * inside the selected framework package.
     *
     * @param list<string> $candidates
     *
     * @return array<string, mixed>
     */
    private function discoverHugeApplicationPartitionTable(string $frameworkDirectory, string $variant, array $candidates,): array {

        foreach ($candidates as $relativePath) {

            if (!$this->isSafeRelativePackagePath($relativePath)) {
                continue;
            }

            $table = $this->readSafePartitionCsv($frameworkDirectory, $relativePath, 'framework',);

            if ($table !== null) {
                return $table;
            }
        }

        return [
            'status' => 'unavailable',
            'reason' => 'huge_application_partition_file_not_found',
            'variant' => $variant !== '' ? $variant : null,
        ];
    }

    /**
     * Arduino lookup follows the Espressif32 Arduino build script:
     *
     * 1. Explicit build.partitions / build.arduino.partitions:
     *    variant-specific file, then framework tools/partitions.
     * 2. Without an explicit filename:
     *    variant partitions.csv, then framework default.csv.
     *
     * @param array<string, mixed> $build
     *
     * @return array<string, mixed>
     */
    private function discoverArduinoPartitionTable(string $frameworkDirectory, array $build,): array {

        $partitions = $build['partitions'] ?? ($build['arduino']['partitions'] ?? null);

        if ($partitions !== null && !is_string($partitions)) {
            return ['status' => 'unavailable', 'reason' => 'invalid_partition_filename',];
        }

        $partitions = is_string($partitions) ? trim($partitions) : '';

        $variant = $build['variant'] ?? '';

        if (!is_string($variant)) {
            return ['status' => 'unavailable', 'reason' => 'invalid_board_variant',];
        }

        $variant = trim($variant);

        if ($variant !== '' && !$this->isSafeRelativePackagePath($variant)) {
            return ['status' => 'unavailable', 'reason' => 'unsafe_board_variant',];
        }

        $candidates = [];

        if ($partitions !== '') {

            if (!$this->isSafeRelativePackagePath($partitions)) {
                return ['status' => 'unavailable', 'reason' => 'unsafe_partition_filename',];
            }

            if ($variant !== '') {
                $candidates[] = ['path' => 'variants/' . $variant . '/' . $partitions, 'source' => 'variant',];
            }

            $candidates[] = ['path' => 'tools/partitions/' . $partitions, 'source' => 'framework',];
        }
        else
        {
            if ($variant !== '') {
                $candidates[] = ['path' => 'variants/' . $variant . '/partitions.csv', 'source' => 'variant',];
            }

            $candidates[] = ['path' => 'tools/partitions/default.csv', 'source' => 'framework_default',];
        }

        foreach ($candidates as $candidate) {

            $table = $this->readSafePartitionCsv($frameworkDirectory, $candidate['path'], $candidate['source'],);

            if ($table !== null) {
                return $table;
            }
        }

        return [
            'status' => 'unavailable',
            'reason' => $partitions !== '' ? 'configured_partition_file_not_found' : 'default_partition_file_not_found',
            'configuredFilename' => $partitions !== '' ? $partitions : null,
            'variant' => $variant !== '' ? $variant : null,
        ];
    }

    /**
     * ESP-IDF uses build.partitions, defaulting to
     * partitions_singleapp.csv, under components/partition_table.
     *
     * @param array<string, mixed> $build
     *
     * @return array<string, mixed>
     */
    private function discoverEspIdfPartitionTable(string $frameworkDirectory, array $build,): array {

        $partitions = $build['partitions'] ?? 'partitions_singleapp.csv';

        if (!is_string($partitions) || trim($partitions) === '' || !$this->isSafeRelativePackagePath($partitions)) {
            return ['status' => 'unavailable', 'reason' => 'invalid_partition_filename',];
        }

        $relativePath = 'components/partition_table/' . trim($partitions);

        $table = $this->readSafePartitionCsv($frameworkDirectory, $relativePath, 'framework',);

        if ($table !== null) {
            return $table;
        }

        return ['status' => 'unavailable', 'reason' => 'configured_partition_file_not_found', 'configuredFilename' => trim($partitions),];
    }

    /**
     * Read a CSV only if it is a regular, bounded file inside the
     * verified framework package tree.
     *
     * @return array<string, mixed>|null
     */
    private function readSafePartitionCsv(string $frameworkDirectory, string $relativePath, string $source,): ?array {

        if (!$this->isSafeRelativePackagePath($relativePath)) {
            return null;
        }

        if (!is_dir($frameworkDirectory) || is_link($frameworkDirectory)) {
            throw new RuntimeException('The installed PlatformIO framework directory is unsafe.',);
        }

        $realFrameworkDirectory = realpath($frameworkDirectory);

        if ($realFrameworkDirectory === false) {
            throw new RuntimeException('The installed PlatformIO framework directory is unavailable.',);
        }

        $candidate = $realFrameworkDirectory . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath,);

        $segments = explode('/', $relativePath);
        $current = $realFrameworkDirectory;

        foreach ($segments as $segment) {

            $current .= DIRECTORY_SEPARATOR . $segment;

            if (is_link($current)) {
                throw new RuntimeException('The PlatformIO framework contains a symbolic link in a partition-table path.',);
            }
        }

        if (!is_file($candidate)) {
            return null;
        }

        $realFile = realpath($candidate);

        $prefix = rtrim($realFrameworkDirectory, DIRECTORY_SEPARATOR,) . DIRECTORY_SEPARATOR;

        if ($realFile === false || !str_starts_with($realFile, $prefix) || is_link($candidate)) {
            throw new RuntimeException('The discovered PlatformIO partition table is outside the framework package.',);
        }

        $size = filesize($realFile);

        if ($size === false || $size < 1 || $size > 1048576) {
            throw new RuntimeException('The discovered PlatformIO partition table has an invalid file size.',);
        }

        $contents = file_get_contents($realFile);

        if (!is_string($contents) || trim($contents) === '') {
            throw new RuntimeException('The discovered PlatformIO partition table could not be read.',);
        }

        return [
            'status' => 'available',
            'source' => $source,
            'filename' => basename($relativePath),
            'relativePath' => $relativePath,
            'content' => $contents,
            'sizeBytes' => strlen($contents),
            'sha256' => hash('sha256', $contents),
        ];
    }

    /**
     * Validate a portable relative path before joining it to a package root.
     */
    private function isSafeRelativePackagePath(string $path): bool
    {
        $path = str_replace('\\', '/', trim($path));

        if ($path === '' || strlen($path) > 512 || str_contains($path, "\0") || str_starts_with($path, '/') || preg_match('/^[A-Za-z]:/', $path) === 1) {
            return false;
        }

        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..' || preg_match('/^[A-Za-z0-9._-]+$/D', $segment) !== 1) {
                return false;
            }
        }

        return true;
    }

    /**
     * Compatibility path for callers that request the board list without
     * selecting a framework.
     *
     * @param array<string, mixed> $existingCatalog
     *
     * @return array<string, mixed>
     */
    private function loadBoardCatalog(string $platformVersion, array $existingCatalog, ?callable $onStage,): array {

        try {
            return $this->packageInstaller->withPlatformBoardDirectory($platformVersion, function (string $boardsDirectory) use ($existingCatalog, $onStage,): array {
                if ($onStage !== null) {
                    $onStage('retrieving');
                }

                return [
                    'platformManifest' => $existingCatalog['platformManifest'] ?? null,
                    'boards' => $this->readBoardDefinitions($boardsDirectory),
                    'frameworks' => $existingCatalog['frameworks'] ?? [],
                    'partitionTables' => $existingCatalog['partitionTables'] ?? [],
                ];
            },
            $onStage,);
        }
        catch (RuntimeException $exception) {
            throw $exception;
        }
        catch (Throwable $exception) {
            throw new RuntimeException('The PlatformIO board catalog could not be processed.', 0, $exception,);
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
    private function loadCatalog(string $platformVersion, ?callable $onStage = null,): array {

        try {
            return $this->packageInstaller->withPlatformBoardDirectory(
                $platformVersion,
                function (string $boardsDirectory) use ($onStage): array {
                    if ($onStage !== null) {
                        $onStage('retrieving');
                    }

                    return $this->readBoardDefinitions($boardsDirectory);
                },
                $onStage,
            );
        }
        catch (RuntimeException $exception) {
            throw $exception;
        }
        catch (Throwable $exception) {
            throw new RuntimeException(sprintf('The board catalog for PlatformIO version "%s" could not be processed.', $platformVersion,), 0, $exception,);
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
    private function readBoardDefinitions(string $boardsDirectory): array
    {
        if (!is_dir($boardsDirectory) || is_link($boardsDirectory)) {
            throw new RuntimeException('The installed PlatformIO package has no safe boards directory.',);
        }

        $realBoardsDirectory = realpath($boardsDirectory);

        if ($realBoardsDirectory === false) {
            throw new RuntimeException('The installed PlatformIO boards directory is unavailable.',);
        }

        $prefix = rtrim($realBoardsDirectory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;

        $boards = [];
        $boardFileCount = 0;
        $totalBoardBytes = 0;

        try {

            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($realBoardsDirectory, FilesystemIterator::SKIP_DOTS,), RecursiveIteratorIterator::SELF_FIRST,);

            foreach ($iterator as $entry) {
                $path = $entry->getPathname();

                if ($entry->isLink()) {
                    throw new RuntimeException('The PlatformIO boards directory contains a symbolic link.',);
                }

                $realPath = realpath($path);

                if ($realPath === false || !str_starts_with($realPath, $prefix)) {
                    throw new RuntimeException('The PlatformIO boards directory contains an unsafe path.',);
                }

                $relativePath = substr($realPath, strlen($prefix));

                // Normalize Windows separators before validating the relative path.
                $relativePath = str_replace('\\', '/', $relativePath);

                if ($relativePath === '' || strlen($relativePath) > self::MAX_RELATIVE_PATH_LENGTH || str_contains($relativePath, "\0")) {
                    throw new RuntimeException('The PlatformIO boards directory contains an invalid path.',);
                }

                if ($entry->isDir()) {
                    continue;
                }

                if (!$entry->isFile()) {
                    throw new RuntimeException('The PlatformIO boards directory contains an unsupported entry.',);
                }

                if (!str_ends_with(strtolower($relativePath), '.json')) {
                    continue;
                }

                ++$boardFileCount;

                if ($boardFileCount > self::MAX_BOARD_FILES) {
                    throw new RuntimeException('The PlatformIO package contains too many board definitions.',);
                }

                $size = filesize($realPath);

                if ($size === false || $size < 1 || $size > self::MAX_BOARD_JSON_BYTES) {
                    throw new RuntimeException('A PlatformIO board definition exceeds the permitted file size.',);
                }

                $totalBoardBytes += $size;

                if ($totalBoardBytes > self::MAX_TOTAL_BOARD_JSON_BYTES) {
                    throw new RuntimeException('The PlatformIO board definitions exceed the permitted total size.',);
                }

                $content = file_get_contents($realPath);

                if (!is_string($content)) {
                    throw new RuntimeException('A PlatformIO board definition could not be read.',);
                }

                $this->addBoardDefinition($boards, $relativePath, $content,);
            }
        }
        catch (RuntimeException $exception) {
            throw $exception;
        }
        catch (Throwable $exception) {
            throw new RuntimeException('The installed PlatformIO board definitions could not be inspected.', 0, $exception,);
        }

        return $this->finalizeCatalog($boards);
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

        $filename = basename($relativePath);
        $identifier = substr($filename, 0, -5);

        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,127}$/D', $identifier,) !== 1) {
            throw new RuntimeException('A PlatformIO board definition has an invalid identifier.',);
        }

        if (isset($boards[$identifier])) {
            throw new RuntimeException(sprintf('The PlatformIO package contains duplicate board identifier "%s".', $identifier,),);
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

            if (!is_string($framework) || trim($framework) === '' || preg_match('/^[a-zA-Z0-9_-]+$/D', trim($framework),) !== 1) {
                throw new RuntimeException(sprintf('The PlatformIO board definition "%s" contains an invalid framework identifier.', $identifier,),);
            }

            $normalized = strtolower(trim($framework));
            $normalizedFrameworks[$normalized] = $normalized;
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

        usort($result, static function (array $left, array $right): int {

                $nameComparison = strnatcasecmp($left['name'], $right['name'],);

                return $nameComparison !== 0 ? $nameComparison : strcmp($left['id'], $right['id']);
            },
        );

        return $result;
    }
}
