<?php

declare(strict_types=1);

namespace App\Tests\Modules\Firmware\Unit\Infrastructure\Integration\PlatformIO;

use App\Modules\Firmware\Infrastructure\Integration\PlatformIO\PlatformIoBoardCatalogProvider;
use App\Modules\Firmware\Infrastructure\Integration\PlatformIO\PlatformIoCorePackageInstallerInterface;
use PHPUnit\Framework\TestCase;
use Psr\Cache\InvalidArgumentException;
use Random\RandomException;
use RuntimeException;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

final class PlatformIoBoardCatalogProviderTest extends TestCase
{
    /**
     * @throws RandomException
     */
    public function testItReadsAndCachesBoardDefinitionsFromTheSelectedVersion(): void
    {
        $directory = $this->createTemporaryDirectory();

        try {
            $boardsDirectory = $directory . DIRECTORY_SEPARATOR . 'boards';

            mkdir($boardsDirectory);

            $this->writeBoard(
                $boardsDirectory,
                'esp32dev',
                [
                    'name' => 'Espressif ESP32 Dev Module',
                    'frameworks' => ['arduino', 'espidf'],
                    'upload' => [
                        'maximum_ram_size' => 327680,
                    ],
                    'upload.flash_size' => '4MB',
                ],
            );

            $this->writeBoard(
                $boardsDirectory,
                'esp32-s3-devkitc-1',
                [
                    'name' => 'Espressif ESP32-S3-DevKitC-1',
                    'frameworks' => ['arduino'],
                ],
            );

            $installer = new TestPlatformIoPackageInstaller($boardsDirectory);
            $cache = new ArrayAdapter();

            $provider = new PlatformIoBoardCatalogProvider(
                $installer,
                $cache,
            );

            $arduinoBoards = $provider->getBoards('7.1.2', 'arduino');

            self::assertCount(2, $provider->getBoards('7.1.2'));
            self::assertCount(2, $arduinoBoards);

            self::assertSame('esp32dev', $arduinoBoards[0]['id']);
            self::assertSame(
                'Espressif ESP32 Dev Module',
                $arduinoBoards[0]['name'],
            );

            self::assertSame(
                ['arduino', 'espidf'],
                $arduinoBoards[0]['frameworks'],
            );

            self::assertSame(
                '4MB',
                $arduinoBoards[0]['metadata']['upload.flash_size'],
            );

            self::assertSame(
                ['7.1.2'],
                $installer->requestedVersions,
            );

            self::assertSame(
                1,
                $installer->installationCount,
                'A cached catalog must not trigger another installation.',
            );
        } catch (\JsonException|InvalidArgumentException $e) {
        } finally {
            $this->removeTemporaryDirectory($directory);
        }
    }

    /**
     * @throws RandomException
     */
    public function testItFiltersBoardsByFramework(): void
    {
        $directory = $this->createTemporaryDirectory();

        try {
            $boardsDirectory = $directory . DIRECTORY_SEPARATOR . 'boards';
            mkdir($boardsDirectory);

            $this->writeBoard(
                $boardsDirectory,
                'esp32dev',
                [
                    'name' => 'ESP32 Dev Module',
                    'frameworks' => ['arduino', 'espidf'],
                ],
            );

            $this->writeBoard(
                $boardsDirectory,
                'esp32-c3-devkitm-1',
                [
                    'name' => 'ESP32-C3 DevKitM-1',
                    'frameworks' => ['espidf'],
                ],
            );

            $provider = new PlatformIoBoardCatalogProvider(
                new TestPlatformIoPackageInstaller($boardsDirectory),
                new ArrayAdapter(),
            );

            $espIdfBoards = $provider->getBoards('7.1.2', 'espidf');
            $arduinoBoards = $provider->getBoards('7.1.2', 'arduino');

            self::assertCount(2, $espIdfBoards);
            self::assertCount(1, $arduinoBoards);
            self::assertSame('esp32dev', $arduinoBoards[0]['id']);
        } catch (\JsonException|InvalidArgumentException $e) {
        } finally {
            $this->removeTemporaryDirectory($directory);
        }
    }

    /**
     * @throws RandomException
     */
    public function testItRejectsInvalidBoardJson(): void
    {
        $directory = $this->createTemporaryDirectory();

        try {
            $boardsDirectory = $directory . DIRECTORY_SEPARATOR . 'boards';
            mkdir($boardsDirectory);

            file_put_contents(
                $boardsDirectory . DIRECTORY_SEPARATOR . 'esp32dev.json',
                '{ invalid json',
            );

            $provider = new PlatformIoBoardCatalogProvider(
                new TestPlatformIoPackageInstaller($boardsDirectory),
                new ArrayAdapter(),
            );

            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('contains invalid JSON');

            $provider->getBoards('7.1.2');
        } catch (InvalidArgumentException $e) {
        } finally {
            $this->removeTemporaryDirectory($directory);
        }
    }

    /**
     * @throws RandomException
     */
    public function testItRejectsDuplicateBoardIdentifiers(): void
    {
        $directory = $this->createTemporaryDirectory();

        try {
            $boardsDirectory = $directory . DIRECTORY_SEPARATOR . 'boards';
            $nestedBoardsDirectory = $boardsDirectory . DIRECTORY_SEPARATOR . 'nested';

            mkdir($nestedBoardsDirectory, 0700, true);

            $this->writeBoard($boardsDirectory, 'esp32dev', ['name' => 'ESP32 Dev Module', 'frameworks' => ['arduino'],],);

            $this->writeBoard($nestedBoardsDirectory, 'esp32dev', ['name' => 'Duplicate ESP32 Dev Module', 'frameworks' => ['arduino'],],);

            $provider = new PlatformIoBoardCatalogProvider(new TestPlatformIoPackageInstaller($boardsDirectory), new ArrayAdapter(),);

            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('duplicate board identifier');

            $provider->getBoards('7.1.2');
        }
        catch (\JsonException|InvalidArgumentException $e) {
        }
        finally {
            $this->removeTemporaryDirectory($directory);
        }
    }

    /**
     * @throws RandomException
     */
    public function testItRejectsAnInvalidPlatformVersion(): void
    {
        $directory = $this->createTemporaryDirectory();

        try {
            $boardsDirectory = $directory . DIRECTORY_SEPARATOR . 'boards';
            mkdir($boardsDirectory);

            $installer = new TestPlatformIoPackageInstaller($boardsDirectory);

            $provider = new PlatformIoBoardCatalogProvider(
                $installer,
                new ArrayAdapter(),
            );

            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('valid exact PlatformIO platform version');

            $provider->getBoards('../7.1.2');

            self::assertSame([], $installer->requestedVersions);
        } catch (InvalidArgumentException $e) {
        } finally {
            $this->removeTemporaryDirectory($directory);
        }
    }

    /**
     * @throws RandomException
     */
    public function testItRejectsInvalidFrameworkIdentifiers(): void
    {
        $directory = $this->createTemporaryDirectory();

        try {
            $boardsDirectory = $directory . DIRECTORY_SEPARATOR . 'boards';
            mkdir($boardsDirectory);

            $provider = new PlatformIoBoardCatalogProvider(
                new TestPlatformIoPackageInstaller($boardsDirectory),
                new ArrayAdapter(),
            );

            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('framework identifier is invalid');

            $provider->getBoards('7.1.2', '../arduino');
        } catch (InvalidArgumentException $e) {
        } finally {
            $this->removeTemporaryDirectory($directory);
        }
    }

    /**
     * @throws RandomException
     */
    public function testItRejectsBoardDefinitionsExceedingTheFileSizeLimit(): void
    {
        $directory = $this->createTemporaryDirectory();

        try {
            $boardsDirectory = $directory . DIRECTORY_SEPARATOR . 'boards';
            mkdir($boardsDirectory);

            file_put_contents(
                $boardsDirectory . DIRECTORY_SEPARATOR . 'esp32dev.json',
                str_repeat(' ', 1048577),
            );

            $provider = new PlatformIoBoardCatalogProvider(
                new TestPlatformIoPackageInstaller($boardsDirectory),
                new ArrayAdapter(),
            );

            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('permitted file size');

            $provider->getBoards('7.1.2');
        } catch (InvalidArgumentException $e) {
        } finally {
            $this->removeTemporaryDirectory($directory);
        }
    }

    /**
     * @throws RandomException
     */
    public function testItRejectsSymbolicLinksWhenTheOperatingSystemSupportsThem(): void
    {
        $directory = $this->createTemporaryDirectory();

        try {
            $boardsDirectory = $directory . DIRECTORY_SEPARATOR . 'boards';
            mkdir($boardsDirectory);

            $target = $directory . DIRECTORY_SEPARATOR . 'outside.json';

            file_put_contents(
                $target,
                json_encode(
                    [
                        'name' => 'Outside board',
                        'frameworks' => ['arduino'],
                    ],
                    JSON_THROW_ON_ERROR,
                ),
            );

            $link = $boardsDirectory . DIRECTORY_SEPARATOR . 'linked.json';

            if (!@symlink($target, $link)) {
                self::markTestSkipped(
                    'The operating system does not permit creating symbolic links.',
                );
            }

            $provider = new PlatformIoBoardCatalogProvider(
                new TestPlatformIoPackageInstaller($boardsDirectory),
                new ArrayAdapter(),
            );

            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('symbolic link');

            $provider->getBoards('7.1.2');
        } catch (\JsonException|InvalidArgumentException $e) {
        } finally {
            $this->removeTemporaryDirectory($directory);
        }
    }

    /**
     * @throws RandomException
     */
    public function testItReportsInstallationAndCacheStages(): void
    {
        $directory = $this->createTemporaryDirectory();

        try {
            $boardsDirectory = $directory . DIRECTORY_SEPARATOR . 'boards';

            mkdir($boardsDirectory);

            $this->writeBoard(
                $boardsDirectory,
                'esp32dev',
                [
                    'name' => 'ESP32 Dev Module',
                    'frameworks' => ['arduino'],
                ],
            );

            $installer = new TestPlatformIoPackageInstaller($boardsDirectory);

            $provider = new PlatformIoBoardCatalogProvider(
                $installer,
                new ArrayAdapter(),
            );

            $firstStages = [];

            $provider->getBoards(
                '7.1.2',
                'arduino',
                static function (string $stage) use (&$firstStages): void {
                    $firstStages[] = $stage;
                },
            );

            self::assertSame(
                [
                    'checking',
                    'downloading',
                    'downloaded',
                    'retrieving',
                    'success',
                ],
                $firstStages,
            );

            $cachedStages = [];

            $provider->getBoards(
                '7.1.2',
                'arduino',
                static function (string $stage) use (&$cachedStages): void {
                    $cachedStages[] = $stage;
                },
            );

            self::assertSame(
                [
                    'checking',
                    'cached',
                    'success',
                ],
                $cachedStages,
            );

            self::assertSame(1, $installer->installationCount);
        } catch (InvalidArgumentException|\JsonException $e) {
        } finally {
            $this->removeTemporaryDirectory($directory);
        }
    }

    /**
     * @throws RandomException
     */
    private function createTemporaryDirectory(): string
    {
        $directory = sys_get_temp_dir()
            . DIRECTORY_SEPARATOR
            . 'omniesp-board-test-'
            . bin2hex(random_bytes(12));

        if (!mkdir($directory, 0700, true)) {
            self::fail('The temporary test directory could not be created.');
        }

        return $directory;
    }

    /**
     * @param array<string, mixed> $metadata
     * @throws \JsonException
     */
    private function writeBoard(
        string $directory,
        string $identifier,
        array $metadata,
    ): void {
        file_put_contents(
            $directory . DIRECTORY_SEPARATOR . $identifier . '.json',
            json_encode($metadata, JSON_THROW_ON_ERROR),
        );
    }

    private function removeTemporaryDirectory(string $directory): void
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

/**
 * Test double for the isolated PlatformIO Core installer.
 */
final class TestPlatformIoPackageInstaller implements PlatformIoCorePackageInstallerInterface
{
    /** @var list<string> */
    public array $requestedVersions = [];

    public int $installationCount = 0;

    public function __construct(
        private readonly string $boardsDirectory,
    ) {
    }

    public function withPlatformBoardDirectory(
        string $version,
        callable $callback,
        ?callable $onStage = null,
    ): mixed {
        ++$this->installationCount;
        $this->requestedVersions[] = $version;

        if ($onStage !== null) {
            $onStage('downloading');
            $onStage('downloaded');
        }

        return $callback($this->boardsDirectory);
    }

    public function withPlatformDiscoveryContext(
        string $version,
        string $framework,
        callable $callback,
        ?callable $onStage = null,
    ): mixed {
        throw new RuntimeException(
            'The board catalog provider test double does not support discovery contexts.',
        );
    }
}
