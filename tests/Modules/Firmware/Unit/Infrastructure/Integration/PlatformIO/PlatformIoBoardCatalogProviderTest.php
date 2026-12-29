<?php

declare(strict_types=1);

namespace App\Tests\Modules\Firmware\Unit\Infrastructure\Integration\PlatformIO;

use App\Modules\Firmware\Infrastructure\Integration\PlatformIO\PlatformIoBoardCatalogProvider;
use App\Modules\Firmware\Infrastructure\Integration\PlatformIO\PlatformIoRegistryClient;
use PHPUnit\Framework\TestCase;
use Psr\Cache\InvalidArgumentException;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use ZipArchive;

final class PlatformIoBoardCatalogProviderTest extends TestCase
{
    /**
     * @throws \JsonException
     */
    public function testItReadsAndCachesBoardDefinitionsFromTheSelectedVersion(): void
    {
        $archivePath = $this->createZipArchive([
            'boards/esp32dev.json' => json_encode(
                [
                    'name' => 'Espressif ESP32 Dev Module',
                    'frameworks' => ['arduino', 'espidf'],
                    'upload' => [
                        'maximum_ram_size' => 327680,
                    ],
                    'upload.flash_size' => '4MB',
                ],
                JSON_THROW_ON_ERROR,
            ),
            'boards/esp32-s3-devkitc-1.json' => json_encode(
                [
                    'name' => 'Espressif ESP32-S3-DevKitC-1',
                    'frameworks' => ['arduino'],
                    'upload' => [
                        'maximum_ram_size' => 327680,
                    ],
                ],
                JSON_THROW_ON_ERROR,
            ),
            'platform.json' => json_encode(
                [
                    'name' => 'espressif32',
                    'version' => '7.1.2',
                ],
                JSON_THROW_ON_ERROR,
            ),
        ]);

        $archiveContents = file_get_contents($archivePath);

        self::assertIsString($archiveContents);

        $metadata = $this->createRegistryMetadata(
            '7.1.2',
            $archiveContents,
        );

        $requestCount = 0;

        $httpClient = new MockHttpClient(
            static function (
                string $method,
                string $url,
            ) use (&$requestCount, $metadata, $archiveContents): MockResponse {
                ++$requestCount;

                if (str_starts_with($url, 'https://api.registry.platformio.org/')) {
                    return new MockResponse(
                        json_encode($metadata, JSON_THROW_ON_ERROR),
                        ['http_code' => 200],
                    );
                }

                return new MockResponse(
                    $archiveContents,
                    ['http_code' => 200],
                );
            },
        );

        try {
            $cache = new ArrayAdapter();

            $registryClient = new PlatformIoRegistryClient(
                $httpClient,
                $cache,
            );

            $provider = new PlatformIoBoardCatalogProvider(
                $registryClient,
                $cache,
            );

            $arduinoBoards = $provider->getBoards(
                '7.1.2',
                'arduino',
            );

            self::assertCount(2, $provider->getBoards('7.1.2'));
            self::assertCount(2, $arduinoBoards);

            self::assertSame(
                'esp32dev',
                $arduinoBoards[0]['id'],
            );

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
                2,
                $requestCount,
                'The Registry metadata and platform archive should only be requested once for a cached catalog.',
            );
        } catch (InvalidArgumentException $e) {
        } finally {
            unlink($archivePath);
        }
    }

    /**
     * @throws \JsonException
     */
    public function testItFiltersBoardsByFramework(): void
    {
        $archivePath = $this->createZipArchive([
            'boards/esp32dev.json' => json_encode(
                [
                    'name' => 'ESP32 Dev Module',
                    'frameworks' => ['arduino', 'espidf'],
                ],
                JSON_THROW_ON_ERROR,
            ),
            'boards/esp32-c3-devkitm-1.json' => json_encode(
                [
                    'name' => 'ESP32-C3 DevKitM-1',
                    'frameworks' => ['espidf'],
                ],
                JSON_THROW_ON_ERROR,
            ),
        ]);

        $archiveContents = file_get_contents($archivePath);

        self::assertIsString($archiveContents);

        $metadata = $this->createRegistryMetadata(
            '7.1.2',
            $archiveContents,
        );

        $httpClient = new MockHttpClient(
            [
                new MockResponse(
                    json_encode($metadata, JSON_THROW_ON_ERROR),
                    ['http_code' => 200],
                ),
                new MockResponse(
                    $archiveContents,
                    ['http_code' => 200],
                ),
            ],
        );

        try {
            $cache = new ArrayAdapter();

            $provider = new PlatformIoBoardCatalogProvider(
                new PlatformIoRegistryClient(
                    $httpClient,
                    $cache,
                ),
                $cache,
            );

            $boards = $provider->getBoards(
                '7.1.2',
                'espidf',
            );

            self::assertCount(2, $boards);

            $arduinoBoards = $provider->getBoards(
                '7.1.2',
                'arduino',
            );

            self::assertCount(1, $arduinoBoards);
            self::assertSame('esp32dev', $arduinoBoards[0]['id']);
        } catch (InvalidArgumentException $e) {
        } finally {
            unlink($archivePath);
        }
    }

    /**
     * @throws \JsonException
     */
    public function testItRejectsArchivePathTraversalEntries(): void
    {
        $archivePath = $this->createZipArchive([
            'boards/../malicious.json' => json_encode(
                [
                    'name' => 'Malicious board',
                    'frameworks' => ['arduino'],
                ],
                JSON_THROW_ON_ERROR,
            ),
            'boards/esp32dev.json' => json_encode(
                [
                    'name' => 'ESP32 Dev Module',
                    'frameworks' => ['arduino'],
                ],
                JSON_THROW_ON_ERROR,
            ),
        ]);

        $archiveContents = file_get_contents($archivePath);

        self::assertIsString($archiveContents);

        $metadata = $this->createRegistryMetadata(
            '7.1.2',
            $archiveContents,
        );

        $httpClient = new MockHttpClient(
            [
                new MockResponse(
                    json_encode($metadata, JSON_THROW_ON_ERROR),
                    ['http_code' => 200],
                ),
                new MockResponse(
                    $archiveContents,
                    ['http_code' => 200],
                ),
            ],
        );

        try {
            $cache = new ArrayAdapter();

            $provider = new PlatformIoBoardCatalogProvider(
                new PlatformIoRegistryClient(
                    $httpClient,
                    $cache,
                ),
                $cache,
            );

            $this->expectException(\RuntimeException::class);
            $this->expectExceptionMessage('path traversal');

            $provider->getBoards('7.1.2');
        } catch (InvalidArgumentException $e) {
        } finally {
            unlink($archivePath);
        }
    }

    /**
     * @throws \JsonException
     */
    public function testItRejectsInvalidBoardJson(): void
    {
        $archivePath = $this->createZipArchive([
            'boards/esp32dev.json' => '{ invalid json',
        ]);

        $archiveContents = file_get_contents($archivePath);

        self::assertIsString($archiveContents);

        $metadata = $this->createRegistryMetadata(
            '7.1.2',
            $archiveContents,
        );

        $httpClient = new MockHttpClient(
            [
                new MockResponse(
                    json_encode($metadata, JSON_THROW_ON_ERROR),
                    ['http_code' => 200],
                ),
                new MockResponse(
                    $archiveContents,
                    ['http_code' => 200],
                ),
            ],
        );

        try {
            $cache = new ArrayAdapter();

            $provider = new PlatformIoBoardCatalogProvider(
                new PlatformIoRegistryClient(
                    $httpClient,
                    $cache,
                ),
                $cache,
            );

            $this->expectException(\RuntimeException::class);
            $this->expectExceptionMessage('contains invalid JSON');

            $provider->getBoards('7.1.2');
        } catch (InvalidArgumentException $e) {
        } finally {
            unlink($archivePath);
        }
    }

    /**
     * @param array<string, string> $entries
     */
    private function createZipArchive(array $entries): string
    {
        $archivePath = sys_get_temp_dir()
            . DIRECTORY_SEPARATOR
            . 'omniesp-board-test-'
            . bin2hex(random_bytes(8))
            . '.zip';

        $archive = new ZipArchive();

        if ($archive->open(
                $archivePath,
                ZipArchive::CREATE | ZipArchive::OVERWRITE,
            ) !== true) {
            self::fail('The test ZIP archive could not be created.');
        }

        foreach ($entries as $path => $content) {
            if (!$archive->addFromString($path, $content)) {
                $archive->close();

                self::fail(
                    sprintf('Could not add "%s" to the test archive.', $path),
                );
            }
        }

        $archive->close();

        return $archivePath;
    }

    /**
     * @return array<string, mixed>
     */
    private function createRegistryMetadata(
        string $version,
        string $archiveContents,
    ): array {
        return [
            'versions' => [
                [
                    'name' => $version,
                    'files' => [
                        [
                            'system' => '*',
                            'download_url' => sprintf(
                                'https://dl.registry.platformio.org/espressif32-%s.zip',
                                $version,
                            ),
                            'size' => strlen($archiveContents),
                            'checksum' => [
                                'sha256' => hash(
                                    'sha256',
                                    $archiveContents,
                                ),
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }
}
