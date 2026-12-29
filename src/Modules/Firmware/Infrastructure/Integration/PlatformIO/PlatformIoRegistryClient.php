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
    private const PACKAGE_URL = 'https://api.registry.platformio.org/v3/packages/platformio/platform/espressif32';

    private const METADATA_CACHE_KEY = 'platformio_registry_espressif32_metadata_v1';

    private const VERSION_PATTERN = '/^(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)(?:-[0-9A-Za-z.-]+)?(?:\+[0-9A-Za-z.-]+)?$/D';

    public function __construct(
        private HttpClientInterface $httpClient,
        private CacheInterface $cache,
        private int $metadataTtlSeconds = 21600,
        private int $maximumArchiveBytes = 104857600,
    ) {
    }

    /**
     * Returns all exact versions currently advertised by the Registry,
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
     * Downloads the exact Registry archive into the supplied temporary
     * directory. The caller owns the temporary directory and must delete it.
     *
     * @throws RuntimeException When the version, Registry response,
     *                          archive, or checksum is invalid.
     */
    public function downloadPlatformArchive(string $version, string $destinationDirectory,): string {

        if (!$this->isValidVersion($version)) {
            throw new RuntimeException('The requested PlatformIO platform version is invalid.',);
        }

        if (!is_dir($destinationDirectory) || !is_writable($destinationDirectory)) {
            throw new RuntimeException('The temporary PlatformIO archive directory is not writable.',);
        }

        $versionMetadata = $this->findExactVersion($version);
        $file = $this->selectPackageFile($versionMetadata);

        $downloadUrl = $file['download_url'] ?? null;
        $checksum = $file['checksum']['sha256'] ?? null;
        $expectedSize = $file['size'] ?? null;

        if (!is_string($downloadUrl) || !$this->isTrustedDownloadUrl($downloadUrl)) {
            throw new RuntimeException('The PlatformIO Registry returned an invalid package download URL.',);
        }

        if (!is_string($checksum) || preg_match('/^[a-f0-9]{64}$/iD', $checksum) !== 1) {
            throw new RuntimeException('The PlatformIO Registry did not provide a valid SHA-256 checksum.',);
        }

        if ($expectedSize !== null && (!is_int($expectedSize) || $expectedSize < 1)) {
            throw new RuntimeException('The PlatformIO Registry returned an invalid archive size.',);
        }

        if ($expectedSize !== null && $expectedSize > $this->maximumArchiveBytes) {
            throw new RuntimeException('The PlatformIO platform archive exceeds the permitted download size.',);
        }

        $extension = $this->resolveArchiveExtension($downloadUrl);

        $destinationPath = rtrim($destinationDirectory, DIRECTORY_SEPARATOR,) . DIRECTORY_SEPARATOR . 'platform-espressif32-' . $version . $extension;

        $partialPath = $destinationPath . '.part';

        $this->downloadAndVerify($downloadUrl, $partialPath, $destinationPath, strtolower($checksum), $expectedSize,);

        return $destinationPath;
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

                $response = $this->httpClient->request('GET', self::PACKAGE_URL, ['headers' => ['Accept' => 'application/json',], 'timeout' => 20, 'max_duration' => 30, 'max_redirects' => 2,],);

                if ($response->getStatusCode() !== 200) {
                    throw new RuntimeException('The PlatformIO Registry could not provide platform metadata.',);
                }

                try {
                    $metadata = $response->toArray(false);
                }
                catch (Throwable $exception) {
                    throw new RuntimeException(
                        'The PlatformIO Registry returned invalid JSON metadata.', 0, $exception,);
                }

                if (!is_array($metadata) || !isset($metadata['versions']) || !is_array($metadata['versions'])) {
                    throw new RuntimeException('The PlatformIO Registry package metadata has an invalid structure.',);
                }

                return $metadata;
            },
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function findExactVersion(string $version): array
    {
        $metadata = $this->getPackageMetadata();

        foreach ($metadata['versions'] as $entry) {

            if (!is_array($entry)) {
                continue;
            }

            if (($entry['name'] ?? null) === $version) {
                return $entry;
            }
        }

        throw new RuntimeException(sprintf('PlatformIO platform version "%s" is not available in the Registry.', $version,),);
    }

    /**
     * Selects a universal archive where available. If the Registry publishes
     * system-specific archives only, one deterministic archive is sufficient
     * for reading the platform's board JSON data; no executable from it runs.
     *
     * @param array<string, mixed> $versionMetadata
     *
     * @return array<string, mixed>
     */
    private function selectPackageFile(array $versionMetadata): array
    {
        $files = $versionMetadata['files'] ?? null;

        if (!is_array($files) || !array_is_list($files) || $files === []) {
            throw new RuntimeException('The selected PlatformIO version has no downloadable package archive.',);
        }

        $validFiles = [];

        foreach ($files as $file) {

            if (!is_array($file)) {
                continue;
            }

            $url = $file['download_url'] ?? null;

            if (!is_string($url) || !$this->isTrustedDownloadUrl($url)) {
                continue;
            }

            $validFiles[] = $file;
        }

        if ($validFiles === []) {
            throw new RuntimeException('The selected PlatformIO version has no valid package download.',);
        }

        foreach ($validFiles as $file) {

            $system = $file['system'] ?? null;

            if ($system === null || $system === '*' || $system === 'any') {
                return $file;
            }

            if (is_array($system) && in_array('*', $system, true)) {
                return $file;
            }
        }

        usort($validFiles, static function (array $left, array $right): int {return strcmp((string) ($left['system'] ?? ''), (string) ($right['system'] ?? ''),);},);

        return $validFiles[0];
    }

    private function downloadAndVerify(string $url, string $partialPath, string $destinationPath, string $expectedChecksum, ?int $expectedSize,): void {

        $response = null;
        $handle = null;

        try {

            $response = $this->httpClient->request('GET', $url, ['timeout' => 30, 'max_duration' => 300, 'max_redirects' => 5,],);

            if ($response->getStatusCode() !== 200) {
                throw new RuntimeException('The PlatformIO platform archive download failed.',);
            }

            $handle = fopen($partialPath, 'xb');

            if ($handle === false) {
                throw new RuntimeException('The temporary PlatformIO archive file could not be created.',);
            }

            $hashContext = hash_init('sha256');
            $downloadedBytes = 0;

            foreach ($this->httpClient->stream($response, 300) as $chunk) {

                if ($chunk->isTimeout()) {
                    throw new RuntimeException('The PlatformIO platform archive download timed out.',);
                }

                $content = $chunk->getContent();

                if ($content === '') {
                    continue;
                }

                $downloadedBytes += strlen($content);

                if ($downloadedBytes > $this->maximumArchiveBytes) {
                    throw new RuntimeException('The PlatformIO platform archive exceeds the permitted download size.',);
                }

                if ($expectedSize !== null && $downloadedBytes > $expectedSize) {
                    throw new RuntimeException('The downloaded PlatformIO archive is larger than the Registry metadata indicates.',);
                }

                hash_update($hashContext, $content);

                $offset = 0;
                $length = strlen($content);

                while ($offset < $length) {

                    $written = fwrite($handle, substr($content, $offset),);

                    if ($written === false || $written === 0) {
                        throw new RuntimeException('The temporary PlatformIO archive could not be written.',);
                    }

                    $offset += $written;
                }
            }

            if ($downloadedBytes < 1) {
                throw new RuntimeException('The PlatformIO Registry returned an empty package archive.',);
            }

            if ($expectedSize !== null && $downloadedBytes !== $expectedSize) {
                throw new RuntimeException('The downloaded PlatformIO archive size does not match the Registry metadata.',);
            }

            $actualChecksum = hash_final($hashContext);

            if (!hash_equals($expectedChecksum, $actualChecksum)) {
                throw new RuntimeException('The downloaded PlatformIO archive failed SHA-256 verification.',);
            }

            if (!fflush($handle)) {
                throw new RuntimeException('The temporary PlatformIO archive could not be flushed to disk.',);
            }

            fclose($handle);
            $handle = null;

            if (!rename($partialPath, $destinationPath)) {
                throw new RuntimeException('The verified PlatformIO archive could not be finalized.',);
            }
        }
        catch (Throwable $exception) {

            if ($exception instanceof RuntimeException) {
                throw $exception;
            }

            throw new RuntimeException('The PlatformIO platform archive could not be downloaded.', 0, $exception,);
        }
        finally {
            if (is_resource($handle)) {
                fclose($handle);
            }

            if (is_file($partialPath)) {
                unlink($partialPath);
            }

            if ($response !== null) {
                $response->cancel();
            }
        }
    }

    private function isValidVersion(string $version): bool
    {
        return preg_match(self::VERSION_PATTERN, $version) === 1;
    }

    private function isTrustedDownloadUrl(string $url): bool
    {
        $parts = parse_url($url);

        if (!is_array($parts)) {
            return false;
        }

        $trustedHosts = [
            'dl.registry.piolabs.com',
            'dl.registry.platformio.org',
        ];

        $host = strtolower((string) ($parts['host'] ?? ''));

        return strtolower((string) ($parts['scheme'] ?? '')) === 'https'
            && in_array($host, $trustedHosts, true)
            && !isset($parts['user'])
            && !isset($parts['pass'])
            && (!isset($parts['port']) || $parts['port'] === 443);
    }

    private function resolveArchiveExtension(string $url): string
    {
        $path = strtolower((string) parse_url($url, PHP_URL_PATH));

        foreach (['.tar.gz', '.tgz', '.tar', '.zip'] as $extension) {
            if (str_ends_with($path, $extension)) {
                return $extension;
            }
        }

        throw new RuntimeException('The PlatformIO Registry returned an unsupported archive format.',);
    }
}
