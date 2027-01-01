<?php

declare(strict_types=1);

namespace App\Tests\Modules\Firmware\Unit\Infrastructure\Integration\PlatformIO;

use App\Modules\Firmware\Infrastructure\Integration\PlatformIO\PlatformIoCorePackageInstaller;
use App\Modules\Firmware\Infrastructure\Integration\PlatformIO\PlatformIoProcessResult;
use App\Modules\Firmware\Infrastructure\Integration\PlatformIO\PlatformIoProcessRunnerInterface;
use Random\RandomException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class PlatformIoDiscoveryContextInstallerTest extends TestCase
{
    private string $temporaryRoot;


    /**
     * @throws RandomException
     */
    protected function setUp(): void
    {
        $this->temporaryRoot = sys_get_temp_dir()
            . DIRECTORY_SEPARATOR
            . 'omniesp-discovery-context-'
            . bin2hex(random_bytes(8));

        self::assertTrue(mkdir($this->temporaryRoot, 0700, true));
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->temporaryRoot);
    }

    /**
     * @throws RandomException
     */
    public function testItInstallsTheExactPlatformAndItsDeclaredFrameworkPackage(): void
    {
        $runner = new DiscoveryContextFakeProcessRunner();
        $installer = $this->createInstaller($runner);

        $context = $installer->withPlatformDiscoveryContext(
            '7.1.2',
            'arduino',
            static function ($context) {
                self::assertDirectoryExists($context->platformDirectory);
                self::assertDirectoryExists($context->boardsDirectory);
                self::assertDirectoryExists($context->frameworkDirectory);

                self::assertSame('7.1.2', $context->platformVersion);
                self::assertSame('arduino', $context->framework);
                self::assertSame(
                    'framework-arduinoespressif32',
                    $context->frameworkPackageName,
                );
                self::assertSame('4.20017.0', $context->frameworkPackageVersion);

                return $context;
            },
        );

        self::assertSame(
            'framework-arduinoespressif32',
            $context->frameworkManifest['name'],
        );

        self::assertCount(2, $runner->installationCommands);

        self::assertContains(
            '--platform',
            $runner->installationCommands[0],
        );

        self::assertContains(
            '--tool',
            $runner->installationCommands[1],
        );

        self::assertContains(
            'platformio/framework-arduinoespressif32@~4.20017.0',
            $runner->installationCommands[1],
        );

        self::assertSame(
            4200,
            $runner->installationTimeouts[1],
            'Framework installation must use the configured 4,200-second timeout.',
        );

        self::assertStringContainsString(
            'type=volume,source=',
            implode(' ', $runner->installationCommands[1]),
        );

        self::assertCount(1, $runner->createdVolumes);
        self::assertSame(
            $runner->createdVolumes,
            $runner->removedVolumes,
            'The temporary Docker volume must be removed after successful export.',
        );

        self::assertCount(1, $runner->exportCommands);
        self::assertStringContainsString(
            'type=volume,source=',
            implode(' ', $runner->exportCommands[0]),
        );
        self::assertStringContainsString(
            'type=bind,source=',
            implode(' ', $runner->exportCommands[0]),
        );
        self::assertStringContainsString(
            'zipfile.ZipFile',
            implode(' ', $runner->exportCommands[0]),
        );

        $exportScript = $runner->exportCommands[0][array_key_last(
            $runner->exportCommands[0],
        )];

        self::assertStringContainsString(
            'chr(92) in segment',
            $exportScript,
            'The Python exporter must validate backslashes without PHP heredoc escaping.',
        );
        self::assertStringContainsString(
            'files={entry_count}/{entry_limit}',
            $exportScript,
            'The exporter must report the actual file count when a safety limit is exceeded.',
        );
        self::assertStringContainsString(
            'entry_limit = 20000',
            $exportScript,
            'The exporter must allow up to 20,000 framework files.',
        );

        $installerReflection = new \ReflectionClass(
            PlatformIoCorePackageInstaller::class,
        );

        self::assertSame(
            20000,
            $installerReflection->getConstant('MAX_PACKAGE_ENTRIES'),
            'PHP archive verification must use the same 20,000-entry limit as the exporter.',
        );

        self::assertStringContainsString(
            'uncompressed_bytes={total_bytes}/{byte_limit}',
            $exportScript,
            'The exporter must report the actual uncompressed size when a safety limit is exceeded.',
        );
        self::assertSame([1800], $runner->exportTimeouts);

        self::assertDirectoryDoesNotExist($runner->storageDirectory);
    }

    public function testItRejectsAFrameworkNotDeclaredByTheSelectedPlatform(): void
    {
        $runner = new DiscoveryContextFakeProcessRunner();
        $installer = $this->createInstaller($runner);

        try {
            $installer->withPlatformDiscoveryContext(
                '7.1.2',
                'unknown-framework',
                static fn ($context) => $context,
            );

            self::fail('An undeclared framework should be rejected.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString(
                'does not declare framework',
                $exception->getMessage(),
            );
        } catch (RandomException $e) {
        }

        self::assertCount(1, $runner->installationCommands);
        self::assertSame([], $runner->createdVolumes);
        self::assertDirectoryDoesNotExist($runner->storageDirectory);
    }

    public function testItRemovesTemporaryStorageWhenTheContextCallbackThrows(): void
    {
        $runner = new DiscoveryContextFakeProcessRunner();
        $installer = $this->createInstaller($runner);

        try {
            $installer->withPlatformDiscoveryContext(
                '7.1.2',
                'arduino',
                static function (): never {
                    throw new RuntimeException('Context callback failure.');
                },
            );

            self::fail('The callback exception should propagate.');
        } catch (RuntimeException $exception) {
            self::assertSame(
                'Context callback failure.',
                $exception->getMessage(),
            );
        } catch (RandomException $e) {
        }

        self::assertDirectoryDoesNotExist($runner->storageDirectory);
        self::assertSame(
            $runner->createdVolumes,
            $runner->removedVolumes,
        );
    }

    public function testItRejectsInvalidFrameworkIdentifiersBeforeExecutingDocker(): void
    {
        $runner = new DiscoveryContextFakeProcessRunner();
        $installer = $this->createInstaller($runner);

        try {
            $installer->withPlatformDiscoveryContext(
                '7.1.2',
                '../arduino',
                static fn ($context) => $context,
            );

            self::fail('An invalid framework identifier should be rejected.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString(
                'framework identifier is invalid',
                $exception->getMessage(),
            );
        } catch (RandomException $e) {
        }

        self::assertSame([], $runner->installationCommands);
        self::assertSame([], $runner->createdVolumes);
    }

    public function testItCleansUpWhenDockerCannotCreateTheFrameworkArchive(): void
    {
        $runner = new DiscoveryContextFakeProcessRunner(exportMode: 'failure');
        $installer = $this->createInstaller($runner);

        try {
            $installer->withPlatformDiscoveryContext(
                '7.1.2',
                'arduino',
                static fn ($context) => $context,
            );

            self::fail('A failed Docker archive command must be rejected.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString(
                'could not be exported and verified',
                $exception->getMessage(),
            );
        } catch (RandomException $e) {
        }

        self::assertSame($runner->createdVolumes, $runner->removedVolumes);
        self::assertDirectoryDoesNotExist($runner->storageDirectory);
    }

    public function testItCleansUpTheTemporaryVolumeAndStorageWhenFrameworkExportTimesOut(): void
    {
        $runner = new DiscoveryContextFakeProcessRunner(exportMode: 'timeout');
        $installer = $this->createInstaller($runner);

        try {
            $installer->withPlatformDiscoveryContext(
                '7.1.2',
                'arduino',
                static fn ($context) => $context,
            );

            self::fail('A timed-out framework export must fail.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString(
                'could not be exported and verified',
                $exception->getMessage(),
            );
            self::assertInstanceOf(
                ProcessTimedOutException::class,
                $exception->getPrevious(),
            );
        }

        self::assertSame($runner->createdVolumes, $runner->removedVolumes);
        self::assertDirectoryDoesNotExist($runner->storageDirectory);
    }

    public function testItRejectsACorruptFrameworkArchiveAndCleansUpTemporaryResources(): void
    {
        $runner = new DiscoveryContextFakeProcessRunner(exportMode: 'corrupt');
        $installer = $this->createInstaller($runner);

        try {
            $installer->withPlatformDiscoveryContext(
                '7.1.2',
                'arduino',
                static fn ($context) => $context,
            );

            self::fail('A corrupt framework archive must be rejected.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString(
                'could not be exported and verified',
                $exception->getMessage(),
            );
            self::assertStringContainsString(
                'valid ZIP archive',
                $exception->getPrevious()?->getMessage() ?? '',
            );
        } catch (RandomException $e) {
        }

        self::assertSame($runner->createdVolumes, $runner->removedVolumes);
        self::assertDirectoryDoesNotExist($runner->storageDirectory);
    }

    private function createInstaller(DiscoveryContextFakeProcessRunner $runner,): PlatformIoCorePackageInstaller {

        return new PlatformIoCorePackageInstaller(
            processRunner: $runner,
            dockerBinaryPath: 'docker',
            image: 'omniesp-platformio:latest',
            cpuLimit: 2.0,
            memoryLimit: '2g',
            processLimit: 512,
            installationTimeoutSeconds: 4200,
            temporaryStorageRoot: $this->temporaryRoot,
        );
    }

    private function removeDirectory(string $directory): void
    {
        if (!is_dir($directory) || is_link($directory)) {
            return;
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(
                $directory,
                \FilesystemIterator::SKIP_DOTS,
            ),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($iterator as $entry) {
            if ($entry->isLink() || $entry->isFile()) {
                @unlink($entry->getPathname());
            } elseif ($entry->isDir()) {
                @rmdir($entry->getPathname());
            }
        }

        @rmdir($directory);
    }
}

final class DiscoveryContextFakeProcessRunner implements PlatformIoProcessRunnerInterface
{
    /** @var list<list<string>> */
    public array $installationCommands = [];

    /** @var list<int> */
    public array $installationTimeouts = [];

    /** @var list<list<string>> */
    public array $exportCommands = [];

    /** @var list<int> */
    public array $exportTimeouts = [];

    /** @var list<string> */
    public array $createdVolumes = [];

    /** @var list<string> */
    public array $removedVolumes = [];

    public ?string $storageDirectory = null;

    public function __construct(
        private readonly string $exportMode = 'success',
    ) {
    }

    /**
     * @throws \JsonException
     */
    public function run(array $command, int $timeoutSeconds,): PlatformIoProcessResult {

        if (($command[1] ?? null) === 'volume') {
            return $this->handleVolumeCommand($command);
        }

        if (($command[1] ?? null) === 'rm') {
            return new PlatformIoProcessResult(0);
        }

        if (($command[1] ?? null) !== 'run') {
            return new PlatformIoProcessResult(
                1,
                '',
                'Unexpected Docker command.',
            );
        }

        if (in_array('--platform', $command, true)) {
            $this->installationCommands[] = $command;
            $this->installationTimeouts[] = $timeoutSeconds;

            return $this->installPlatform($command);
        }

        if (in_array('--tool', $command, true)) {
            $this->installationCommands[] = $command;
            $this->installationTimeouts[] = $timeoutSeconds;

            return $this->installFramework($command);
        }

        if ($this->isExportCommand($command)) {
            $this->exportCommands[] = $command;
            $this->exportTimeouts[] = $timeoutSeconds;

            if ($this->exportMode === 'timeout') {
                throw new ProcessTimedOutException(
                    new Process(['php', '-r', 'exit(0);']),
                    ProcessTimedOutException::TYPE_GENERAL,
                    (float) $timeoutSeconds,
                );
            }

            if ($this->exportMode === 'failure') {
                return new PlatformIoProcessResult(
                    1,
                    '',
                    'Simulated framework archive export failure.',
                );
            }

            return $this->exportFramework($command);
        }

        return new PlatformIoProcessResult(
            1,
            '',
            'Unexpected Docker run command.',
        );
    }

    /**
     * @param list<string> $command
     */
    private function handleVolumeCommand(array $command): PlatformIoProcessResult
    {
        $operation = $command[2] ?? null;

        if ($operation === 'create') {
            $volumeName = $command[3] ?? '';

            if ($volumeName === '') {
                return new PlatformIoProcessResult(
                    1,
                    '',
                    'Docker volume name was not supplied.',
                );
            }

            $this->createdVolumes[] = $volumeName;

            return new PlatformIoProcessResult(
                0,
                $volumeName,
            );
        }

        if ($operation === 'rm') {
            $volumeName = $command[array_key_last($command)] ?? '';

            $this->removedVolumes[] = $volumeName;

            return new PlatformIoProcessResult(0);
        }

        return new PlatformIoProcessResult(
            1,
            '',
            'Unexpected Docker volume command.',
        );
    }

    /**
     * @param list<string> $command
     */
    private function installPlatform(array $command): PlatformIoProcessResult
    {
        $mount = $this->findMount($command, 'type=bind,source=');

        if ($mount === null) {
            return new PlatformIoProcessResult(
                1,
                '',
                'Platform installation bind mount was not supplied.',
            );
        }

        $this->storageDirectory = $this->extractMountSource(
            $mount,
            'type=bind,source=',
            ',target=/opt/platformio',
        );

        $platformDirectory = $this->storageDirectory
            . DIRECTORY_SEPARATOR . 'espressif32';

        $boardsDirectory = $platformDirectory
            . DIRECTORY_SEPARATOR . 'boards';

        if (!mkdir($boardsDirectory, 0700, true)) {
            return new PlatformIoProcessResult(
                1,
                '',
                'Unable to create fake platform package.',
            );
        }

        file_put_contents(
            $platformDirectory . DIRECTORY_SEPARATOR . 'platform.json',
            json_encode([
                'name' => 'espressif32',
                'version' => '7.1.2',
                'frameworks' => [
                    'arduino' => [
                        'package' => 'framework-arduinoespressif32',
                    ],
                ],
                'packages' => [
                    'framework-arduinoespressif32' => [
                        'type' => 'framework',
                        'optional' => true,
                        'owner' => 'platformio',
                        'version' => '~4.20017.0',
                    ],
                ],
            ], JSON_THROW_ON_ERROR),
        );

        file_put_contents(
            $boardsDirectory . DIRECTORY_SEPARATOR . 'esp32dev.json',
            json_encode([
                'name' => 'Espressif ESP32 Dev Module',
                'frameworks' => ['arduino'],
            ], JSON_THROW_ON_ERROR),
        );

        return new PlatformIoProcessResult(0);
    }

    /**
     * @param list<string> $command
     */
    private function installFramework(array $command): PlatformIoProcessResult
    {
        $mount = $this->findMount($command, 'type=volume,source=');

        if ($mount === null) {
            return new PlatformIoProcessResult(
                1,
                '',
                'Framework installation must use a Docker-managed volume.',
            );
        }

        return new PlatformIoProcessResult(0);
    }

    /**
     * @param list<string> $command
     */
    private function isExportCommand(array $command): bool
    {
        $mounts = array_keys($command, '--mount', true);

        if (count($mounts) !== 2) {
            return false;
        }

        $mountArguments = [];

        foreach ($mounts as $index) {
            $mountArguments[] = $command[$index + 1] ?? '';
        }

        return count(array_filter(
                $mountArguments,
                static fn (string $mount): bool => str_starts_with(
                    $mount,
                    'type=volume,source=',
                ),
            )) === 1
            && count(array_filter(
                $mountArguments,
                static fn (string $mount): bool => str_starts_with(
                    $mount,
                    'type=bind,source=',
                ),
            )) === 1;
    }

    /**
     * @param list<string> $command
     * @throws \JsonException
     */
    private function exportFramework(array $command): PlatformIoProcessResult
    {
        if ($this->storageDirectory === null) {
            return new PlatformIoProcessResult(
                1,
                '',
                'The host export directory is unknown.',
            );
        }

        $script = $command[array_key_last($command)] ?? '';

        if (
            !is_string($script)
            || preg_match(
                '~"/export/(\.framework-export-[a-f0-9]+\.zip)"~',
                $script,
                $matches,
            ) !== 1
        ) {
            return new PlatformIoProcessResult(
                1,
                '',
                'The framework archive destination was not supplied.',
            );
        }

        $archivePath = $this->storageDirectory
            . DIRECTORY_SEPARATOR
            . $matches[1];

        if ($this->exportMode === 'corrupt') {
            file_put_contents($archivePath, 'This is not a ZIP archive.');

            return new PlatformIoProcessResult(0);
        }

        $archive = new \ZipArchive();
        $opened = $archive->open(
            $archivePath,
            \ZipArchive::CREATE | \ZipArchive::OVERWRITE,
        );

        if ($opened !== true) {
            return new PlatformIoProcessResult(
                1,
                '',
                'Unable to create the fake framework ZIP archive.',
            );
        }

        $added = $archive->addFromString(
            'framework-arduinoespressif32/package.json',
            json_encode([
                'name' => 'framework-arduinoespressif32',
                'version' => '4.20017.0',
            ], JSON_THROW_ON_ERROR),
        );

        $closed = $archive->close();

        if (!$added || !$closed) {
            return new PlatformIoProcessResult(
                1,
                '',
                'Unable to finish the fake framework ZIP archive.',
            );
        }

        return new PlatformIoProcessResult(0);
    }

    /**
     * @param list<string> $command
     */
    private function findMount(array $command, string $prefix): ?string
    {
        $mountIndex = array_search('--mount', $command, true);

        if (!is_int($mountIndex)) {
            return null;
        }

        $mount = $command[$mountIndex + 1] ?? null;

        if (!is_string($mount) || !str_starts_with($mount, $prefix)) {
            return null;
        }

        return $mount;
    }

    private function extractMountSource(
        string $mount,
        string $prefix,
        string $suffix,
    ): string {
        if (!str_starts_with($mount, $prefix) || !str_ends_with($mount, $suffix)) {
            throw new RuntimeException('The Docker mount argument is invalid.');
        }

        return substr(
            $mount,
            strlen($prefix),
            -strlen($suffix),
        );
    }
}
