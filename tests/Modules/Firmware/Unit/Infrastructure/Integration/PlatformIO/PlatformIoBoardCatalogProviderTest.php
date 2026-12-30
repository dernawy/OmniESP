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
use App\Modules\Firmware\Infrastructure\Integration\PlatformIO\PlatformIoDiscoveryCatalogCache;
use App\Modules\Firmware\Infrastructure\Integration\PlatformIO\PlatformIoDiscoveryPackageContext;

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
            $cache = $this->createCatalogCache($directory);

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
                $this->createCatalogCache($directory),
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
                $this->createCatalogCache($directory),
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

            $provider = new PlatformIoBoardCatalogProvider(new TestPlatformIoPackageInstaller($boardsDirectory), $this->createCatalogCache($directory),);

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
                $this->createCatalogCache($directory),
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
                $this->createCatalogCache($directory),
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
                $this->createCatalogCache($directory),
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
                $this->createCatalogCache($directory),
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
                $this->createCatalogCache($directory),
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
                    'cached_retrieval',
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
    public function testItReusesPersistentCatalogAcrossProviderInstances(): void
    {
        $directory = $this->createTemporaryDirectory();

        try {
            $boardsDirectory = $directory . DIRECTORY_SEPARATOR . 'boards';
            mkdir($boardsDirectory);

            $this->writeBoard($boardsDirectory, 'esp32dev', [
                'name' => 'ESP32 Dev Module',
                'frameworks' => ['arduino'],
            ]);

            $cache = $this->createCatalogCache($directory);
            $installer = new TestPlatformIoPackageInstaller($boardsDirectory);

            $firstProvider = new PlatformIoBoardCatalogProvider(
                $installer,
                $cache,
            );

            self::assertCount(1, $firstProvider->getBoards('7.1.2', 'arduino'));
            self::assertSame(1, $installer->installationCount);

            // A new provider instance simulates a later request.
            $secondProvider = new PlatformIoBoardCatalogProvider(
                $installer,
                $this->createCatalogCache($directory),
            );

            self::assertCount(1, $secondProvider->getBoards('7.1.2', 'arduino'));
            self::assertSame(
                1,
                $installer->installationCount,
                'A persistent cache hit must not install the packages again.',
            );
        } finally {
            $this->removeTemporaryDirectory($directory);
        }
    }

    /**
     * @throws RandomException
     * @throws \JsonException
     */
    public function testItRebuildsCatalogWhenItsChecksumIsCorrupted(): void
    {
        $directory = $this->createTemporaryDirectory();

        try {
            $boardsDirectory = $directory . DIRECTORY_SEPARATOR . 'boards';
            mkdir($boardsDirectory);

            $this->writeBoard($boardsDirectory, 'esp32dev', [
                'name' => 'ESP32 Dev Module',
                'frameworks' => ['arduino'],
            ]);

            $installer = new TestPlatformIoPackageInstaller($boardsDirectory);
            $cache = $this->createCatalogCache($directory);

            $provider = new PlatformIoBoardCatalogProvider($installer, $cache);
            $provider->getBoards('7.1.2', 'arduino');

            $catalogPath = $directory
                . DIRECTORY_SEPARATOR . 'catalog-cache'
                . DIRECTORY_SEPARATOR . 'espressif32'
                . DIRECTORY_SEPARATOR . '7.1.2'
                . DIRECTORY_SEPARATOR . 'catalog.json';

            $catalog = json_decode(
                file_get_contents($catalogPath),
                true,
                512,
                JSON_THROW_ON_ERROR,
            );

            $catalog['checksum'] = str_repeat('0', 64);

            file_put_contents(
                $catalogPath,
                json_encode($catalog, JSON_THROW_ON_ERROR),
            );

            $recoveredProvider = new PlatformIoBoardCatalogProvider(
                $installer,
                $this->createCatalogCache($directory),
            );

            self::assertCount(
                1,
                $recoveredProvider->getBoards('7.1.2', 'arduino'),
            );

            self::assertSame(
                2,
                $installer->installationCount,
                'A catalog with a corrupted checksum must be rebuilt.',
            );
        } finally {
            $this->removeTemporaryDirectory($directory);
        }
    }

    /**
     * @throws RandomException
     */
    public function testItKeepsDifferentPlatformVersionsInSeparateCacheEntries(): void
    {
        $directory = $this->createTemporaryDirectory();

        try {
            $boardsDirectory = $directory . DIRECTORY_SEPARATOR . 'boards';
            mkdir($boardsDirectory);

            $this->writeBoard($boardsDirectory, 'esp32dev', [
                'name' => 'ESP32 Dev Module',
                'frameworks' => ['arduino'],
            ]);

            $installer = new TestPlatformIoPackageInstaller($boardsDirectory);
            $cache = $this->createCatalogCache($directory);

            $provider = new PlatformIoBoardCatalogProvider($installer, $cache);

            $provider->getBoards('7.1.2', 'arduino');
            $provider->getBoards('7.1.3', 'arduino');

            self::assertSame(
                ['7.1.2', '7.1.3'],
                $installer->requestedVersions,
            );

            self::assertDirectoryExists(
                $directory . DIRECTORY_SEPARATOR . 'catalog-cache'
                . DIRECTORY_SEPARATOR . 'espressif32'
                . DIRECTORY_SEPARATOR . '7.1.2',
            );

            self::assertDirectoryExists(
                $directory . DIRECTORY_SEPARATOR . 'catalog-cache'
                . DIRECTORY_SEPARATOR . 'espressif32'
                . DIRECTORY_SEPARATOR . '7.1.3',
            );
        } finally {
            $this->removeTemporaryDirectory($directory);
        }
    }

    /**
     * @throws RandomException
     */
    public function testItAddsFrameworkMetadataWithoutLosingExistingBoards(): void
    {
        $directory = $this->createTemporaryDirectory();

        try {
            $boardsDirectory = $directory . DIRECTORY_SEPARATOR . 'boards';
            mkdir($boardsDirectory);

            $this->writeBoard($boardsDirectory, 'esp32dev', [
                'name' => 'ESP32 Dev Module',
                'frameworks' => ['arduino', 'espidf'],
            ]);

            $this->writeBoard($boardsDirectory, 'esp32-s3-devkitc-1', [
                'name' => 'ESP32-S3 DevKitC-1',
                'frameworks' => ['arduino'],
            ]);

            $installer = new TestPlatformIoPackageInstaller($boardsDirectory);
            $cache = $this->createCatalogCache($directory);

            $provider = new PlatformIoBoardCatalogProvider($installer, $cache);

            // First request populates the board catalog.
            self::assertCount(2, $provider->getBoards('7.1.2'));

            // Second request adds the Arduino framework package metadata.
            self::assertCount(2, $provider->getBoards('7.1.2', 'arduino'));

            // Existing board records must still be present.
            $boards = $provider->getBoards('7.1.2');

            self::assertSame(
                ['esp32dev', 'esp32-s3-devkitc-1'],
                array_column($boards, 'id'),
            );

            self::assertSame(2, $installer->installationCount);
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

    private function createCatalogCache(string $directory,): PlatformIoDiscoveryCatalogCache {
        return new PlatformIoDiscoveryCatalogCache(
            $directory . DIRECTORY_SEPARATOR . 'catalog-cache',
        );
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
        ++$this->installationCount;
        $this->requestedVersions[] = $version;

        if ($onStage !== null) {
            $onStage('downloading');
            $onStage('downloaded');
        }

        $packageName = match ($framework) {
            'arduino' => 'framework-arduinoespressif32',
            'espidf' => 'framework-espidf',
            default => 'framework-' . $framework,
        };

        $packageVersion = '4.20017.0';

        $platformManifest = [
            'name' => 'espressif32',
            'version' => $version,
            'frameworks' => [
                $framework => [
                    'package' => $packageName,
                ],
            ],
            'packages' => [
                $packageName => [
                    'type' => 'framework',
                    'owner' => 'platformio',
                    'version' => '~' . $packageVersion,
                ],
            ],
        ];

        $frameworkManifest = [
            'name' => $packageName,
            'version' => $packageVersion,
        ];

        return $callback(
            new PlatformIoDiscoveryPackageContext(
                platformVersion: $version,
                framework: $framework,
                platformDirectory: dirname($this->boardsDirectory),
                boardsDirectory: $this->boardsDirectory,
                frameworkDirectory: dirname($this->boardsDirectory),
                frameworkPackageName: $packageName,
                frameworkPackageVersion: $packageVersion,
                platformManifest: $platformManifest,
                frameworkManifest: $frameworkManifest,
            ),
        );
    }


}
