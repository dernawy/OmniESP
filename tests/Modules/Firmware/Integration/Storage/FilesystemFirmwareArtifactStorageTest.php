<?php

declare(strict_types=1);

namespace App\Tests\Modules\Firmware\Integration\Storage;

use App\Modules\Firmware\Domain\ValueObject\FirmwareSourceFile;
use App\Modules\Firmware\Infrastructure\Persistence\Storage\FilesystemFirmwareArtifactStorage;
use PHPUnit\Framework\TestCase;
use Random\RandomException;
use Symfony\Component\Uid\Uuid;

final class FilesystemFirmwareArtifactStorageTest extends TestCase
{
    private string $directory;

    private FilesystemFirmwareArtifactStorage $storage;

    /**
     * @throws RandomException
     */
    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir()
            . DIRECTORY_SEPARATOR
            . 'omni-esp-firmware-tests-'
            . bin2hex(random_bytes(8));

        $this->storage = new FilesystemFirmwareArtifactStorage($this->directory);
    }

    protected function tearDown(): void
    {
        if (is_dir($this->directory)) {
            $this->removeDirectory($this->directory);
        }
    }

    public function testItStoresAndReadsAnArtifact(): void
    {
        $firmwareId = Uuid::v4()->toRfc4122();
        $attemptId = Uuid::v4()->toRfc4122();
        $file = new FirmwareSourceFile('src/main.cpp', 'void setup() {}');

        $this->storage->store($firmwareId, $attemptId, $file);

        self::assertTrue(
            $this->storage->exists($firmwareId, $attemptId, 'src/main.cpp'),
        );

        self::assertSame(
            'void setup() {}',
            $this->storage->read($firmwareId, $attemptId, 'src/main.cpp'),
        );
    }

    public function testItStoresAndListsPartitionCsvBesidePlatformIoConfiguration(): void
    {
        $firmwareId = Uuid::v4()->toRfc4122();
        $attemptId = Uuid::v4()->toRfc4122();

        $platformIo = "[env:esp32]\n"
            . "board = esp32dev\n"
            . "board_build.partitions = omni-partitions.csv\n";

        $partitionCsv = "nvs,data,nvs,0x9000,0x5000,\n"
            . "app0,app,factory,0x10000,0x300000,\n";

        $this->storage->store(
            $firmwareId,
            $attemptId,
            new FirmwareSourceFile('platformio.ini', $platformIo),
        );

        $this->storage->store(
            $firmwareId,
            $attemptId,
            new FirmwareSourceFile('omni-partitions.csv', $partitionCsv),
        );

        $files = $this->storage->listFiles($firmwareId, $attemptId);

        $filesByPath = [];

        foreach ($files as $file) {
            $filesByPath[$file->getPath()] = $file->getContent();
        }

        self::assertArrayHasKey('platformio.ini', $filesByPath);
        self::assertArrayHasKey('omni-partitions.csv', $filesByPath);

        self::assertSame($platformIo, $filesByPath['platformio.ini']);
        self::assertSame($partitionCsv, $filesByPath['omni-partitions.csv']);
    }

    public function testItReturnsNullForAMissingFile(): void
    {
        self::assertNull(
            $this->storage->read(
                Uuid::v4()->toRfc4122(),
                Uuid::v4()->toRfc4122(),
                'missing.cpp',
            ),
        );
    }

    public function testItDeletesAllAttemptsForOneFirmware(): void
    {
        $firmwareId = Uuid::v4()->toRfc4122();
        $attemptId = Uuid::v4()->toRfc4122();
        $this->storage->store($firmwareId, $attemptId, new FirmwareSourceFile('src/main.cpp', 'void setup() {}'));
        $this->storage->deleteForFirmware($firmwareId);
        self::assertFalse(is_dir($this->directory . DIRECTORY_SEPARATOR . $firmwareId));
    }

    public function testItDoesNotOverwriteAnExistingArtifact(): void
    {
        $firmwareId = Uuid::v4()->toRfc4122();
        $attemptId = Uuid::v4()->toRfc4122();

        $this->storage->store(
            $firmwareId,
            $attemptId,
            new FirmwareSourceFile('main.cpp', 'first'),
        );

        $this->expectException(\RuntimeException::class);

        $this->storage->store(
            $firmwareId,
            $attemptId,
            new FirmwareSourceFile('main.cpp', 'second'),
        );
    }

    public function testItRejectsInvalidIdentifiers(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->storage->read('not-a-uuid', Uuid::v4()->toRfc4122(), 'main.cpp');
    }

    public function testItDeletesOnlyTheSpecifiedAttempt(): void
    {
        $firmwareId = Uuid::v4()->toRfc4122();
        $firstAttempt = Uuid::v4()->toRfc4122();
        $secondAttempt = Uuid::v4()->toRfc4122();

        $this->storage->store(
            $firmwareId,
            $firstAttempt,
            new FirmwareSourceFile('main.cpp', 'first'),
        );

        $this->storage->store(
            $firmwareId,
            $secondAttempt,
            new FirmwareSourceFile('main.cpp', 'second'),
        );

        $this->storage->delete($firmwareId, $firstAttempt);

        self::assertFalse(
            $this->storage->exists($firmwareId, $firstAttempt, 'main.cpp'),
        );

        self::assertSame(
            'second',
            $this->storage->read($firmwareId, $secondAttempt, 'main.cpp'),
        );
    }

    public function testItAcquiresAndReleasesAWorkerLock(): void
    {
        $firmwareId = Uuid::v4()->toRfc4122();
        $attemptId = Uuid::v4()->toRfc4122();

        self::assertTrue($this->storage->acquireWorkerLock($firmwareId, $attemptId));

        // The same storage instance already owns this lock.
        self::assertTrue($this->storage->acquireWorkerLock($firmwareId, $attemptId));

        $this->storage->releaseWorkerLock($firmwareId, $attemptId);

        self::assertTrue($this->storage->acquireWorkerLock($firmwareId, $attemptId));

        $this->storage->releaseWorkerLock($firmwareId, $attemptId);
    }

    private function removeDirectory(string $directory): void
    {
        foreach (scandir($directory) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $path = $directory . DIRECTORY_SEPARATOR . $entry;

            if (is_link($path) || is_file($path)) {
                unlink($path);
            } elseif (is_dir($path)) {
                $this->removeDirectory($path);
            }
        }

        rmdir($directory);
    }
}
