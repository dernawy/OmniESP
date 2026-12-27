<?php

declare(strict_types=1);

namespace App\Tests\Modules\Library\Unit\Infrastructure\Archive;

use App\Modules\Library\Infrastructure\Archive\SecureZipLibraryArchiveProcessor;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Uid\Uuid;
use ZipArchive;

final class SecureZipLibraryArchiveProcessorTest extends TestCase
{
    private string $temporaryRoot;

    private string $storageRoot;

    protected function setUp(): void
    {
        if (!class_exists(ZipArchive::class)) {
            self::markTestSkipped('The PHP ZIP extension is unavailable.');
        }

        $this->temporaryRoot = sys_get_temp_dir()
            . DIRECTORY_SEPARATOR
            . 'omni-library-archive-'
            . bin2hex(random_bytes(8));

        $this->storageRoot = $this->temporaryRoot
            . DIRECTORY_SEPARATOR
            . 'storage';

        self::assertTrue(
            mkdir($this->temporaryRoot, 0700, true),
        );
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->temporaryRoot);
    }

    public function testItRemovesOnlyTheRequestedVersionStorage(): void
    {
        $libraryId = Uuid::v4()->toRfc4122();
        $firstVersionId = Uuid::v4()->toRfc4122();
        $secondVersionId = Uuid::v4()->toRfc4122();

        $firstArchive = $this->createArchive('first-version');
        $secondArchive = $this->createArchive('second-version');

        $processor = $this->createProcessor();

        $processor->process(
            $firstArchive,
            $libraryId,
            $firstVersionId,
        );

        $processor->process(
            $secondArchive,
            $libraryId,
            $secondVersionId,
        );

        $firstVersionDirectory = $this->versionDirectory(
            $libraryId,
            $firstVersionId,
        );

        $secondVersionDirectory = $this->versionDirectory(
            $libraryId,
            $secondVersionId,
        );

        self::assertDirectoryExists($firstVersionDirectory);
        self::assertDirectoryExists($secondVersionDirectory);

        $processor->removeVersionStorage(
            $libraryId,
            $firstVersionId,
        );

        self::assertDirectoryDoesNotExist($firstVersionDirectory);

        self::assertDirectoryExists($secondVersionDirectory);

        self::assertFileExists(
            $secondVersionDirectory
            . DIRECTORY_SEPARATOR
            . 'archive.zip',
        );

        self::assertFileExists(
            $secondVersionDirectory
            . DIRECTORY_SEPARATOR
            . 'content'
            . DIRECTORY_SEPARATOR
            . 'library.txt',
        );
    }

    public function testRemovingNonexistentVersionStorageIsIdempotent(): void
    {
        $libraryId = Uuid::v4()->toRfc4122();
        $versionId = Uuid::v4()->toRfc4122();

        $processor = $this->createProcessor();

        $processor->removeVersionStorage(
            $libraryId,
            $versionId,
        );

        $processor->removeVersionStorage(
            $libraryId,
            $versionId,
        );

        self::assertDirectoryDoesNotExist(
            $this->versionDirectory($libraryId, $versionId),
        );
    }

    public function testItRejectsASymlinkedLibraryDirectory(): void
    {
        $libraryId = Uuid::v4()->toRfc4122();
        $versionId = Uuid::v4()->toRfc4122();

        $outsideDirectory = $this->temporaryRoot
            . DIRECTORY_SEPARATOR
            . 'outside';

        self::assertTrue(
            mkdir($outsideDirectory, 0700, true),
        );

        $protectedFile = $outsideDirectory
            . DIRECTORY_SEPARATOR
            . 'protected.txt';

        self::assertNotFalse(
            file_put_contents($protectedFile, 'must remain untouched'),
        );

        $libraryLink = $this->storageRoot
            . DIRECTORY_SEPARATOR
            . $libraryId;

        self::assertTrue(
            mkdir($this->storageRoot, 0700, true),
        );

        if (!@symlink($outsideDirectory, $libraryLink)) {
            self::markTestSkipped(
                'The current operating system does not permit creating symlinks.',
            );
        }

        $processor = $this->createProcessor();

        try {
            $processor->removeVersionStorage(
                $libraryId,
                $versionId,
            );

            self::fail('A symlinked library directory must be rejected.');
        } catch (RuntimeException $exception) {
            self::assertSame(
                'The library storage directory must not be a symbolic link.',
                $exception->getMessage(),
            );
        }

        self::assertFileExists($protectedFile);

        self::assertSame(
            'must remain untouched',
            file_get_contents($protectedFile),
        );
    }

    public function testItRejectsASymlinkedVersionDirectory(): void
    {
        $libraryId = Uuid::v4()->toRfc4122();
        $versionId = Uuid::v4()->toRfc4122();

        $libraryDirectory = $this->storageRoot
            . DIRECTORY_SEPARATOR
            . $libraryId;

        $outsideDirectory = $this->temporaryRoot
            . DIRECTORY_SEPARATOR
            . 'outside-version';

        self::assertTrue(
            mkdir($libraryDirectory, 0700, true),
        );

        self::assertTrue(
            mkdir($outsideDirectory, 0700, true),
        );

        $protectedFile = $outsideDirectory
            . DIRECTORY_SEPARATOR
            . 'protected.txt';

        self::assertNotFalse(
            file_put_contents($protectedFile, 'must remain untouched'),
        );

        $versionLink = $libraryDirectory
            . DIRECTORY_SEPARATOR
            . $versionId;

        if (!@symlink($outsideDirectory, $versionLink)) {
            self::markTestSkipped(
                'The current operating system does not permit creating symlinks.',
            );
        }

        $processor = $this->createProcessor();

        try {
            $processor->removeVersionStorage(
                $libraryId,
                $versionId,
            );

            self::fail('A symlinked version directory must be rejected.');
        } catch (RuntimeException $exception) {
            self::assertSame(
                'The library version storage must not be a symbolic link.',
                $exception->getMessage(),
            );
        }

        self::assertFileExists($protectedFile);

        self::assertSame(
            'must remain untouched',
            file_get_contents($protectedFile),
        );
    }

    public function testItRejectsInvalidIdentifiers(): void
    {
        $processor = $this->createProcessor();

        $this->expectException(\InvalidArgumentException::class);

        $processor->removeVersionStorage(
            'invalid-library-id',
            Uuid::v4()->toRfc4122(),
        );
    }

    private function createProcessor(): SecureZipLibraryArchiveProcessor
    {
        return new SecureZipLibraryArchiveProcessor(
            storageRoot: $this->storageRoot,
        );
    }

    private function createArchive(string $content): string
    {
        $archivePath = $this->temporaryRoot
            . DIRECTORY_SEPARATOR
            . 'upload-'
            . bin2hex(random_bytes(8))
            . '.zip';

        $archive = new ZipArchive();

        $result = $archive->open(
            $archivePath,
            ZipArchive::CREATE | ZipArchive::OVERWRITE,
        );

        self::assertTrue(
            $result,
            'Unable to create the ZIP test archive.',
        );

        self::assertTrue(
            $archive->addFromString('library.txt', $content),
        );

        self::assertTrue($archive->close());

        return $archivePath;
    }

    private function versionDirectory(
        string $libraryId,
        string $versionId,
    ): string {
        return $this->storageRoot
            . DIRECTORY_SEPARATOR
            . $libraryId
            . DIRECTORY_SEPARATOR
            . $versionId;
    }

    private function removeDirectory(string $directory): void
    {
        if (is_link($directory)) {
            @unlink($directory);

            return;
        }

        if (!is_dir($directory)) {
            return;
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(
                $directory,
                \FilesystemIterator::SKIP_DOTS,
            ),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($iterator as $item) {
            $path = $item->getPathname();

            if ($item->isLink() || $item->isFile()) {
                @unlink($path);
            } elseif ($item->isDir()) {
                @rmdir($path);
            }
        }

        @rmdir($directory);
    }
}
