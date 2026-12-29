<?php

declare(strict_types=1);

namespace App\Tests\Modules\Firmware\Unit\Infrastructure\Integration\PlatformIO;

use App\Modules\Firmware\Infrastructure\Integration\PlatformIO\PlatformIoRegistryClient;
use PHPUnit\Framework\TestCase;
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
                ['name' => 123],
                null,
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

    public function testItRemovesDuplicateVersions(): void
    {
        $metadata = [
            'versions' => [
                ['name' => '7.1.2'],
                ['name' => '7.1.2'],
                ['name' => '7.0.0'],
            ],
        ];

        $client = new PlatformIoRegistryClient(
            new MockHttpClient(
                new MockResponse(
                    json_encode($metadata, JSON_THROW_ON_ERROR),
                    ['http_code' => 200],
                ),
            ),
            new ArrayAdapter(),
        );

        self::assertSame(
            ['7.1.2', '7.0.0'],
            $client->getAvailableVersions(),
        );
    }

    public function testItRejectsInvalidRegistryMetadataStructure(): void
    {
        $client = new PlatformIoRegistryClient(
            new MockHttpClient(
                new MockResponse(
                    json_encode(
                        ['versions' => 'invalid'],
                        JSON_THROW_ON_ERROR,
                    ),
                    ['http_code' => 200],
                ),
            ),
            new ArrayAdapter(),
        );

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('invalid structure');

        $client->getAvailableVersions();
    }

    public function testItRejectsRegistryHttpErrors(): void
    {
        $client = new PlatformIoRegistryClient(
            new MockHttpClient(
                new MockResponse(
                    '{"message":"Unavailable"}',
                    ['http_code' => 503],
                ),
            ),
            new ArrayAdapter(),
        );

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage(
            'The PlatformIO Registry could not provide platform metadata.',
        );

        $client->getAvailableVersions();
    }

    public function testItRejectsInvalidJsonMetadata(): void
    {
        $client = new PlatformIoRegistryClient(
            new MockHttpClient(
                new MockResponse(
                    '{ invalid json',
                    ['http_code' => 200],
                ),
            ),
            new ArrayAdapter(),
        );

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage(
            'The PlatformIO Registry returned invalid JSON metadata.',
        );

        $client->getAvailableVersions();
    }
}
