<?php

declare(strict_types=1);

namespace App\Tests\Modules\Firmware\Unit\Infrastructure\Integration\PlatformIO;

use App\Modules\Firmware\Infrastructure\Integration\PlatformIO\PlatformIoCorePackageInstaller;
use App\Modules\Firmware\Infrastructure\Integration\PlatformIO\PlatformIoProcessResult;
use App\Modules\Firmware\Infrastructure\Integration\PlatformIO\PlatformIoProcessRunnerInterface;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class PlatformIoDiscoveryContextInstallerTest extends TestCase
{
    private string $temporaryRoot;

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
        }

        self::assertCount(1, $runner->installationCommands);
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
                'The temporary Docker volume for PlatformIO framework installation could not be created: Unexpected Docker command.',
                $exception->getMessage(),
            );
        }

        self::assertDirectoryDoesNotExist($runner->storageDirectory);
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
        }

        self::assertSame([], $runner->installationCommands);
    }

    private function createInstaller(
        DiscoveryContextFakeProcessRunner $runner,
    ): PlatformIoCorePackageInstaller {
        return new PlatformIoCorePackageInstaller(
            processRunner: $runner,
            dockerBinaryPath: 'docker',
            image: 'omniesp-platformio:latest',
            cpuLimit: 2.0,
            memoryLimit: '2g',
            processLimit: 512,
            installationTimeoutSeconds: 600,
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

    public ?string $storageDirectory = null;

    public function run(
        array $command,
        int $timeoutSeconds,
    ): PlatformIoProcessResult {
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

        $this->installationCommands[] = $command;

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

        if (in_array('--platform', $command, true)) {
            return $this->installPlatform();
        }

        if (in_array('--tool', $command, true)) {
            return $this->installFramework();
        }

        return new PlatformIoProcessResult(
            1,
            '',
            'Unexpected PlatformIO package installation command.',
        );
    }

    private function installPlatform(): PlatformIoProcessResult
    {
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

    private function installFramework(): PlatformIoProcessResult
    {
        $frameworkDirectory = $this->storageDirectory
            . DIRECTORY_SEPARATOR . 'framework-arduinoespressif32';

        if (!mkdir($frameworkDirectory, 0700, true)) {
            return new PlatformIoProcessResult(
                1,
                '',
                'Unable to create fake framework package.',
            );
        }

        file_put_contents(
            $frameworkDirectory . DIRECTORY_SEPARATOR . 'package.json',
            json_encode([
                'name' => 'framework-arduinoespressif32',
                'version' => '4.20017.0',
            ], JSON_THROW_ON_ERROR),
        );

        return new PlatformIoProcessResult(0);
    }
}
