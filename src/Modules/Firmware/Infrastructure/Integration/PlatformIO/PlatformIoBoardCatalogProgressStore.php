<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Infrastructure\Integration\PlatformIO;

use Psr\Cache\InvalidArgumentException;
use RuntimeException;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

final readonly class PlatformIoBoardCatalogProgressStore
{
    private const CACHE_PREFIX = 'platformio_board_catalog_progress_';

    private const TTL_SECONDS = 4800;

    private const PROGRESS_ID_PATTERN = '/^[a-f0-9]{32}$/D';

    private const ALLOWED_STAGES = [
        'starting',
        'checking',
        'downloading',
        'downloaded',
        'retrieving',
        'cached',
        'cached_retrieval',
        'success',
        'error',
    ];

    public function __construct(
        private CacheInterface $cache,
    ) {
    }

    /**
     * @throws InvalidArgumentException
     */
    public function start(
        string $progressId,
        string $projectId,
        string $platformVersion,
    ): void {
        $this->assertValidProgressId($progressId);

        $this->write($progressId, [
            'projectId' => $projectId,
            'platformVersion' => $platformVersion,
            'stage' => 'starting',
            'terminal' => false,
            'updatedAt' => time(),
        ]);
    }

    /**
     * @throws InvalidArgumentException
     */
    public function setStage(
        string $progressId,
        string $stage,
    ): void {
        $this->assertValidProgressId($progressId);

        if (!in_array($stage, self::ALLOWED_STAGES, true)) {
            throw new RuntimeException(
                'The PlatformIO catalog progress stage is invalid.',
            );
        }

        $state = $this->read($progressId);

        if (!is_array($state)) {
            return;
        }

        if (($state['terminal'] ?? false) === true) {
            return;
        }

        $state['stage'] = $stage;
        $state['terminal'] = in_array(
            $stage,
            ['success', 'error'],
            true,
        );
        $state['updatedAt'] = time();

        $this->write($progressId, $state);
    }

    /**
     * @return array{
     *     platformVersion: string,
     *     stage: string,
     *     terminal: bool
     * }|null
     */
    public function findForProject(
        string $progressId,
        string $projectId,
    ): ?array {
        if (
            preg_match(self::PROGRESS_ID_PATTERN, $progressId) !== 1
        ) {
            return null;
        }

        $state = $this->read($progressId);

        if (
            !is_array($state)
            || !isset($state['projectId'])
            || !is_string($state['projectId'])
            || !hash_equals($state['projectId'], $projectId)
            || !isset($state['platformVersion'])
            || !is_string($state['platformVersion'])
            || !isset($state['stage'])
            || !is_string($state['stage'])
            || !in_array($state['stage'], self::ALLOWED_STAGES, true)
        ) {
            return null;
        }

        return [
            'platformVersion' => $state['platformVersion'],
            'stage' => $state['stage'],
            'terminal' => ($state['terminal'] ?? false) === true,
        ];
    }

    /**
     * @param array<string, mixed> $state
     * @throws InvalidArgumentException
     */
    private function write(
        string $progressId,
        array $state,
    ): void {
        $key = $this->getCacheKey($progressId);

        $this->cache->delete($key);

        $this->cache->get(
            $key,
            static function (ItemInterface $item) use ($state): array {
                $item->expiresAfter(self::TTL_SECONDS);

                return $state;
            },
        );
    }

    /**
     * @return array<string, mixed>|null
     * @throws InvalidArgumentException
     */
    private function read(string $progressId): ?array
    {
        $value = $this->cache->get(
            $this->getCacheKey($progressId),
            static fn (): null => null,
        );

        return is_array($value) ? $value : null;
    }

    private function getCacheKey(string $progressId): string
    {
        return self::CACHE_PREFIX . hash('sha256', $progressId);
    }

    private function assertValidProgressId(string $progressId): void
    {
        if (
            preg_match(self::PROGRESS_ID_PATTERN, $progressId) !== 1
        ) {
            throw new RuntimeException(
                'The PlatformIO catalog progress identifier is invalid.',
            );
        }
    }
}
