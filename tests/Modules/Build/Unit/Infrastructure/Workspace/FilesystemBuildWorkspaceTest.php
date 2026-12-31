<?php

declare(strict_types=1);

namespace App\Tests\Modules\Build\Unit\Infrastructure\Workspace;

use App\Modules\Build\Infrastructure\Workspace\FilesystemBuildWorkspace;
use PHPUnit\Framework\TestCase;
use Random\RandomException;
use RuntimeException;

final class FilesystemBuildWorkspaceTest extends TestCase
{
    private string $root;
    private string $source;
    private FilesystemBuildWorkspace $workspace;

    /**
     * @throws RandomException
     */
    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/omni-build-workspace-' . bin2hex(random_bytes(6));
        $this->source = sys_get_temp_dir() . '/omni-build-source-' . bin2hex(random_bytes(6));

        mkdir($this->source, 0700, true);
        mkdir($this->source . '/src', 0700);

        file_put_contents($this->source . '/platformio.ini', "[env:esp32dev]\n" . "board = esp32dev\n" . "board_build.partitions = omni-partitions.csv\n",);

        file_put_contents($this->source . '/omni-partitions.csv', "nvs,data,nvs,0x9000,0x5000,\n" . "app0,app,factory,0x10000,0x300000,\n",);
        file_put_contents($this->source . '/src/main.cpp', 'void setup() {}');
        mkdir($this->source . '/.pio', 0700);
        file_put_contents($this->source . '/.pio/old-build.bin', 'old');

        $this->workspace = new FilesystemBuildWorkspace($this->root);
    }

    protected function tearDown(): void
    {
        $this->removeTree($this->root);
        $this->removeTree($this->source);
    }

    public function testItCreatesAnIsolatedCopyPreservingPartitionCsvBesidePlatformIoConfiguration(): void
    {
        $id = '33333333-3333-4333-8333-333333333333';

        $directory = $this->workspace->create($id, $this->source);

        self::assertFileExists($directory . '/platformio.ini');
        self::assertFileExists($directory . '/omni-partitions.csv');
        self::assertFileExists($directory . '/src/main.cpp');

        self::assertSame(
            file_get_contents($this->source . '/platformio.ini'),
            file_get_contents($directory . '/platformio.ini'),
        );

        self::assertSame(
            file_get_contents($this->source . '/omni-partitions.csv'),
            file_get_contents($directory . '/omni-partitions.csv'),
        );

        self::assertSame(
            dirname($directory . '/platformio.ini'),
            dirname($directory . '/omni-partitions.csv'),
        );

        self::assertDirectoryDoesNotExist($directory . '/.pio');
        self::assertNotSame(realpath($this->source), realpath($directory));

        $this->workspace->cleanup($directory);

        self::assertDirectoryDoesNotExist($directory);
    }

    public function testItRejectsAnInvalidBuildJobId(): void
    {
        $this->expectException(RuntimeException::class);

        $this->workspace->create('../invalid', $this->source);
    }

    public function testItRejectsAnUnavailableSourceDirectory(): void
    {
        $this->expectException(RuntimeException::class);

        $this->workspace->create(
            '33333333-3333-4333-8333-333333333333',
            $this->source . '/missing',
        );
    }

    /**
     * @throws RandomException
     */
    public function testItRejectsCleanupOutsideItsWorkspaceRoot(): void
    {
        $outside = sys_get_temp_dir() . '/omni-outside-' . bin2hex(random_bytes(5));

        mkdir($this->root, 0700, true);
        mkdir($outside, 0700, true);

        try {
            $this->expectException(RuntimeException::class);

            $this->workspace->cleanup($outside);
        } finally {
            $this->removeTree($outside);
        }
    }

    public function testItRejectsSymbolicLinksInTheSourceTree(): void
    {
        if (!function_exists('symlink')) {
            self::markTestSkipped('Symbolic links are not supported.');
        }

        $external = $this->source . '-external';
        mkdir($external);
        file_put_contents($external . '/secret.txt', 'secret');

        try {
            if (!@symlink($external . '/secret.txt', $this->source . '/linked.txt')) {
                self::markTestSkipped('Unable to create a symbolic link on this system.');
            }

            $this->expectException(RuntimeException::class);

            $this->workspace->create(
                '33333333-3333-4333-8333-333333333333',
                $this->source,
            );
        } finally {
            @unlink($this->source . '/linked.txt');
            $this->removeTree($external);
        }
    }

    private function removeTree(string $path): void
    {
        if (!file_exists($path) && !is_link($path)) {
            return;
        }

        if (is_link($path) || is_file($path)) {
            @unlink($path);
            return;
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($iterator as $item) {
            $item->isDir() && !$item->isLink()
                ? @rmdir($item->getPathname())
                : @unlink($item->getPathname());
        }

        @rmdir($path);
    }
}
