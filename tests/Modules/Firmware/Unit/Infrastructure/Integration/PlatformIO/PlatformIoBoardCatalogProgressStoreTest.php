<?php

declare(strict_types=1);

namespace App\Tests\Modules\Firmware\Unit\Infrastructure\Integration\PlatformIO;

use App\Modules\Firmware\Infrastructure\Integration\PlatformIO\PlatformIoBoardCatalogProgressStore;
use PHPUnit\Framework\TestCase;
use Psr\Cache\InvalidArgumentException;
use RuntimeException;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

final class PlatformIoBoardCatalogProgressStoreTest extends TestCase
{
    /**
     * @throws InvalidArgumentException
     */
    public function testItStoresAndRetrievesProgressForItsProject(): void
    {
        $store = new PlatformIoBoardCatalogProgressStore(
            new ArrayAdapter(),
        );

        $progressId = str_repeat('a', 32);

        $store->start(
            $progressId,
            'project-1',
            '7.1.2',
        );

        $store->setStage($progressId, 'checking');
        $store->setStage($progressId, 'downloading');

        self::assertSame(
            [
                'platformVersion' => '7.1.2',
                'stage' => 'downloading',
                'terminal' => false,
            ],
            $store->findForProject($progressId, 'project-1'),
        );
    }

    /**
     * @throws InvalidArgumentException
     */
    public function testItDoesNotExposeProgressToAnotherProject(): void
    {
        $store = new PlatformIoBoardCatalogProgressStore(
            new ArrayAdapter(),
        );

        $progressId = str_repeat('b', 32);

        $store->start(
            $progressId,
            'project-1',
            '7.1.2',
        );

        self::assertNull(
            $store->findForProject($progressId, 'project-2'),
        );
    }

    /**
     * @throws InvalidArgumentException
     */
    public function testTerminalProgressCannotBeChanged(): void
    {
        $store = new PlatformIoBoardCatalogProgressStore(
            new ArrayAdapter(),
        );

        $progressId = str_repeat('c', 32);

        $store->start(
            $progressId,
            'project-1',
            '7.1.2',
        );

        $store->setStage($progressId, 'success');
        $store->setStage($progressId, 'error');

        self::assertSame(
            [
                'platformVersion' => '7.1.2',
                'stage' => 'success',
                'terminal' => true,
            ],
            $store->findForProject($progressId, 'project-1'),
        );
    }

    /**
     * @throws InvalidArgumentException
     */
    public function testItRejectsAnInvalidProgressStage(): void
    {
        $store = new PlatformIoBoardCatalogProgressStore(
            new ArrayAdapter(),
        );

        $progressId = str_repeat('d', 32);

        $store->start(
            $progressId,
            'project-1',
            '7.1.2',
        );

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(
            'progress stage is invalid',
        );

        $store->setStage($progressId, 'unknown');
    }

    /**
     * @throws InvalidArgumentException
     */
    public function testItRejectsAnInvalidProgressIdentifier(): void
    {
        $store = new PlatformIoBoardCatalogProgressStore(
            new ArrayAdapter(),
        );

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(
            'progress identifier is invalid',
        );

        $store->start(
            'invalid-token',
            'project-1',
            '7.1.2',
        );
    }
}
