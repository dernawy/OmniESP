<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Infrastructure\Integration\PlatformIO;

use Psr\Cache\InvalidArgumentException;
use RuntimeException;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Throwable;

final readonly class PlatformIoRegistryClient
{
    private const PACKAGE_URL =
        'https://api.registry.platformio.org/v3/packages/platformio/platform/espressif32';

    private const METADATA_CACHE_KEY =
        'platformio_registry_espressif32_metadata_v2';

    private const VERSION_PATTERN =
        '/^(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)(?:-[0-9A-Za-z.-]+)?(?:\+[0-9A-Za-z.-]+)?$/D';

    public function __construct(
        private HttpClientInterface $httpClient,
        private CacheInterface $cache,
        private int $metadataTtlSeconds = 21600,
    ) {
        if ($this->metadataTtlSeconds < 1) {
            throw new RuntimeException(
                'The PlatformIO Registry metadata cache duration is invalid.',
            );
        }
    }

    /**
     * Returns exact versions advertised by the Registry,
     * sorted from newest to oldest.
     *
     * @return list<string>
     * @throws InvalidArgumentException
     */
    public function getAvailableVersions(): array
    {
        $metadata = $this->getPackageMetadata();
        $versions = $metadata['versions'] ?? null;

        if (!is_array($versions) || !array_is_list($versions)) {
            throw new RuntimeException('The PlatformIO Registry returned an invalid version list.',);
        }

        $names = [];

        foreach ($versions as $version) {

            if (!is_array($version)) {
                continue;
            }

            $name = $version['name'] ?? null;

            if (!is_string($name) || !$this->isValidVersion($name)) {
                continue;
            }

            $names[$name] = $name;
        }

        $result = array_values($names);

        usort($result, static fn (string $left, string $right): int => version_compare($right, $left),);

        return $result;
    }

    /**
     * @return array<string, mixed>
     * @throws InvalidArgumentException
     */
    private function getPackageMetadata(): array
    {
        return $this->cache->get(
            self::METADATA_CACHE_KEY,
            function (ItemInterface $item): array {
                $item->expiresAfter($this->metadataTtlSeconds);

                $response = $this->httpClient->request(
                    'GET',
                    self::PACKAGE_URL,
                    [
                        'headers' => [
                            'Accept' => 'application/json',
                        ],
                        'timeout' => 20,
                        'max_duration' => 30,
                        'max_redirects' => 2,
                    ],
                );

                try {
                    if ($response->getStatusCode() !== 200) {
                        throw new RuntimeException('The PlatformIO Registry could not provide platform metadata.',);
                    }

                    $metadata = $response->toArray(false);
                }
                catch (RuntimeException $exception) {
                    throw $exception;
                }
                catch (Throwable $exception) {

                    throw new RuntimeException('The PlatformIO Registry returned invalid JSON metadata.', 0, $exception,);
                }
                finally {
                    $response->cancel();
                }

                if (!is_array($metadata) || !isset($metadata['versions']) || !is_array($metadata['versions'])) {
                    throw new RuntimeException('The PlatformIO Registry package metadata has an invalid structure.',);
                }

                return $metadata;
            },
        );
    }

    private function isValidVersion(string $version): bool
    {
        return preg_match(self::VERSION_PATTERN, $version) === 1;
    }
}
