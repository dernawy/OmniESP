<?php

declare(strict_types=1);

namespace App\Modules\Build\Infrastructure\Compiler;

use App\Modules\Build\Application\Contract\BuildCompilerInterface;
use App\Modules\Build\Application\DTO\BuildExecutionRequest;
use App\Modules\Build\Domain\Enum\BuildArtifactType;
use App\Modules\Build\Domain\ValueObject\BuildArtifact;
use App\Modules\Build\Domain\ValueObject\BuildResult;
use App\Modules\Build\Domain\ValueObject\BuildTarget;
use FilesystemIterator;
use Random\RandomException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;
use Throwable;

#[AutoconfigureTag('app.build_compiler')]
final readonly class PlatformIoCompiler implements BuildCompilerInterface
{

    private string $cacheDirectory;

    public function __construct(
        private string $dockerBinaryPath = 'docker',
        private string $image = 'omniesp-platformio:latest',
        private float $cpuLimit = 2.0,
        private string $memoryLimit = '2g',
        private int $processLimit = 512,
        ?string $cacheDirectory = null,
    ) {

        $this->cacheDirectory = $cacheDirectory !== null && trim($cacheDirectory) !== '' ? $cacheDirectory : sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'omniesp-platformio-cache';

        if (trim($this->dockerBinaryPath) === '') {
            throw new RuntimeException('Docker executable path cannot be empty.');
        }

        if (trim($this->image) === '') {
            throw new RuntimeException('PlatformIO Docker image cannot be empty.');
        }

        if ($this->cpuLimit <= 0 || $this->cpuLimit > 64) {
            throw new RuntimeException('Docker CPU limit must be greater than 0 and no greater than 64.');
        }

        if (!preg_match('/^[1-9][0-9]*[kmg]?$/iD', $this->memoryLimit)) {
            throw new RuntimeException('Docker memory limit is invalid.');
        }

        if ($this->processLimit < 32 || $this->processLimit > 65536) {
            throw new RuntimeException('Docker process limit must be between 32 and 65536.');
        }

        if (str_contains($this->cacheDirectory, ',')) {
            throw new RuntimeException('PlatformIO cache directory cannot contain commas.');
        }
    }

    public function supports(BuildTarget $target): bool
    {
        return $target->platformCode === 'ESP32';
    }

    /**
     * @throws RandomException
     */
    public function compile(BuildExecutionRequest $request): BuildResult
    {
        $workspace = realpath($request->workspaceDirectory);

        if ($workspace === false || !is_dir($workspace)) {
            return BuildResult::failure(
                exitCode: null,
                durationMilliseconds: 0,
                standardError: 'Build workspace does not exist.',
            );
        }

        $configurationFile = $workspace . DIRECTORY_SEPARATOR . 'platformio.ini';

        if (!is_file($configurationFile) || is_link($configurationFile)) {
            return BuildResult::failure(
                exitCode: null,
                durationMilliseconds: 0,
                standardError: 'The workspace does not contain a valid platformio.ini file.',
            );
        }

        $partitionValidationError = $this->validatePartitionTableFile($workspace, $configurationFile,);

        if ($partitionValidationError !== null) {
            return BuildResult::failure(exitCode: null, durationMilliseconds: 0, standardError: $partitionValidationError,);
        }

        if (str_contains($workspace, ',')) {
            return BuildResult::failure(
                exitCode: null,
                durationMilliseconds: 0,
                standardError: 'The build workspace path cannot contain commas when using Docker bind mounts.',
            );
        }

        $cacheDirectory = $this->prepareCacheDirectory();

        if ($cacheDirectory === null) {
            return BuildResult::failure(
                exitCode: null,
                durationMilliseconds: 0,
                standardError: 'Unable to prepare the persistent PlatformIO cache directory.',
            );
        }

        $containerName = $this->createContainerName($request->buildJobId);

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
            'type=bind,source=' . $workspace . ',target=/workspace',
            '--mount',
            'type=bind,source=' . $cacheDirectory . ',target=/opt/platformio',
            '--workdir',
            '/workspace',
            '--env',
            'HOME=/opt/platformio',
            '--env',
            'PLATFORMIO_CORE_DIR=/opt/platformio',
        ];

        // On Linux, run as the worker account so generated files and
        // persistent cache files remain accessible to the worker.
        if (
            DIRECTORY_SEPARATOR === '/'
            && function_exists('posix_geteuid')
            && function_exists('posix_getegid')
        ) {
            $command[] = '--user';
            $command[] = posix_geteuid() . ':' . posix_getegid();
        }

        $command[] = $this->image;
        $command[] = 'pio';
        $command[] = 'run';
        $command[] = '--environment';
        $command[] = $request->target->environment;

        $process = new Process(
            $command,
            null,
            null,
            null,
            $request->timeoutSeconds,
        );

        $startedAt = hrtime(true);
        $progress = 5;

        try {
            $process->run(function (string $type, string $buffer) use ($request, &$progress, $startedAt): void {
                $text = str_replace("\r", "\n", $buffer);
                $normalized = strtolower($text);
                $stage = 'Resolving dependencies';
                $candidate = 10;

                if (str_contains($normalized, 'compiling ')) {
                    $stage = 'Compiling source files';
                    $candidate = 25 + min(48, (int) (substr_count($normalized, 'compiling ') * 1.4));
                } elseif (str_contains($normalized, 'linking ')) {
                    $stage = 'Linking firmware';
                    $candidate = 82;
                } elseif (str_contains($normalized, 'generating ')) {
                    $stage = 'Generating firmware images';
                    $candidate = 88;
                } elseif (str_contains($normalized, 'checking size ')) {
                    $stage = 'Checking firmware size';
                    $candidate = 94;
                } elseif (str_contains($normalized, 'building in ')) {
                    $stage = 'Building firmware';
                    $candidate = 20;
                } elseif (str_contains($normalized, 'scanning dependencies')) {
                    $stage = 'Scanning dependencies';
                    $candidate = 15;
                }

                $elapsedSeconds = (int) ((hrtime(true) - $startedAt) / 1_000_000_000);
                $timeEstimate = min(94, 8 + (int) (log(max(1, $elapsedSeconds + 1), 2) * 5));
                $progress = max($progress, min(95, max($candidate, $timeEstimate)));

                if ($request->onProgress !== null) {
                    ($request->onProgress)($progress, $stage, $type === Process::ERR ? '[stderr] ' . $text : $text);
                }
            });

            $duration = (int) ((hrtime(true) - $startedAt) / 1_000_000);
            $output = $process->getOutput();
            $errorOutput = $process->getErrorOutput();
            $exitCode = $process->getExitCode();

            if ($exitCode !== 0) {
                return BuildResult::failure(
                    exitCode: $exitCode,
                    durationMilliseconds: $duration,
                    standardOutput: $output,
                    standardError: $this->buildErrorOutput($errorOutput, $output),
                );
            }

            return BuildResult::success(
                durationMilliseconds: $duration,
                standardOutput: $output,
                standardError: $errorOutput,
                artifacts: $this->discoverArtifacts(
                    $workspace,
                    $request->target->environment,
                ),
            );
        } catch (ProcessTimedOutException) {
            $duration = (int) ((hrtime(true) - $startedAt) / 1_000_000);

            $this->removeContainer($containerName);

            return BuildResult::failure(
                exitCode: null,
                durationMilliseconds: $duration,
                standardOutput: $process->getOutput(),
                standardError: $this->buildErrorOutput(
                    $process->getErrorOutput(),
                    'Docker build exceeded its configured timeout.',
                ),
            );
        } catch (Throwable $exception) {
            $duration = (int) ((hrtime(true) - $startedAt) / 1_000_000);

            $this->removeContainer($containerName);

            return BuildResult::failure(
                exitCode: null,
                durationMilliseconds: $duration,
                standardOutput: $process->getOutput(),
                standardError: $this->buildErrorOutput(
                    $process->getErrorOutput(),
                    'Docker compiler execution failed: ' . $exception->getMessage(),
                ),
            );
        }
    }

    private function validatePartitionTableFile(string $workspace, string $configurationFile,): ?string {

        $configuration = file_get_contents($configurationFile);

        if ($configuration === false) {
            return 'Unable to read the workspace platformio.ini file.';
        }

        preg_match_all('/^[ \t]*board_build\.partitions[ \t]*=[ \t]*([^\r\n]*)$/mi', $configuration, $matches,);

        if (count($matches[1]) !== 1) {
            return 'The workspace platformio.ini must reference exactly one partition CSV file.';
        }

        $configuredValue = trim($matches[1][0]);

        $commentPosition = strcspn($configuredValue, ';#');
        $filename = trim(substr($configuredValue, 0, $commentPosition));

        if ($filename === '' || strlen($filename) > 128 || str_contains($filename, '..') || str_contains($filename, '/') || str_contains($filename, '\\') || preg_match('/^[a-zA-Z0-9][a-zA-Z0-9._-]*\.csv$/iD', $filename) !== 1) {
            return 'The partition CSV reference in platformio.ini is invalid or unsafe.';
        }

        $partitionPath = $workspace . DIRECTORY_SEPARATOR . $filename;

        if (is_link($partitionPath)) {
            return 'The referenced partition CSV must not be a symbolic link.';
        }

        if (!is_file($partitionPath) || !is_readable($partitionPath)) {
            return sprintf('The referenced partition CSV "%s" is missing or unreadable.', $filename,);
        }

        $realPartitionPath = realpath($partitionPath);

        if ($realPartitionPath === false || dirname($realPartitionPath) !== $workspace) {
            return 'The referenced partition CSV is outside the build workspace root.';
        }

        $size = filesize($realPartitionPath);

        if ($size === false || $size < 1 || $size > 128 * 1024) {
            return 'The referenced partition CSV is empty or exceeds the 128 KiB limit.';
        }

        return null;
    }

    private function prepareCacheDirectory(): ?string
    {
        if (is_link($this->cacheDirectory)) {
            return null;
        }

        if (!is_dir($this->cacheDirectory)) {
            if (!@mkdir($this->cacheDirectory, 0700, true) && !is_dir($this->cacheDirectory)) {
                return null;
            }
        }

        if (is_link($this->cacheDirectory)) {
            return null;
        }

        $realDirectory = realpath($this->cacheDirectory);

        if (
            $realDirectory === false
            || !is_dir($realDirectory)
            || !is_writable($realDirectory)
            || str_contains($realDirectory, ',')
        ) {
            return null;
        }

        return $realDirectory;
    }

    /**
     * @throws RandomException
     */
    private function createContainerName(string $buildJobId): string
    {
        $safeId = strtolower((string) preg_replace('/[^a-zA-Z0-9]/', '', $buildJobId));
        $safeId = substr($safeId, 0, 48);

        if ($safeId === '') {
            $safeId = bin2hex(random_bytes(16));
        }

        return 'omni-build-' . $safeId;
    }

    private function removeContainer(string $containerName): void
    {
        try {
            $cleanup = new Process(
                [$this->dockerBinaryPath, 'rm', '--force', $containerName],
                null,
                null,
                null,
                15,
            );

            $cleanup->run();
        } catch (Throwable) {
            // Preserve the original build failure. Docker's --rm option
            // also removes containers after normal process termination.
        }
    }

    private function buildErrorOutput(string $errorOutput, string $fallback): string
    {
        $errorOutput = trim($errorOutput);

        return $errorOutput !== '' ? $errorOutput : $fallback;
    }

    /**
     * @return list<BuildArtifact>
     */
    private function discoverArtifacts(string $workspace, string $environment): array
    {
        $outputDirectory = $workspace
            . DIRECTORY_SEPARATOR . '.pio'
            . DIRECTORY_SEPARATOR . 'build'
            . DIRECTORY_SEPARATOR . $environment;

        $realOutputDirectory = realpath($outputDirectory);

        if ($realOutputDirectory === false || !is_dir($realOutputDirectory)) {
            return [];
        }

        $artifacts = [];
        $workspacePrefix = rtrim($workspace, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator(
                $realOutputDirectory,
                FilesystemIterator::SKIP_DOTS,
            ),
        );

        foreach ($iterator as $file) {
            if (!$file->isFile() || $file->isLink()) {
                continue;
            }

            $extension = strtolower($file->getExtension());

            $type = match ($extension) {
                'bin' => BuildArtifactType::FIRMWARE_BINARY,
                'elf' => BuildArtifactType::ELF_BINARY,
                'map' => BuildArtifactType::MAP_FILE,
                default => null,
            };

            if ($type === null) {
                continue;
            }

            $realFile = realpath($file->getPathname());

            if (
                $realFile === false
                || !str_starts_with($realFile, $workspacePrefix)
                || !is_readable($realFile)
            ) {
                continue;
            }

            $relativePath = substr($realFile, strlen($workspacePrefix));
            $size = filesize($realFile);
            $checksum = hash_file('sha256', $realFile);

            if ($size === false || $checksum === false) {
                throw new RuntimeException('Unable to inspect a compiler output file.');
            }

            $artifacts[] = new BuildArtifact(
                type: $type,
                fileName: basename($realFile),
                relativePath: str_replace(DIRECTORY_SEPARATOR, '/', $relativePath),
                mediaType: $this->detectMediaType($realFile),
                sizeBytes: $size,
                sha256: $checksum,
            );
        }

        return $artifacts;
    }

    private function detectMediaType(string $filePath): string
    {
        $fileInfo = new \finfo(FILEINFO_MIME_TYPE);
        $mediaType = $fileInfo->file($filePath);

        return is_string($mediaType) && $mediaType !== ''
            ? $mediaType
            : 'application/octet-stream';
    }
}
