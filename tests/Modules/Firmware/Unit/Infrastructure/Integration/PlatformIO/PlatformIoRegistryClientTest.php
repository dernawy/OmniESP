<?php

declare(strict_types=1);

namespace App\Tests\Modules\Firmware\Unit\Infrastructure\Integration\PlatformIO;

use App\Modules\Firmware\Infrastructure\Integration\PlatformIO\PlatformIoRegistryClient;
use PHPUnit\Framework\TestCase;
use Random\RandomException;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class PlatformIoRegistryClientTest extends TestCase
{
    public function testItDiscoversAndCachesAvailableVersions(): void
    {
        $requestCount = 0;

        $metadata = [
            'versions' => [
                ['name' => '6.13.0'],
                ['name' => '7.1.2'],
                ['name' => '7.0.0'],
                ['name' => 'invalid-version'],
            ],
        ];

        $httpClient = new MockHttpClient(
            static function (
                string $method,
                string $url,
            ) use (&$requestCount, $metadata): MockResponse {
                ++$requestCount;

                self::assertSame('GET', $method);
                self::assertSame(
                    'https://api.registry.platformio.org/v3/packages/platformio/platform/espressif32',
                    $url,
                );

                return new MockResponse(
                    json_encode($metadata, JSON_THROW_ON_ERROR),
                    ['http_code' => 200],
                );
            },
        );

        $client = new PlatformIoRegistryClient(
            $httpClient,
            new ArrayAdapter(),
        );

        $expected = [
            '7.1.2',
            '7.0.0',
            '6.13.0',
        ];

        self::assertSame($expected, $client->getAvailableVersions());
        self::assertSame($expected, $client->getAvailableVersions());
        self::assertSame(1, $requestCount);
    }

    /**
     * @throws RandomException
     */
    public function testItDownloadsAndVerifiesTheExactSelectedVersion(): void
    {
        $archiveContents = 'platform archive fixture';
        $archiveChecksum = hash('sha256', $archiveContents);

        $metadata = [
            'versions' => [
                [
                    'name' => '6.13.0',
                    'files' => [
                        [
                            'system' => '*',
                            'download_url' => 'https://dl.registry.platformio.org/espressif32-6.13.0.zip',
                            'size' => strlen($archiveContents),
                            'checksum' => [
                                'sha256' => $archiveChecksum,
                            ],
                        ],
                    ],
                ],
                [
                    'name' => '7.1.2',
                    'files' => [
                        [
                            'system' => '*',
                            'download_url' => 'https://dl.registry.piolabs.com/download/platformio/platform/espressif32/7.1.2/espressif32-7.1.2.tar.gz',
                            'size' => strlen($archiveContents),
                            'checksum' => [
                                'sha256' => $archiveChecksum,
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $httpClient = new MockHttpClient(
            static function (
                string $method,
                string $url,
            ) use ($metadata, $archiveContents): MockResponse {
                if (str_starts_with($url, 'https://api.registry.platformio.org/')) {
                    return new MockResponse(
                        json_encode($metadata, JSON_THROW_ON_ERROR),
                        ['http_code' => 200],
                    );
                }

                self::assertSame(
                    'https://dl.registry.piolabs.com/download/platformio/platform/espressif32/7.1.2/espressif32-7.1.2.tar.gz',
                    $url,
                );

                return new MockResponse(
                    $archiveContents,
                    ['http_code' => 200],
                );
            },
        );

        $temporaryDirectory = sys_get_temp_dir()
            . DIRECTORY_SEPARATOR
            . 'omniesp-registry-test-'
            . bin2hex(random_bytes(8));

        self::assertTrue(mkdir($temporaryDirectory, 0700, true));

        try {
            $client = new PlatformIoRegistryClient(
                $httpClient,
                new ArrayAdapter(),
            );

            $archivePath = $client->downloadPlatformArchive(
                '7.1.2',
                $temporaryDirectory,
            );

            self::assertFileExists($archivePath);
            self::assertSame(
                $archiveContents,
                file_get_contents($archivePath),
            );
            self::assertSame(
                $archiveChecksum,
                hash_file('sha256', $archivePath),
            );
            self::assertStringEndsWith(
                'platform-espressif32-7.1.2.tar.gz',
                $archivePath,
            );
        } finally {
            foreach (glob($temporaryDirectory . DIRECTORY_SEPARATOR . '*') ?: [] as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }

            rmdir($temporaryDirectory);
        }
    }

    public function testItRejectsAnUnavailableExactVersion(): void
    {
        $httpClient = new MockHttpClient(
            new MockResponse(
                json_encode(
                    [
                        'versions' => [
                            ['name' => '7.1.2', 'files' => []],
                        ],
                    ],
                    JSON_THROW_ON_ERROR,
                ),
                ['http_code' => 200],
            ),
        );

        $temporaryDirectory = sys_get_temp_dir()
            . DIRECTORY_SEPARATOR
            . 'omniesp-registry-test-'
            . bin2hex(random_bytes(8));

        self::assertTrue(mkdir($temporaryDirectory, 0700, true));

        try {
            $client = new PlatformIoRegistryClient(
                $httpClient,
                new ArrayAdapter(),
            );

            $this->expectException(\RuntimeException::class);
            $this->expectExceptionMessage(
                'PlatformIO platform version "7.0.0" is not available',
            );

            $client->downloadPlatformArchive(
                '7.0.0',
                $temporaryDirectory,
            );
        } finally {
            rmdir($temporaryDirectory);
        }
    }

    /**
     * @throws RandomException
     */
    public function testItRejectsAnInvalidRegistryChecksumBeforeDownloading(): void
    {
        $metadata = [
            'versions' => [
                [
                    'name' => '7.1.2',
                    'files' => [
                        [
                            'system' => '*',
                            'download_url' => 'https://dl.registry.platformio.org/espressif32-7.1.2.zip',
                            'size' => 10,
                            'checksum' => [
                                'sha256' => 'invalid-checksum',
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $requestCount = 0;

        $httpClient = new MockHttpClient(
            static function () use (&$requestCount, $metadata): MockResponse {
                ++$requestCount;

                return new MockResponse(
                    json_encode($metadata, JSON_THROW_ON_ERROR),
                    ['http_code' => 200],
                );
            },
        );

        $temporaryDirectory = sys_get_temp_dir()
            . DIRECTORY_SEPARATOR
            . 'omniesp-registry-test-'
            . bin2hex(random_bytes(8));

        self::assertTrue(mkdir($temporaryDirectory, 0700, true));

        try {
            $client = new PlatformIoRegistryClient(
                $httpClient,
                new ArrayAdapter(),
            );

            try {
                $client->downloadPlatformArchive(
                    '7.1.2',
                    $temporaryDirectory,
                );

                self::fail('An invalid Registry checksum should be rejected.');
            } catch (\RuntimeException $exception) {
                self::assertStringContainsString(
                    'valid SHA-256 checksum',
                    $exception->getMessage(),
                );
            }

            self::assertSame(
                1,
                $requestCount,
                'The archive must not be downloaded when its checksum metadata is invalid.',
            );
        } finally {
            rmdir($temporaryDirectory);
        }
    }
}
