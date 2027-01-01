<?php

declare(strict_types=1);

namespace App\Tests\Modules\Firmware\Integration\Storage;

use App\Modules\Firmware\Infrastructure\Persistence\Storage\FilesystemFirmwareBinaryArchiveStorage;
use PHPUnit\Framework\TestCase;
use Random\RandomException;
use RuntimeException;
use Symfony\Component\Uid\Uuid;
use ZipArchive;

final class FilesystemFirmwareBinaryArchiveStorageTest extends TestCase
{
    private string $directory;

    private FilesystemFirmwareBinaryArchiveStorage $storage;

    /**
     * @throws RandomException
     */
    protected function setUp(): void
    {
        if (!class_exists(ZipArchive::class)) {
            self::markTestSkipped('PHP ZIP support is required for firmware archive tests.');
        }

        $this->directory = sys_get_temp_dir()
            . DIRECTORY_SEPARATOR
            . 'omni-esp-binary-archive-tests-'
            . bin2hex(random_bytes(8));

        $this->storage = new FilesystemFirmwareBinaryArchiveStorage(
            $this->directory,
        );
    }

    protected function tearDown(): void
    {
        if (is_dir($this->directory)) {
            $this->removeDirectory($this->directory);
        }
    }

    public function testItStoresAndMatchesArtifactsProvidedByAGenerator(): void
    {
        $firmwareId = Uuid::v4()->toRfc4122();
        $buildJobId = Uuid::v4()->toRfc4122();

        $artifacts = [
            $this->artifact(
                $buildJobId,
                'firmware.bin',
                'firmware-binary-content',
                true,
            ),
            $this->artifact(
                $buildJobId,
                'bootloader.bin',
                'bootloader-content',
                false,
            ),
        ];

        $this->storage->store(
            $firmwareId,
            $this->generateEntries($artifacts),
        );

        self::assertTrue($this->storage->hasArchive($firmwareId));

        self::assertSame(
            'firmware-binary-content',
            $this->storage->readLatestBinary($firmwareId),
        );

        $zipPath = $this->storage->getZipFilePath($firmwareId);

        self::assertNotNull($zipPath);
        self::assertFileExists($zipPath);

        self::assertTrue(
            $this->storage->matches(
                $firmwareId,
                $this->generateEntries($artifacts),
            ),
        );

        $zipContents = $this->storage->readZip($firmwareId);

        self::assertNotNull($zipContents);
        self::assertNotSame('', $zipContents);
    }

    public function testItRejectsAnExistingArchiveWhenExpectedArtifactsDiffer(): void
    {
        $firmwareId = Uuid::v4()->toRfc4122();
        $buildJobId = Uuid::v4()->toRfc4122();

        $original = [
            $this->artifact(
                $buildJobId,
                'firmware.bin',
                'original-firmware',
                true,
            ),
        ];

        $different = [
            $this->artifact(
                $buildJobId,
                'firmware.bin',
                'different-firmware',
                true,
            ),
        ];

        $this->storage->store(
            $firmwareId,
            $this->generateEntries($original),
        );

        self::assertFalse(
            $this->storage->matches(
                $firmwareId,
                $this->generateEntries($different),
            ),
        );
    }

    public function testItRejectsAnArchiveWhoseZipFileWasModified(): void
    {
        $firmwareId = Uuid::v4()->toRfc4122();
        $buildJobId = Uuid::v4()->toRfc4122();

        $artifacts = [
            $this->artifact(
                $buildJobId,
                'firmware.bin',
                'firmware-content',
                true,
            ),
        ];

        $this->storage->store(
            $firmwareId,
            $this->generateEntries($artifacts),
        );

        $zipPath = $this->storage->getZipFilePath($firmwareId);

        self::assertNotNull($zipPath);

        file_put_contents($zipPath, 'tampered-data', FILE_APPEND);

        $this->expectException(RuntimeException::class);

        $this->storage->matches(
            $firmwareId,
            $this->generateEntries($artifacts),
        );
    }

    public function testItPublishesAndVerifiesMultipleArchivesWithoutLeavingTemporaryDirectories(): void
    {
        for ($index = 0; $index < 5; ++$index) {
            $firmwareId = Uuid::v4()->toRfc4122();
            $buildJobId = Uuid::v4()->toRfc4122();

            $contents = sprintf(
                'firmware-binary-content-%d',
                $index,
            );

            $artifacts = [
                $this->artifact(
                    $buildJobId,
                    sprintf('firmware-%02d.bin', $index),
                    $contents,
                    true,
                ),
            ];

            $this->storage->store(
                $firmwareId,
                $this->generateEntries($artifacts),
            );

            self::assertTrue(
                $this->storage->hasArchive($firmwareId),
                sprintf('Archive %d must be published.', $index),
            );

            self::assertTrue(
                $this->storage->matches(
                    $firmwareId,
                    $this->generateEntries($artifacts),
                ),
                sprintf('Archive %d must pass integrity verification.', $index),
            );
        }

        foreach (scandir($this->directory) ?: [] as $entry) {
            if (str_starts_with($entry, '.tmp-')) {
                self::fail(
                    sprintf(
                        'Temporary archive directory "%s" was not cleaned up.',
                        $entry,
                    ),
                );
            }
        }
    }

    public function testItRejectsAnArtifactWithAnInvalidChecksum(): void
    {
        $firmwareId = Uuid::v4()->toRfc4122();
        $buildJobId = Uuid::v4()->toRfc4122();

        $artifact = $this->artifact(
            $buildJobId,
            'firmware.bin',
            'firmware-content',
            true,
        );

        $artifact['sha256'] = str_repeat('0', 64);

        $this->expectException(RuntimeException::class);

        $this->storage->store(
            $firmwareId,
            $this->generateEntries([$artifact]),
        );
    }

    public function testItRejectsMoreThanOneThousandBinaryFiles(): void
    {
        $firmwareId = Uuid::v4()->toRfc4122();
        $buildJobId = Uuid::v4()->toRfc4122();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(
            'The firmware archive exceeds the 1,000 binary-file limit.',
        );

        $this->storage->store(
            $firmwareId,
            $this->generateManyEntries($buildJobId, 1001),
        );
    }

    public function testItDoesNotCreateAnArchiveWhenArtifactValidationFails(): void
    {
        $firmwareId = Uuid::v4()->toRfc4122();
        $buildJobId = Uuid::v4()->toRfc4122();

        $artifact = $this->artifact(
            $buildJobId,
            '../firmware.bin',
            'firmware-content',
            true,
        );

        $this->expectException(RuntimeException::class);

        try {
            $this->storage->store(
                $firmwareId,
                $this->generateEntries([$artifact]),
            );
        } finally {
            self::assertFalse($this->storage->hasArchive($firmwareId));
        }
    }

    /**
     * @param list<array{
     *     buildJobId: string,
     *     fileName: string,
     *     contents: string,
     *     sizeBytes: int,
     *     sha256: string,
     *     latestSuccessful: bool
     * }> $artifacts
     */
    private function generateEntries(array $artifacts): iterable
    {
        foreach ($artifacts as $artifact) {
            yield $artifact;
        }
    }

    /**
     * @return \Generator<array{
     *     buildJobId: string,
     *     fileName: string,
     *     contents: string,
     *     sizeBytes: int,
     *     sha256: string,
     *     latestSuccessful: bool
     * }>
     */
    private function generateManyEntries(
        string $buildJobId,
        int $count,
    ): \Generator {
        for ($index = 0; $index < $count; ++$index) {
            $contents = 'binary-' . $index;

            yield $this->artifact(
                $buildJobId,
                sprintf('binary-%04d.bin', $index),
                $contents,
                false,
            );
        }
    }

    /**
     * @return array{
     *     buildJobId: string,
     *     fileName: string,
     *     contents: string,
     *     sizeBytes: int,
     *     sha256: string,
     *     latestSuccessful: bool
     * }
     */
    private function artifact(
        string $buildJobId,
        string $fileName,
        string $contents,
        bool $latestSuccessful,
    ): array {
        return [
            'buildJobId' => $buildJobId,
            'fileName' => $fileName,
            'contents' => $contents,
            'sizeBytes' => strlen($contents),
            'sha256' => hash('sha256', $contents),
            'latestSuccessful' => $latestSuccessful,
        ];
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

    public function testItRejectsConcurrentOperationsForTheSameFirmware(): void
    {
        $firmwareId = Uuid::v4()->toRfc4122();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('already in progress');

        $this->storage->synchronized(
            $firmwareId,
            function () use ($firmwareId): void {
                $this->storage->synchronized(
                    $firmwareId,
                    static fn (): null => null,
                );
            },
        );
    }

    public function testItDoesNotAllowArchiveRemovalToOverlapArchiveCreation(): void
    {
        $firmwareId = Uuid::v4()->toRfc4122();
        $removalStarted = false;

        $this->storage->synchronized(
            $firmwareId,
            function () use ($firmwareId, &$removalStarted): void {
                try {
                    $this->storage->synchronized(
                        $firmwareId,
                        function () use (&$removalStarted): void {
                            $removalStarted = true;
                        },
                    );

                    self::fail(
                        'Archive removal must not enter while archive creation owns the firmware lock.',
                    );
                } catch (RuntimeException $exception) {
                    self::assertStringContainsString(
                        'already in progress',
                        $exception->getMessage(),
                    );
                }
            },
        );

        self::assertFalse($removalStarted);
    }

    public function testItReleasesTheFirmwareLockWhenTheOperationThrows(): void
    {
        $firmwareId = Uuid::v4()->toRfc4122();

        try {
            $this->storage->synchronized(
                $firmwareId,
                static function (): never {
                    throw new RuntimeException('Simulated archive failure.');
                },
            );

            self::fail('The simulated archive operation should throw.');
        } catch (RuntimeException $exception) {
            self::assertSame(
                'Simulated archive failure.',
                $exception->getMessage(),
            );
        }

        $result = $this->storage->synchronized(
            $firmwareId,
            static fn (): string => 'lock-released',
        );

        self::assertSame('lock-released', $result);
    }

    public function testItRejectsASymbolicLinkAsTheFirmwareLockFile(): void
    {
        if (!is_dir($this->directory)) {
            mkdir($this->directory, 0700, true);
        }

        $firmwareId = Uuid::v4()->toRfc4122();

        $lockPath = $this->directory
            . DIRECTORY_SEPARATOR
            . '.firmware-binary-archive-'
            . strtolower($firmwareId)
            . '.lock';

        $targetPath = tempnam(
            sys_get_temp_dir(),
            'omni-esp-archive-lock-target-',
        );

        self::assertNotFalse($targetPath);

        if (!@symlink($targetPath, $lockPath)) {
            unlink($targetPath);

            self::markTestSkipped(
                'The operating system does not permit creating symbolic links.',
            );
        }

        try {
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('symbolic-link');

            $this->storage->synchronized(
                $firmwareId,
                static fn (): null => null,
            );
        } finally {
            if (is_link($lockPath)) {
                unlink($lockPath);
            }

            if (is_file($targetPath)) {
                unlink($targetPath);
            }
        }
    }

    public function testDifferentFirmwareVersionsCanUseIndependentLocks(): void
    {
        $firstFirmwareId = Uuid::v4()->toRfc4122();
        $secondFirmwareId = Uuid::v4()->toRfc4122();

        $result = $this->storage->synchronized(
            $firstFirmwareId,
            fn (): string => $this->storage->synchronized(
                $secondFirmwareId,
                static fn (): string => 'independent-locks',
            ),
        );

        self::assertSame('independent-locks', $result);
    }
}
