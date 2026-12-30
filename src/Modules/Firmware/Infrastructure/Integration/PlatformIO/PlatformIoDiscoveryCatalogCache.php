<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Infrastructure\Integration\PlatformIO;

use Random\RandomException;
use RuntimeException;
use Throwable;

final readonly class PlatformIoDiscoveryCatalogCache
{
    private const SCHEMA_VERSION = 1;

    private const MAX_CATALOG_BYTES = 26214400;

    public function __construct(private string $catalogRoot,) {
    }

    /**
     * Execute an operation while holding an exclusive lock for one
     * exact platform version.
     *
     * @template T
     *
     * @param callable(): T $callback
     *
     * @return T
     */
    public function withVersionLock(string $version, callable $callback,): mixed {

        $this->assertVersion($version);

        $root = $this->ensureDirectory($this->catalogRoot);
        $lockDirectory = $this->ensureDirectory($root . DIRECTORY_SEPARATOR . '.locks',);

        $lockPath = $lockDirectory . DIRECTORY_SEPARATOR . hash('sha256', 'platformio/espressif32@' . $version) . '.lock';

        if (is_link($lockPath)) {
            throw new RuntimeException('The PlatformIO discovery cache lock is unsafe.',);
        }

        $lock = fopen($lockPath, 'c+b');

        if ($lock === false) {
            throw new RuntimeException('The PlatformIO discovery cache lock could not be opened.',);
        }

        try {

            if (!flock($lock, LOCK_EX)) {
                throw new RuntimeException('The PlatformIO discovery cache could not be locked.',);
            }

            return $callback();
        }
        finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    public function read(string $version): ?array
    {
        $this->assertVersion($version);

        $directory = $this->getVersionDirectory($version);
        $file = $directory . DIRECTORY_SEPARATOR . 'catalog.json';

        if (!is_dir($directory)) {
            return null;
        }

        if (is_link($directory) || is_link($file)) {
            throw new RuntimeException('The PlatformIO discovery cache contains an unsafe symbolic link.',);
        }

        if (!is_file($file)) {
            return null;
        }

        $size = filesize($file);

        if ($size === false || $size < 2 || $size > self::MAX_CATALOG_BYTES) {
            return null;
        }

        $contents = file_get_contents($file);

        if (!is_string($contents)) {
            return null;
        }

        try {
            $catalog = json_decode($contents, true, 512, JSON_THROW_ON_ERROR,);
        }
        catch (Throwable) {
            return null;
        }

        if (!is_array($catalog) || array_is_list($catalog) || !isset($catalog['checksum']) || !is_string($catalog['checksum'])) {
            return null;
        }

        $checksum = $catalog['checksum'];
        unset($catalog['checksum']);

        try {
            $canonicalContents = json_encode($catalog, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,);
        }
        catch (Throwable) {
            return null;
        }

        if (!hash_equals(hash('sha256', $canonicalContents), $checksum,)) {
            return null;
        }

        if (($catalog['schemaVersion'] ?? null) !== self::SCHEMA_VERSION || ($catalog['platformId'] ?? null) !== 'platformio/espressif32' || ($catalog['platformVersion'] ?? null) !== $version || !is_array($catalog['boards'] ?? null) || !array_is_list($catalog['boards']) || !is_array($catalog['frameworks'] ?? null) || !is_array($catalog['partitionTables'] ?? null)) {
            return null;
        }

        return $catalog;
    }

    /**
     * Persist a complete catalog using a temporary file and rename.
     *
     * The caller must hold the version lock.
     *
     * @param array<string, mixed> $catalog
     * @throws RandomException
     */
    public function write(string $version, array $catalog,): void {

        $this->assertVersion($version);

        $catalog['schemaVersion'] = self::SCHEMA_VERSION;
        $catalog['platformId'] = 'platformio/espressif32';
        $catalog['platformVersion'] = $version;

        unset($catalog['checksum']);

        try {
            $contents = json_encode($catalog, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,);
        }
        catch (Throwable $exception) {
            throw new RuntimeException('The PlatformIO discovery catalog could not be serialized.', 0, $exception,);
        }

        if (strlen($contents) > self::MAX_CATALOG_BYTES) {
            throw new RuntimeException('The PlatformIO discovery catalog exceeds the permitted size.',);
        }

        $catalog['checksum'] = hash('sha256', $contents);

        try {
            $contents = json_encode($catalog, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,);
        }
        catch (Throwable $exception) {
            throw new RuntimeException('The PlatformIO discovery catalog could not be serialized.', 0, $exception,);
        }

        $directory = $this->ensureDirectory($this->getVersionDirectory($version),);

        $temporaryFile = $directory . DIRECTORY_SEPARATOR . '.catalog-' . bin2hex(random_bytes(12)) . '.tmp';

        $handle = fopen($temporaryFile, 'xb');

        if ($handle === false) {
            throw new RuntimeException('A temporary PlatformIO discovery catalog could not be created.',);
        }

        try {

            $length = strlen($contents);
            $written = 0;

            while ($written < $length) {

                $result = fwrite($handle, substr($contents, $written),);

                if ($result === false || $result === 0) {
                    throw new RuntimeException('The PlatformIO discovery catalog could not be written completely.',);
                }

                $written += $result;
            }

            if (!fflush($handle)) {
                throw new RuntimeException('The PlatformIO discovery catalog could not be flushed.',);
            }

            if (function_exists('fsync')) {
                fsync($handle);
            }
        }
        catch (Throwable $exception) {
            fclose($handle);
            @unlink($temporaryFile);

            throw $exception;
        }

        fclose($handle);

        $destination = $directory . DIRECTORY_SEPARATOR . 'catalog.json';

        if (is_link($destination)) {
            @unlink($temporaryFile);

            throw new RuntimeException('The PlatformIO discovery catalog destination is unsafe.',);
        }

        if (!rename($temporaryFile, $destination)) {
            @unlink($temporaryFile);

            throw new RuntimeException('The PlatformIO discovery catalog could not be published.',);
        }
    }

    private function getVersionDirectory(string $version): string
    {
        return rtrim($this->catalogRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'espressif32' . DIRECTORY_SEPARATOR . $version;
    }

    private function ensureDirectory(string $directory): string
    {
        if (is_link($directory)) {
            throw new RuntimeException('The PlatformIO discovery cache contains an unsafe directory link.',);
        }

        if (!is_dir($directory)) {
            if (!mkdir($directory, 0700, true) && !is_dir($directory)) {
                throw new RuntimeException('The PlatformIO discovery cache directory could not be created.',);
            }
        }

        if (is_link($directory)) {
            throw new RuntimeException('The PlatformIO discovery cache directory is unsafe.',);
        }

        $realPath = realpath($directory);

        if ($realPath === false) {
            throw new RuntimeException('The PlatformIO discovery cache directory is unavailable.',);
        }

        return $realPath;
    }

    private function assertVersion(string $version): void
    {
        if (preg_match('/^(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)(?:-[0-9A-Za-z.-]+)?(?:\+[0-9A-Za-z.-]+)?$/D', $version,) !== 1) {
            throw new RuntimeException('A valid exact PlatformIO platform version is required.',);
        }
    }
}
