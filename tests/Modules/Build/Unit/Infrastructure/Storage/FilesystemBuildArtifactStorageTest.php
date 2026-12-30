<?php

declare(strict_types=1);

namespace App\Tests\Modules\Build\Unit\Infrastructure\Storage;

use App\Modules\Build\Domain\Enum\BuildArtifactType;
use App\Modules\Build\Infrastructure\Storage\FilesystemBuildArtifactStorage;
use PHPUnit\Framework\TestCase;
use Random\RandomException;
use RuntimeException;

final class FilesystemBuildArtifactStorageTest extends TestCase
{
    private string $root;
    private string $source;
    private FilesystemBuildArtifactStorage $storage;

    /**
     * @throws RandomException
     */
    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/omni-build-artifacts-' . bin2hex(random_bytes(6));
        $this->source = sys_get_temp_dir() . '/omni-build-file-' . bin2hex(random_bytes(6)) . '.bin';

        file_put_contents($this->source, 'firmware-binary-content');

        $this->storage = new FilesystemBuildArtifactStorage($this->root);
    }

    protected function tearDown(): void
    {
        @unlink($this->source);
        $this->removeTree($this->root);
    }

    /**
     * @throws RandomException
     */
    public function testItStoresAndVerifiesAnArtifact(): void
    {
        $id = '44444444-4444-4444-8444-444444444444';

        $artifact = $this->storage->store(
            $id,
            $this->source,
            BuildArtifactType::FIRMWARE_BINARY,
        );

        $storedPath = $this->root . '/' . $id . '/' . basename($this->source);

        self::assertFileExists($storedPath);
        self::assertSame(filesize($storedPath), $artifact->sizeBytes);
        self::assertSame(hash_file('sha256', $storedPath), $artifact->sha256);
        self::assertSame($id . '/' . basename($this->source), $artifact->relativePath);
        self::assertSame('firmware-binary-content', $this->storage->read($artifact));
    }

    /**
     * @throws RandomException
     */
    public function testItRejectsAnInvalidBuildJobId(): void
    {
        $this->expectException(RuntimeException::class);

        $this->storage->store(
            '../invalid',
            $this->source,
            BuildArtifactType::FIRMWARE_BINARY,
        );
    }

    /**
     * @throws RandomException
     */
    public function testItRejectsAnUnavailableSourceFile(): void
    {
        $this->expectException(RuntimeException::class);

        $this->storage->store(
            '44444444-4444-4444-8444-444444444444',
            $this->source . '.missing',
            BuildArtifactType::FIRMWARE_BINARY,
        );
    }

    /**
     * @throws RandomException
     */
    public function testItRejectsDuplicateArtifactFileNamesForTheSameBuild(): void
    {
        $id = '44444444-4444-4444-8444-444444444444';

        $this->storage->store(
            $id,
            $this->source,
            BuildArtifactType::FIRMWARE_BINARY,
        );

        $secondDirectory = dirname($this->source) . '/omni-second-' . bin2hex(random_bytes(5));
        mkdir($secondDirectory, 0700, true);

        $second = $secondDirectory . '/' . basename($this->source);
        file_put_contents($second, 'different content');

        try {
            $this->expectException(RuntimeException::class);

            $this->storage->store(
                $id,
                $second,
                BuildArtifactType::FIRMWARE_BINARY,
            );
        } finally {
            @unlink($second);
            @rmdir($secondDirectory);
        }
    }

    public function testItListsEveryPhysicalBinaryFileIncludingUnregisteredFiles(): void
    {
        $id = '44444444-4444-4444-8444-444444444444';

        $artifact = $this->storage->store(
            $id,
            $this->source,
            BuildArtifactType::FIRMWARE_BINARY,
        );

        $unregisteredPath = $this->root
            . '/'
            . $id
            . '/unregistered.bin';

        file_put_contents($unregisteredPath, 'unregistered-binary');

        $files = $this->storage->listBinaryFiles($id);

        self::assertSame(
            [
                $id . '/' . basename($this->source),
                $id . '/unregistered.bin',
            ],
            $files,
        );

        self::assertSame(
            'firmware-binary-content',
            $this->storage->read($artifact),
        );
    }

    public function testItReturnsAnEmptyListForAnUnknownBuild(): void
    {
        self::assertSame(
            [],
            $this->storage->listBinaryFiles(
                '44444444-4444-4444-8444-444444444444',
            ),
        );
    }

    /**
     * @throws RandomException
     */
    public function testItDeletesAllArtifactsForABuild(): void
    {
        $id = '44444444-4444-4444-8444-444444444444';

        $this->storage->store($id, $this->source, BuildArtifactType::FIRMWARE_BINARY);

        $this->storage->deleteForBuild($id);

        self::assertDirectoryDoesNotExist($this->root . '/' . $id);
    }

    public function testDeletingArtifactsForAnUnknownBuildIsSafe(): void
    {
        $this->storage->deleteForBuild(
            '44444444-4444-4444-8444-444444444444',
        );

        self::assertTrue(true);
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
