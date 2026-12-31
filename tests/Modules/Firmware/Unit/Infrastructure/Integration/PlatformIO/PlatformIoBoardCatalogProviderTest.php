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
        } catch (\JsonException $e) {
        } finally {
            $this->removeTemporaryDirectory($directory);
        }
    }


    /**
     * @throws RandomException
     */
    public function testItSelectsTheArduinoVariantPartitionTableBeforeTheFrameworkDefault(): void
    {
        $directory = $this->createTemporaryDirectory();

        try {
            [$boardsDirectory, $frameworkDirectory] = $this->createDiscoveryFixture($directory);

            $this->writeBoard($boardsDirectory, 'esp32dev', [
                'name' => 'ESP32 Dev Module',
                'frameworks' => ['arduino'],
                'build' => ['variant' => 'esp32'],
            ]);

            $variantContent = "# Variant partition table\nnvs,data,nvs,0x9000,0x5000,\n";
            $defaultContent = "# Framework default partition table\nnvs,data,nvs,0x9000,0x6000,\n";

            $this->writeFrameworkFile(
                $frameworkDirectory,
                'variants/esp32/partitions.csv',
                $variantContent,
            );
            $this->writeFrameworkFile(
                $frameworkDirectory,
                'tools/partitions/default.csv',
                $defaultContent,
            );

            $cache = $this->createCatalogCache($directory);
            $provider = new PlatformIoBoardCatalogProvider(
                new TestPlatformIoPackageInstaller($boardsDirectory, $frameworkDirectory),
                $cache,
            );

            $provider->getBoards('7.1.2', 'arduino');

            $record = $this->readPartitionRecord($cache, '7.1.2', 'arduino', 'esp32dev');

            self::assertSame('available', $record['status']);
            self::assertSame('variant', $record['source']);
            self::assertSame('partitions.csv', $record['filename']);
            self::assertSame('variants/esp32/partitions.csv', $record['relativePath']);
            $this->assertPartitionContentIntegrity($record, $variantContent);
        } finally {
            $this->removeTemporaryDirectory($directory);
        }
    }

    /**
     * @throws RandomException
     */
    public function testItSelectsTheArduinoFrameworkDefaultWhenNoVariantPartitionTableExists(): void
    {
        $directory = $this->createTemporaryDirectory();

        try {
            [$boardsDirectory, $frameworkDirectory] = $this->createDiscoveryFixture($directory);

            $this->writeBoard($boardsDirectory, 'esp32dev', [
                'name' => 'ESP32 Dev Module',
                'frameworks' => ['arduino'],
                'build' => ['variant' => 'esp32'],
            ]);

            $defaultContent = "# Framework default partition table\nnvs,data,nvs,0x9000,0x6000,\n";

            $this->writeFrameworkFile(
                $frameworkDirectory,
                'tools/partitions/default.csv',
                $defaultContent,
            );

            $cache = $this->createCatalogCache($directory);
            $provider = new PlatformIoBoardCatalogProvider(
                new TestPlatformIoPackageInstaller($boardsDirectory, $frameworkDirectory),
                $cache,
            );

            $provider->getBoards('7.1.2', 'arduino');

            $record = $this->readPartitionRecord($cache, '7.1.2', 'arduino', 'esp32dev');

            self::assertSame('available', $record['status']);
            self::assertSame('framework_default', $record['source']);
            self::assertSame('default.csv', $record['filename']);
            self::assertSame('tools/partitions/default.csv', $record['relativePath']);
            $this->assertPartitionContentIntegrity($record, $defaultContent);
        } finally {
            $this->removeTemporaryDirectory($directory);
        }
    }

    /**
     * @throws RandomException
     */
    public function testItSelectsAnExplicitArduinoPartitionTable(): void
    {
        $directory = $this->createTemporaryDirectory();

        try {
            [$boardsDirectory, $frameworkDirectory] = $this->createDiscoveryFixture($directory);

            $this->writeBoard($boardsDirectory, 'esp32dev', [
                'name' => 'ESP32 Dev Module',
                'frameworks' => ['arduino'],
                'build' => [
                    'variant' => 'esp32',
                    'partitions' => 'custom.csv',
                ],
            ]);

            $customContent = "# Explicit custom partition table\nnvs,data,nvs,0x9000,0x5000,\n";
            $defaultContent = "# Must not be selected\nnvs,data,nvs,0x9000,0x6000,\n";

            $this->writeFrameworkFile(
                $frameworkDirectory,
                'tools/partitions/custom.csv',
                $customContent,
            );
            $this->writeFrameworkFile(
                $frameworkDirectory,
                'tools/partitions/default.csv',
                $defaultContent,
            );

            $cache = $this->createCatalogCache($directory);
            $provider = new PlatformIoBoardCatalogProvider(
                new TestPlatformIoPackageInstaller($boardsDirectory, $frameworkDirectory),
                $cache,
            );

            $provider->getBoards('7.1.2', 'arduino');

            $record = $this->readPartitionRecord($cache, '7.1.2', 'arduino', 'esp32dev');

            self::assertSame('available', $record['status']);
            self::assertSame('framework', $record['source']);
            self::assertSame('custom.csv', $record['filename']);
            self::assertSame('tools/partitions/custom.csv', $record['relativePath']);
            $this->assertPartitionContentIntegrity($record, $customContent);
        } finally {
            $this->removeTemporaryDirectory($directory);
        }
    }

    /**
     * @throws RandomException
     */
    public function testItDoesNotFallBackWhenAnExplicitArduinoPartitionTableIsMissing(): void
    {
        $directory = $this->createTemporaryDirectory();

        try {
            [$boardsDirectory, $frameworkDirectory] = $this->createDiscoveryFixture($directory);

            $this->writeBoard($boardsDirectory, 'esp32dev', [
                'name' => 'ESP32 Dev Module',
                'frameworks' => ['arduino'],
                'build' => [
                    'variant' => 'esp32',
                    'partitions' => 'missing.csv',
                ],
            ]);

            $this->writeFrameworkFile(
                $frameworkDirectory,
                'tools/partitions/default.csv',
                "# This fallback must not be selected\n",
            );

            $cache = $this->createCatalogCache($directory);
            $provider = new PlatformIoBoardCatalogProvider(
                new TestPlatformIoPackageInstaller($boardsDirectory, $frameworkDirectory),
                $cache,
            );

            $provider->getBoards('7.1.2', 'arduino');

            $record = $this->readPartitionRecord($cache, '7.1.2', 'arduino', 'esp32dev');

            self::assertSame('unavailable', $record['status']);
            self::assertArrayNotHasKey('content', $record);
            self::assertArrayNotHasKey('relativePath', $record);
        } finally {
            $this->removeTemporaryDirectory($directory);
        }
    }

    /**
     * @throws RandomException
     */
    public function testItDiscoversTheEspIdfDefaultPartitionTable(): void
    {
        $directory = $this->createTemporaryDirectory();

        try {
            [$boardsDirectory, $frameworkDirectory] = $this->createDiscoveryFixture($directory);

            $this->writeBoard($boardsDirectory, 'esp32dev', [
                'name' => 'ESP32 Dev Module',
                'frameworks' => ['espidf'],
            ]);

            $partitionContent = "# ESP-IDF single application partition table\nnvs,data,nvs,0x9000,0x5000,\n";

            $this->writeFrameworkFile(
                $frameworkDirectory,
                'components/partition_table/partitions_singleapp.csv',
                $partitionContent,
            );

            $cache = $this->createCatalogCache($directory);
            $provider = new PlatformIoBoardCatalogProvider(
                new TestPlatformIoPackageInstaller($boardsDirectory, $frameworkDirectory),
                $cache,
            );

            $provider->getBoards('7.1.2', 'espidf');

            $record = $this->readPartitionRecord($cache, '7.1.2', 'espidf', 'esp32dev');

            self::assertSame('available', $record['status']);
            self::assertSame('framework', $record['source']);
            self::assertSame(
                'partitions_singleapp.csv',
                $record['filename'],
            );
            self::assertSame(
                'components/partition_table/partitions_singleapp.csv',
                $record['relativePath'],
            );
            $this->assertPartitionContentIntegrity($record, $partitionContent);
        } finally {
            $this->removeTemporaryDirectory($directory);
        }
    }

    /**
     * @throws RandomException
     */
    public function testItRejectsAnUnsafeExplicitArduinoPartitionPath(): void
    {
        $directory = $this->createTemporaryDirectory();

        try {
            [$boardsDirectory, $frameworkDirectory] = $this->createDiscoveryFixture($directory);

            $this->writeBoard($boardsDirectory, 'esp32dev', [
                'name' => 'ESP32 Dev Module',
                'frameworks' => ['arduino'],
                'build' => [
                    'variant' => 'esp32',
                    'partitions' => '../outside.csv',
                ],
            ]);

            $this->writeFrameworkFile(
                $frameworkDirectory,
                'tools/partitions/default.csv',
                "# Must not be used as fallback\n",
            );

            // This file exists outside the framework package directory.
            // Discovery must reject the path instead of reading it.
            file_put_contents(
                dirname($frameworkDirectory) . DIRECTORY_SEPARATOR . 'outside.csv',
                "# Outside package boundary\n",
            );

            $cache = $this->createCatalogCache($directory);
            $provider = new PlatformIoBoardCatalogProvider(
                new TestPlatformIoPackageInstaller($boardsDirectory, $frameworkDirectory),
                $cache,
            );

            $provider->getBoards('7.1.2', 'arduino');

            $record = $this->readPartitionRecord($cache, '7.1.2', 'arduino', 'esp32dev');

            self::assertSame('unavailable', $record['status']);
            self::assertArrayNotHasKey('content', $record);
            self::assertArrayNotHasKey('relativePath', $record);
        } finally {
            $this->removeTemporaryDirectory($directory);
        }
    }

    /**
     * @throws RandomException
     */
    public function testItDiscoversAndRetrievesTheHugeApplicationPreset(): void
    {
        $directory = $this->createTemporaryDirectory();

        try {
            [$boardsDirectory, $frameworkDirectory] =
                $this->createDiscoveryFixture($directory);

            $this->writeBoard($boardsDirectory, 'esp32dev', [
                'name' => 'ESP32 Dev Module',
                'frameworks' => ['arduino'],
                'build' => [
                    'variant' => 'esp32',
                ],
            ]);

            $defaultContent =
                "# Default partition table\nnvs,data,nvs,0x9000,0x5000,\n";

            $hugeContent =
                "# Huge Application partition table\nnvs,data,nvs,0x9000,0x5000,\napp0,app,factory,0x10000,0x300000,\n";

            $this->writeFrameworkFile(
                $frameworkDirectory,
                'tools/partitions/default.csv',
                $defaultContent,
            );

            $this->writeFrameworkFile(
                $frameworkDirectory,
                'tools/partitions/huge_app.csv',
                $hugeContent,
            );

            $cache = $this->createCatalogCache($directory);

            $provider = new PlatformIoBoardCatalogProvider(
                new TestPlatformIoPackageInstaller(
                    $boardsDirectory,
                    $frameworkDirectory,
                ),
                $cache,
            );

            $provider->getBoards('7.1.2', 'arduino');

            $availability = $provider->getPartitionAvailability(
                '7.1.2',
                'arduino',
            );

            self::assertTrue($availability['esp32dev']['board_default']);
            self::assertTrue($availability['esp32dev']['huge_app']);

            $default = $provider->getPartitionTable(
                '7.1.2',
                'arduino',
                'esp32dev',
                'board_default',
            );

            $huge = $provider->getPartitionTable(
                '7.1.2',
                'arduino',
                'esp32dev',
                'huge_app',
            );

            self::assertSame($defaultContent, $default['content']);
            self::assertSame($hugeContent, $huge['content']);
            self::assertSame(
                hash('sha256', $hugeContent),
                $huge['sha256'],
            );
            self::assertSame('huge_app.csv', $huge['filename']);
        } finally {
            $this->removeTemporaryDirectory($directory);
        }
    }

    /**
     * @throws RandomException
     */
    public function testItReportsHugeApplicationUnavailableWhenPresetDoesNotExist(): void
    {
        $directory = $this->createTemporaryDirectory();

        try {
            [$boardsDirectory, $frameworkDirectory] =
                $this->createDiscoveryFixture($directory);

            $this->writeBoard($boardsDirectory, 'esp32dev', [
                'name' => 'ESP32 Dev Module',
                'frameworks' => ['arduino'],
                'build' => [
                    'variant' => 'esp32',
                ],
            ]);

            $this->writeFrameworkFile(
                $frameworkDirectory,
                'tools/partitions/default.csv',
                "# Default partition table\nnvs,data,nvs,0x9000,0x5000,\n",
            );

            $provider = new PlatformIoBoardCatalogProvider(
                new TestPlatformIoPackageInstaller(
                    $boardsDirectory,
                    $frameworkDirectory,
                ),
                $this->createCatalogCache($directory),
            );

            $provider->getBoards('7.1.2', 'arduino');

            $availability = $provider->getPartitionAvailability(
                '7.1.2',
                'arduino',
            );

            self::assertTrue($availability['esp32dev']['board_default']);
            self::assertFalse($availability['esp32dev']['huge_app']);

            try {
                $provider->getPartitionTable(
                    '7.1.2',
                    'arduino',
                    'esp32dev',
                    'huge_app',
                );

                self::fail('An unavailable Huge Application preset must not be returned.');
            } catch (RuntimeException $exception) {
                self::assertStringContainsString(
                    'unavailable',
                    strtolower($exception->getMessage()),
                );
            }
        } finally {
            $this->removeTemporaryDirectory($directory);
        }
    }

    /**
     * @throws RandomException
     */
    public function testItReusesCachedPartitionRecordsWithoutReinstallingPackages(): void
    {
        $directory = $this->createTemporaryDirectory();

        try {
            [$boardsDirectory, $frameworkDirectory] = $this->createDiscoveryFixture($directory);

            $this->writeBoard($boardsDirectory, 'esp32dev', [
                'name' => 'ESP32 Dev Module',
                'frameworks' => ['arduino'],
                'build' => ['variant' => 'esp32'],
            ]);

            $partitionContent = "# Cached partition table\nnvs,data,nvs,0x9000,0x5000,\n";

            $this->writeFrameworkFile(
                $frameworkDirectory,
                'variants/esp32/partitions.csv',
                $partitionContent,
            );

            $installer = new TestPlatformIoPackageInstaller(
                $boardsDirectory,
                $frameworkDirectory,
            );
            $cache = $this->createCatalogCache($directory);

            $firstProvider = new PlatformIoBoardCatalogProvider($installer, $cache);
            $firstProvider->getBoards('7.1.2', 'arduino');

            $firstRecord = $this->readPartitionRecord(
                $cache,
                '7.1.2',
                'arduino',
                'esp32dev',
            );

            self::assertSame(1, $installer->installationCount);

            // A second provider simulates another request using the same
            // persistent cache directory.
            $secondProvider = new PlatformIoBoardCatalogProvider(
                $installer,
                $this->createCatalogCache($directory),
            );
            $secondProvider->getBoards('7.1.2', 'arduino');

            $secondRecord = $this->readPartitionRecord(
                $cache,
                '7.1.2',
                'arduino',
                'esp32dev',
            );

            self::assertSame($firstRecord, $secondRecord);
            self::assertSame(
                1,
                $installer->installationCount,
                'A partition-table cache hit must not reinstall the platform or framework packages.',
            );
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

    /**
     * Create separate board and framework package directories.
     *
     * @return array{0: string, 1: string}
     */
    private function createDiscoveryFixture(string $directory): array
    {
        $boardsDirectory = $directory . DIRECTORY_SEPARATOR . 'boards';
        $frameworkDirectory = $directory . DIRECTORY_SEPARATOR . 'framework';

        if (
            !mkdir($boardsDirectory, 0700, true)
            || !mkdir($frameworkDirectory, 0700, true)
        ) {
            self::fail('The PlatformIO discovery fixture directories could not be created.');
        }

        return [$boardsDirectory, $frameworkDirectory];
    }

    private function writeFrameworkFile(
        string $frameworkDirectory,
        string $relativePath,
        string $content,
    ): void {
        $path = $frameworkDirectory
            . DIRECTORY_SEPARATOR
            . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);

        $parent = dirname($path);

        if (!is_dir($parent) && !mkdir($parent, 0700, true) && !is_dir($parent)) {
            self::fail('The framework fixture directory could not be created.');
        }

        if (file_put_contents($path, $content) === false) {
            self::fail('The framework fixture file could not be written.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function readPartitionRecord(
        PlatformIoDiscoveryCatalogCache $cache,
        string $version,
        string $framework,
        string $boardId,
    ): array {
        $catalog = $cache->read($version);

        self::assertNotNull($catalog, 'The discovery catalog should exist.');
        self::assertArrayHasKey('partitionTables', $catalog);
        self::assertArrayHasKey($framework, $catalog['partitionTables']);
        self::assertArrayHasKey($boardId, $catalog['partitionTables'][$framework]);

        $record = $catalog['partitionTables'][$framework][$boardId];

        self::assertIsArray($record);

        return $record;
    }

    /**
     * @param array<string, mixed> $record
     */
    private function assertPartitionContentIntegrity(
        array $record,
        string $expectedContent,
    ): void {
        self::assertSame($expectedContent, $record['content']);
        self::assertSame(strlen($expectedContent), $record['sizeBytes']);
        self::assertSame(hash('sha256', $expectedContent), $record['sha256']);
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
        private readonly ?string $frameworkDirectory = null,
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

    public function withPlatformDiscoveryContext(string $version, string $framework, callable $callback, ?callable $onStage = null,): mixed {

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
                frameworkDirectory: $this->frameworkDirectory ?? dirname($this->boardsDirectory),
                frameworkPackageName: $packageName,
                frameworkPackageVersion: $packageVersion,
                platformManifest: $platformManifest,
                frameworkManifest: $frameworkManifest,
            ),
        );
    }


}
