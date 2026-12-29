<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Infrastructure\Integration\PlatformIO;

use FilesystemIterator;
use Random\RandomException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;
use Throwable;

final readonly class PlatformIoCorePackageInstaller implements PlatformIoCorePackageInstallerInterface
{
    public function __construct(
        private string $dockerBinaryPath = 'docker',
        private string $image = 'omniesp-platformio:latest',
        private float $cpuLimit = 2.0,
        private string $memoryLimit = '2g',
        private int $processLimit = 512,
        private int $installationTimeoutSeconds = 600,
    ) {
        if (trim($this->dockerBinaryPath) === '' || trim($this->image) === '') {
            throw new RuntimeException('PlatformIO Docker configuration is invalid.');
        }

        if ($this->cpuLimit <= 0 || $this->cpuLimit > 64) {
            throw new RuntimeException('PlatformIO Docker CPU limit is invalid.');
        }

        if (!preg_match('/^[1-9][0-9]*[kmg]?$/iD', $this->memoryLimit)) {
            throw new RuntimeException('PlatformIO Docker memory limit is invalid.');
        }

        if ($this->processLimit < 32 || $this->processLimit > 65536) {
            throw new RuntimeException('PlatformIO Docker process limit is invalid.');
        }

        if ($this->installationTimeoutSeconds < 30 || $this->installationTimeoutSeconds > 1800) {
            throw new RuntimeException('PlatformIO installation timeout is invalid.');
        }
    }

    /**
     * Installs one exact platform version into isolated temporary storage.
     *
     * The callback receives the verified board definitions directory.
     * Temporary storage is removed after the callback returns or throws.
     *
     * @template T
     * @param callable(string): T $callback
     * @return T
     * @throws RandomException
     */
    public function withPlatformBoardDirectory(string $version, callable $callback): mixed
    {
        if (preg_match('/^(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)(?:-[0-9A-Za-z.-]+)?(?:\+[0-9A-Za-z.-]+)?$/D', $version) !== 1) {
            throw new RuntimeException('The requested PlatformIO platform version is invalid.');
        }

        $temporaryDirectory = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'omniesp-pio-catalog-' . bin2hex(random_bytes(16));

        if (!mkdir($temporaryDirectory, 0700, true)) {
            throw new RuntimeException('Temporary PlatformIO storage could not be created.');
        }

        try {
            $this->assertSafeTemporaryDirectory($temporaryDirectory);
            $this->installExactPlatform($temporaryDirectory, $version);
            $platformDirectory = $temporaryDirectory . DIRECTORY_SEPARATOR . 'platforms' . DIRECTORY_SEPARATOR . 'espressif32';

            $this->assertVerifiedPlatform($platformDirectory, $version);
            $this->assertSafePlatformPackageTree($platformDirectory);

            $boardsDirectory = $platformDirectory . DIRECTORY_SEPARATOR . 'boards';

            if (!is_dir($boardsDirectory) || is_link($boardsDirectory)) {
                throw new RuntimeException('The installed PlatformIO platform has no valid boards directory.');
            }

            return $callback($boardsDirectory);
        }
        catch (ProcessTimedOutException $exception) {
            throw new RuntimeException('PlatformIO Core timed out while installing the selected platform version.', 0, $exception,);
        }
        catch (Throwable $exception) {

            if ($exception instanceof RuntimeException) {
                throw $exception;
            }

            throw new RuntimeException('PlatformIO Core could not install or inspect the selected platform version.', 0, $exception,);
        }
        finally {
            $this->removeTemporaryDirectory($temporaryDirectory);
        }
    }

    /**
     * @throws RandomException
     */
    private function installExactPlatform(string $storageDirectory, string $version): void
    {
        if (str_contains($storageDirectory, ',')) {
            throw new RuntimeException('The temporary PlatformIO path cannot contain commas.');
        }

        $containerName = 'omni-pio-catalog-' . bin2hex(random_bytes(12));

        $command = [
            $this->dockerBinaryPath,
            'run',
            '--rm',
            '--name',
            $containerName,
            '--network',
            'bridge',
            '--cpus',
            (string) $this->cpuLimit,
            '--memory',
            $this->memoryLimit,
            '--pids-limit',
            (string) $this->processLimit,
            '--mount',
            'type=bind,source=' . $storageDirectory . ',target=/opt/platformio',
            '--env',
            'HOME=/opt/platformio',
            '--env',
            'PLATFORMIO_CORE_DIR=/opt/platformio',
            $this->image,
            'pio',
            'pkg',
            'install',
            '--global',
            '--platform',
            'platformio/espressif32@' . $version,
            '--storage-dir',
            '/opt/platformio',
            '--skip-dependencies',
        ];

        $process = new Process(
            $command,
            null,
            null,
            null,
            $this->installationTimeoutSeconds,
        );

        try {
            $process->run();
        }
        catch (ProcessTimedOutException $exception) {
            $this->removeContainer($containerName);
            throw $exception;
        }

        if (!$process->isSuccessful()) {
            $this->removeContainer($containerName);

            // Keep detailed CLI output in the exception chain for protected
            // application logs. Do not return it directly to the browser.
            throw new RuntimeException('PlatformIO Core package installation failed: ' . trim($process->getErrorOutput() . "\n" . $process->getOutput()),);
        }
    }

    private function assertVerifiedPlatform(string $platformDirectory, string $expectedVersion): void
    {
        if (!is_dir($platformDirectory) || is_link($platformDirectory)) {
            throw new RuntimeException('PlatformIO did not install the requested platform package.');
        }

        $realPlatformDirectory = realpath($platformDirectory);

        if ($realPlatformDirectory === false) {
            throw new RuntimeException('The installed PlatformIO platform path is invalid.');
        }

        $manifestPath = $realPlatformDirectory . DIRECTORY_SEPARATOR . 'platform.json';

        if (!is_file($manifestPath) || is_link($manifestPath)) {
            throw new RuntimeException('The installed PlatformIO platform manifest is missing or unsafe.');
        }

        $manifestSize = filesize($manifestPath);

        if ($manifestSize === false || $manifestSize < 2 || $manifestSize > 1048576) {
            throw new RuntimeException('The installed PlatformIO platform manifest has an invalid size.');
        }

        try {
            $manifest = json_decode((string) file_get_contents($manifestPath), true, 64, JSON_THROW_ON_ERROR,);
        }
        catch (Throwable $exception) {
            throw new RuntimeException('The installed PlatformIO platform manifest is invalid.', 0, $exception);
        }

        if (!is_array($manifest) || ($manifest['name'] ?? null) !== 'espressif32' || ($manifest['version'] ?? null) !== $expectedVersion) {
            throw new RuntimeException('The installed PlatformIO platform does not match the exact requested version.',);
        }
    }

    private function assertSafeTemporaryDirectory(string $directory): void
    {
        if (is_link($directory)) {
            throw new RuntimeException('The temporary PlatformIO storage path is unsafe.');
        }

        $realDirectory = realpath($directory);

        if ($realDirectory === false || !is_dir($realDirectory) || !is_writable($realDirectory)) {
            throw new RuntimeException('The temporary PlatformIO storage directory is unavailable.');
        }
    }

    private function removeContainer(string $containerName): void
    {
        try {

            $process = new Process([$this->dockerBinaryPath, 'rm', '--force', $containerName], null, null, null, 15,);

            $process->run();
        }
        catch (Throwable) {
            // Preserve the original installation failure.
        }
    }

    private function removeTemporaryDirectory(string $directory): void
    {
        if (!is_dir($directory) || is_link($directory)) {
            return;
        }

        try {

            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS,), RecursiveIteratorIterator::CHILD_FIRST,);

            foreach ($iterator as $entry) {
                $path = $entry->getPathname();

                if ($entry->isLink() || $entry->isFile()) {
                    @unlink($path);
                }
                elseif ($entry->isDir()) {
                    @rmdir($path);
                }
            }

            @rmdir($directory);
        }
        catch (Throwable) {
            // Do not hide the original operation result.
            // Failed cleanup should be visible in application monitoring.
        }
    }

    private function assertSafePlatformPackageTree(string $platformDirectory): void
    {
        $realPlatformDirectory = realpath($platformDirectory);

        if ($realPlatformDirectory === false || !is_dir($realPlatformDirectory) || is_link($platformDirectory)) {
            throw new RuntimeException('The installed PlatformIO package directory is unsafe.');
        }

        $prefix = rtrim($realPlatformDirectory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;

        $entryCount = 0;
        $maximumEntries = 10000;
        $maximumRelativePathLength = 512;

        try {

            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($realPlatformDirectory, FilesystemIterator::SKIP_DOTS,), RecursiveIteratorIterator::SELF_FIRST,);

            foreach ($iterator as $entry) {

                ++$entryCount;

                if ($entryCount > $maximumEntries) {
                    throw new RuntimeException('The installed PlatformIO package contains too many entries.',);
                }

                $path = $entry->getPathname();

                if ($entry->isLink()) {
                    throw new RuntimeException(
                        'The installed PlatformIO package contains a symbolic link.',);
                }

                $realPath = realpath($path);

                if ($realPath === false || !str_starts_with($realPath, $prefix)) {
                    throw new RuntimeException('The installed PlatformIO package contains an unsafe path.',);
                }

                $relativePath = substr($realPath, strlen($prefix));

                if ($relativePath === '' || strlen($relativePath) > $maximumRelativePathLength || str_contains($relativePath, "\0") || str_contains($relativePath, '\\')) {
                    throw new RuntimeException('The installed PlatformIO package contains an invalid path.',);
                }

                if (!$entry->isDir() && !$entry->isFile()) {
                    throw new RuntimeException('The installed PlatformIO package contains an unsupported filesystem entry.',);
                }
            }
        }
        catch (RuntimeException $exception) {
            throw $exception;
        }
        catch (Throwable $exception) {
            throw new RuntimeException('The installed PlatformIO package could not be safely inspected.', 0, $exception,);
        }
    }
}
