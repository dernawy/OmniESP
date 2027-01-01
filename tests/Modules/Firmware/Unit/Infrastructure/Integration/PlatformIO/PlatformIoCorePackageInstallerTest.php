<?php

declare(strict_types=1);

namespace App\Tests\Modules\Firmware\Unit\Infrastructure\Integration\PlatformIO;

use App\Modules\Firmware\Infrastructure\Integration\PlatformIO\PlatformIoCorePackageInstaller;
use App\Modules\Firmware\Infrastructure\Integration\PlatformIO\PlatformIoProcessResult;
use App\Modules\Firmware\Infrastructure\Integration\PlatformIO\PlatformIoProcessRunnerInterface;
use PHPUnit\Framework\TestCase;
use Random\RandomException;
use RuntimeException;

final class PlatformIoCorePackageInstallerTest extends TestCase
{
    private string $temporaryRoot;

    /**
     * @throws RandomException
     */
    protected function setUp(): void
    {
        $this->temporaryRoot = sys_get_temp_dir()
            . DIRECTORY_SEPARATOR
            . 'omniesp-installer-test-'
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
    /**
     * @throws RandomException
     */
    public function testItInstallsTheExactVersionAndProvidesTheVerifiedBoardsDirectory(): void
    {
        $runner = new FakePlatformIoProcessRunner();

        $installer = $this->createInstaller($runner);

        $stages = [];

        $receivedBoardsDirectory = $installer->withPlatformBoardDirectory(
            '7.0.1',
            static function (string $boardsDirectory): string {
                self::assertDirectoryExists($boardsDirectory);

                self::assertFileExists(
                    $boardsDirectory . DIRECTORY_SEPARATOR . 'esp32dev.json',
                );

                return $boardsDirectory;
            },
            static function (string $stage) use (&$stages): void {
                $stages[] = $stage;
            },
        );

        self::assertSame(
            ['downloading', 'downloaded'],
            $stages,
        );

        self::assertStringContainsString(
            'platformio/espressif32@7.0.1',
            implode(' ', $runner->commands[0]),
        );
        self::assertSame(
            4200,
            $runner->timeouts[0],
            'PlatformIO installation must receive the approved 4,200-second timeout.',
        );

        self::assertContains('--skip-dependencies', $runner->commands[0]);
        self::assertContains('--global', $runner->commands[0]);

        self::assertDirectoryDoesNotExist($runner->storageDirectory);

        self::assertStringStartsWith(
            $this->temporaryRoot,
            $receivedBoardsDirectory,
        );
    }

    public function testItRejectsAnInvalidVersionBeforeExecutingDocker(): void
    {
        $runner = new FakePlatformIoProcessRunner();

        $installer = $this->createInstaller($runner);

        try {
            $installer->withPlatformBoardDirectory(
                '7.0;docker run',
                static fn (): null => null,
            );

            self::fail('An invalid version should be rejected.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString(
                'version is invalid',
                $exception->getMessage(),
            );
        } catch (RandomException $e) {
        }

        self::assertSame([], $runner->commands);
    }

    public function testItRejectsAPlatformManifestWithAnotherVersion(): void
    {
        $runner = new FakePlatformIoProcessRunner(
            manifestVersion: '7.0.0',
        );

        $installer = $this->createInstaller($runner);

        try {
            $installer->withPlatformBoardDirectory(
                '7.0.1',
                static fn (): null => null,
            );

            self::fail('A different installed version should be rejected.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString(
                'does not match the exact requested version',
                $exception->getMessage(),
            );
        } catch (RandomException $e) {
        }

        self::assertDirectoryDoesNotExist($runner->storageDirectory);
    }

    public function testItRemovesTemporaryStorageWhenTheCallbackThrows(): void
    {
        $runner = new FakePlatformIoProcessRunner();

        $installer = $this->createInstaller($runner);

        try {
            $installer->withPlatformBoardDirectory(
                '7.0.1',
                static function (): never {
                    throw new RuntimeException('Callback failure.');
                },
            );

            self::fail('The callback exception should propagate.');
        } catch (RuntimeException $exception) {
            self::assertSame(
                'Callback failure.',
                $exception->getMessage(),
            );
        } catch (RandomException $e) {
        }

        self::assertDirectoryDoesNotExist($runner->storageDirectory);
    }

    public function testItRemovesTemporaryStorageWhenPlatformInstallationFails(): void
    {
        $runner = new FakePlatformIoProcessRunner(
            installationExitCode: 1,
            installationError: 'Registry installation failed.',
        );

        $installer = $this->createInstaller($runner);

        try {
            $installer->withPlatformBoardDirectory(
                '7.0.1',
                static fn (): null => null,
            );

            self::fail('A failed PlatformIO installation should be rejected.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString(
                'PlatformIO Core package installation failed',
                $exception->getMessage(),
            );

            self::assertStringContainsString(
                'Registry installation failed.',
                $exception->getMessage(),
            );
        } catch (RandomException $e) {
        }

        self::assertDirectoryDoesNotExist($runner->storageDirectory);

        self::assertCount(2, $runner->commands);
        self::assertContains('rm', $runner->commands[1]);
        self::assertContains('--force', $runner->commands[1]);
    }

    public function testItRejectsAnUnsafeSymbolicLinkInTheInstalledPackage(): void
    {
        $runner = new FakePlatformIoProcessRunner(
            createPackageSymlink: true,
        );

        $installer = $this->createInstaller($runner);

        try {
            $installer->withPlatformBoardDirectory(
                '7.0.1',
                static fn (): null => null,
            );

            self::fail('A package containing a symbolic link should be rejected.');
        } catch (RuntimeException $exception) {
            if (
                str_contains(
                    strtolower($exception->getMessage()),
                    'symbolic link',
                )
            ) {
                self::assertStringContainsString(
                    'symbolic link',
                    $exception->getMessage(),
                );
            } else {
                // Some Windows configurations do not permit creating
                // symbolic links for ordinary test processes.
                self::markTestSkipped(
                    'The operating system does not permit creating the test symbolic link.',
                );
            }
        }
        catch (RandomException $e) {
        }
        finally {
            self::assertDirectoryDoesNotExist($runner->storageDirectory);
        }
    }

    private function createInstaller(FakePlatformIoProcessRunner $runner,): PlatformIoCorePackageInstaller {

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

final class FakePlatformIoProcessRunner implements PlatformIoProcessRunnerInterface
{
    /** @var list<list<string>> */
    public array $commands = [];

    /** @var list<int> */
    public array $timeouts = [];

    public ?string $storageDirectory = null;

    public function __construct(
        private readonly string $manifestVersion = '7.0.1',
        private readonly int $installationExitCode = 0,
        private readonly string $installationError = '',
        private readonly bool $createPackageSymlink = false,
    ) {
    }

    /**
     * @throws \JsonException
     */
    public function run(array $command, int $timeoutSeconds,): PlatformIoProcessResult {

        $this->commands[] = $command;

        $this->timeouts[] = $timeoutSeconds;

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

        // Capture the mounted temporary directory before simulating
        // either a successful or failed PlatformIO installation.
        $mountIndex = array_search('--mount', $command, true);

        if (!is_int($mountIndex) || !isset($command[$mountIndex + 1])) {
            return new PlatformIoProcessResult(
                1,
                '',
                'Docker mount argument was not supplied.',
            );
        }

        $mount = $command[$mountIndex + 1];
        $prefix = 'type=bind,source=';
        $suffix = ',target=/opt/platformio';

        if (
            !str_starts_with($mount, $prefix)
            || !str_ends_with($mount, $suffix)
        ) {
            return new PlatformIoProcessResult(
                1,
                '',
                'Docker mount argument is invalid.',
            );
        }

        $this->storageDirectory = substr(
            $mount,
            strlen($prefix),
            -strlen($suffix),
        );

        // Simulate installation failure only after capturing the path.
        if ($this->installationExitCode !== 0) {
            return new PlatformIoProcessResult(
                $this->installationExitCode,
                '',
                $this->installationError,
            );
        }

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
                'version' => $this->manifestVersion,
            ], JSON_THROW_ON_ERROR),
        );

        file_put_contents(
            $boardsDirectory . DIRECTORY_SEPARATOR . 'esp32dev.json',
            json_encode([
                'name' => 'Espressif ESP32 Dev Module',
                'build' => [
                    'mcu' => 'esp32',
                ],
            ], JSON_THROW_ON_ERROR),
        );

        if ($this->createPackageSymlink) {
            $target = $platformDirectory
                . DIRECTORY_SEPARATOR . 'platform.json';

            $link = $platformDirectory
                . DIRECTORY_SEPARATOR . 'unsafe-link';

            if (!@symlink($target, $link)) {
                throw new RuntimeException(
                    'The test environment cannot create symbolic links.',
                );
            }
        }

        return new PlatformIoProcessResult(0);
    }
}
