<?php

declare(strict_types=1);

namespace App\Tests\Modules\Library\Unit\Infrastructure\Integration\Firmware;

use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationSnapshot;
use App\Modules\Library\Infrastructure\Integration\Firmware\FirmwareLibrarySourceProvider;
use PHPUnit\Framework\TestCase;
use Random\RandomException;
use Symfony\Component\Uid\Uuid;
use ZipArchive;

final class FirmwareLibrarySourceProviderTest extends TestCase
{
    private string $storageRoot;

    /**
     * @throws RandomException
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->storageRoot = sys_get_temp_dir()
            . DIRECTORY_SEPARATOR
            . 'omni-library-provider-'
            . bin2hex(random_bytes(8));

        self::assertTrue(mkdir($this->storageRoot, 0770, true));
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->storageRoot);

        parent::tearDown();
    }

    public function testItReturnsNoFilesWhenNoLibrariesAreSelected(): void
    {
        $snapshot = new FirmwareGenerationSnapshot([
            'project_id' => Uuid::v4()->toRfc4122(),
            'libraries' => [],
        ]);

        $provider = new FirmwareLibrarySourceProvider($this->storageRoot);

        self::assertSame([], iterator_to_array($provider->provide($snapshot)));
    }

    public function testItProvidesVerifiedLibraryFilesInTheGeneratedProjectLibraryDirectory(): void
    {
        $libraryId = Uuid::v4()->toRfc4122();
        $versionId = Uuid::v4()->toRfc4122();

        $libraryDirectory = $this->createLibraryDirectory(
            $libraryId,
            $versionId,
        );

        $files = [
            'library.json' => '{"name":"ExampleLibrary","version":"1.0.0"}',
            'src/example.hpp' => '#pragma once' . "\n",
            'src/example.cpp' => "void example() {}\n",
        ];

        $archivePath = $libraryDirectory . DIRECTORY_SEPARATOR . 'archive.zip';

        $this->createArchive($archivePath, $files);

        $contentDirectory = $libraryDirectory . DIRECTORY_SEPARATOR . 'content';

        $this->writeExtractedFiles($contentDirectory, $files);

        $archiveChecksum = hash_file('sha256', $archivePath);

        self::assertIsString($archiveChecksum);

        $snapshot = $this->createSnapshot(
            $libraryId,
            $versionId,
            $archiveChecksum,
            $files,
        );

        $provider = new FirmwareLibrarySourceProvider($this->storageRoot);

        $generatedFiles = iterator_to_array($provider->provide($snapshot));

        self::assertCount(3, $generatedFiles);

        $generatedByPath = [];

        foreach ($generatedFiles as $generatedFile) {
            $generatedByPath[$generatedFile->getPath()] = $generatedFile->getContent();
        }

        $prefix = 'lib/omni-user-' . $libraryId . '/';

        self::assertArrayHasKey($prefix . 'library.json', $generatedByPath);
        self::assertArrayHasKey($prefix . 'src/example.hpp', $generatedByPath);
        self::assertArrayHasKey($prefix . 'src/example.cpp', $generatedByPath);

        self::assertSame(
            $files['library.json'],
            $generatedByPath[$prefix . 'library.json'],
        );

        self::assertSame(
            $files['src/example.hpp'],
            $generatedByPath[$prefix . 'src/example.hpp'],
        );

        self::assertSame(
            $files['src/example.cpp'],
            $generatedByPath[$prefix . 'src/example.cpp'],
        );
    }

    public function testItReadsNestedStorageFilesUsingTheirOriginalPathAndGeneratesNormalizedPaths(): void
    {
        $libraryId = Uuid::v4()->toRfc4122();
        $versionId = Uuid::v4()->toRfc4122();

        $libraryDirectory = $this->createLibraryDirectory(
            $libraryId,
            $versionId,
        );

        $files = [
            'ESP32-audioI2S/src/Audio.h' =>
                "#pragma once\n// selected library header\n",

            'ESP32-audioI2S/src/Audio.cpp' =>
                "// selected library implementation\n",

            'ESP32-audioI2S/library.properties' =>
                "name=ESP32-audioI2S\n",
        ];

        $archivePath = $libraryDirectory
            . DIRECTORY_SEPARATOR
            . 'archive.zip';

        $this->createArchive($archivePath, $files);

        $this->writeExtractedFiles(
            $libraryDirectory . DIRECTORY_SEPARATOR . 'content',
            $files,
        );

        $archiveChecksum = hash_file('sha256', $archivePath);

        self::assertIsString($archiveChecksum);

        $manifest = [];

        foreach ($files as $storagePath => $contents) {
            $normalizedPath = substr(
                $storagePath,
                strlen('ESP32-audioI2S/'),
            );

            $manifest[] = [
                'path' => $normalizedPath,
                'storage_path' => $storagePath,
                'size' => strlen($contents),
                'sha256' => hash('sha256', $contents),
            ];
        }

        $snapshot = new FirmwareGenerationSnapshot([
            'project_id' => Uuid::v4()->toRfc4122(),
            'libraries' => [[
                'library_id' => $libraryId,
                'library_name' => 'ESP32-audioI2S',
                'version_id' => $versionId,
                'version' => '2.3.0',
                'archive_storage_key' =>
                    $libraryId . '/' . $versionId . '/archive.zip',
                'archive_sha256' => $archiveChecksum,
                'files' => $manifest,
            ]],
        ]);

        $provider = new FirmwareLibrarySourceProvider(
            $this->storageRoot,
        );

        $generatedFiles = iterator_to_array(
            $provider->provide($snapshot),
        );

        self::assertCount(3, $generatedFiles);

        $generatedByPath = [];

        foreach ($generatedFiles as $generatedFile) {
            $generatedByPath[$generatedFile->getPath()] =
                $generatedFile->getContent();
        }

        $prefix = 'lib/omni-user-' . $libraryId . '/';

        self::assertArrayHasKey(
            $prefix . 'src/Audio.h',
            $generatedByPath,
        );

        self::assertArrayHasKey(
            $prefix . 'src/Audio.cpp',
            $generatedByPath,
        );

        self::assertArrayHasKey(
            $prefix . 'library.properties',
            $generatedByPath,
        );

        self::assertSame(
            $files['ESP32-audioI2S/src/Audio.h'],
            $generatedByPath[$prefix . 'src/Audio.h'],
        );

        self::assertSame(
            $files['ESP32-audioI2S/src/Audio.cpp'],
            $generatedByPath[$prefix . 'src/Audio.cpp'],
        );

        self::assertArrayNotHasKey(
            $prefix . 'ESP32-audioI2S/src/Audio.h',
            $generatedByPath,
        );
    }

    public function testItPreservesBinaryLibraryFileContents(): void
    {
        $libraryId = Uuid::v4()->toRfc4122();
        $versionId = Uuid::v4()->toRfc4122();

        $libraryDirectory = $this->createLibraryDirectory(
            $libraryId,
            $versionId,
        );

        $binaryContents = "\x00\x01\x02\xFF\xFE\x00";

        $files = [
            'library.json' => '{"name":"BinaryLibrary"}',
            'src/data.bin' => $binaryContents,
        ];

        $archivePath = $libraryDirectory . DIRECTORY_SEPARATOR . 'archive.zip';

        $this->createArchive($archivePath, $files);

        $this->writeExtractedFiles(
            $libraryDirectory . DIRECTORY_SEPARATOR . 'content',
            $files,
        );

        $checksum = hash_file('sha256', $archivePath);

        self::assertIsString($checksum);

        $snapshot = $this->createSnapshot(
            $libraryId,
            $versionId,
            $checksum,
            $files,
        );

        $provider = new FirmwareLibrarySourceProvider($this->storageRoot);

        $generatedFiles = iterator_to_array($provider->provide($snapshot));

        $binaryFile = null;

        foreach ($generatedFiles as $generatedFile) {
            if (str_ends_with($generatedFile->getPath(), '/src/data.bin')) {
                $binaryFile = $generatedFile;
                break;
            }
        }

        self::assertNotNull($binaryFile);
        self::assertSame($binaryContents, $binaryFile->getContent());
    }

    public function testItRejectsAnArchiveThatChangedAfterSnapshotCreation(): void
    {
        $libraryId = Uuid::v4()->toRfc4122();
        $versionId = Uuid::v4()->toRfc4122();

        $libraryDirectory = $this->createLibraryDirectory(
            $libraryId,
            $versionId,
        );

        $files = [
            'library.json' => '{"name":"ExampleLibrary"}',
            'src/example.hpp' => '#pragma once',
        ];

        $archivePath = $libraryDirectory . DIRECTORY_SEPARATOR . 'archive.zip';

        $this->createArchive($archivePath, $files);

        $this->writeExtractedFiles(
            $libraryDirectory . DIRECTORY_SEPARATOR . 'content',
            $files,
        );

        $snapshotChecksum = hash_file('sha256', $archivePath);

        self::assertIsString($snapshotChecksum);

        file_put_contents($archivePath, 'modified archive');

        $snapshot = $this->createSnapshot(
            $libraryId,
            $versionId,
            $snapshotChecksum,
            $files,
        );

        $provider = new FirmwareLibrarySourceProvider($this->storageRoot);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage(
            'A selected library archive changed after the firmware snapshot was created.',
        );

        iterator_to_array($provider->provide($snapshot));
    }

    public function testItRejectsAChangedExtractedFile(): void
    {
        $libraryId = Uuid::v4()->toRfc4122();
        $versionId = Uuid::v4()->toRfc4122();

        $libraryDirectory = $this->createLibraryDirectory(
            $libraryId,
            $versionId,
        );

        $files = [
            'library.json' => '{"name":"ExampleLibrary"}',
            'src/example.hpp' => '#pragma once',
        ];

        $archivePath = $libraryDirectory . DIRECTORY_SEPARATOR . 'archive.zip';

        $this->createArchive($archivePath, $files);

        $this->writeExtractedFiles(
            $libraryDirectory . DIRECTORY_SEPARATOR . 'content',
            $files,
        );

        $checksum = hash_file('sha256', $archivePath);

        self::assertIsString($checksum);

        file_put_contents(
            $libraryDirectory . DIRECTORY_SEPARATOR . 'content'
            . DIRECTORY_SEPARATOR . 'src'
            . DIRECTORY_SEPARATOR . 'example.hpp',
            'changed content',
        );

        $snapshot = $this->createSnapshot(
            $libraryId,
            $versionId,
            $checksum,
            $files,
        );

        $provider = new FirmwareLibrarySourceProvider($this->storageRoot);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage(
            'Selected library file "src/example.hpp" changed size after the snapshot was created.',
        );

        iterator_to_array($provider->provide($snapshot));
    }

    public function testItRejectsUnsafeRelativePaths(): void
    {
        $libraryId = Uuid::v4()->toRfc4122();
        $versionId = Uuid::v4()->toRfc4122();

        $libraryDirectory = $this->createLibraryDirectory(
            $libraryId,
            $versionId,
        );

        $files = [
            'library.json' => '{"name":"ExampleLibrary"}',
            'src/example.hpp' => '#pragma once',
        ];

        $archivePath = $libraryDirectory . DIRECTORY_SEPARATOR . 'archive.zip';

        $this->createArchive($archivePath, $files);

        $this->writeExtractedFiles(
            $libraryDirectory . DIRECTORY_SEPARATOR . 'content',
            $files,
        );

        $checksum = hash_file('sha256', $archivePath);

        self::assertIsString($checksum);

        $snapshot = new FirmwareGenerationSnapshot([
            'libraries' => [[
                'library_id' => $libraryId,
                'version_id' => $versionId,
                'archive_storage_key' => $libraryId . '/' . $versionId . '/archive.zip',
                'archive_sha256' => $checksum,
                'files' => [[
                    'path' => '../outside.php',
                    'size' => 10,
                    'sha256' => hash('sha256', '0123456789'),
                ]],
            ]],
        ]);

        $provider = new FirmwareLibrarySourceProvider($this->storageRoot);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('A selected library contains an unsafe path segment.');

        iterator_to_array($provider->provide($snapshot));
    }

    public function testItRejectsAnInvalidLibraryStorageReference(): void
    {
        $libraryId = Uuid::v4()->toRfc4122();
        $versionId = Uuid::v4()->toRfc4122();

        $snapshot = new FirmwareGenerationSnapshot([
            'libraries' => [[
                'library_id' => $libraryId,
                'version_id' => $versionId,
                'archive_storage_key' => 'different/location.zip',
                'archive_sha256' => str_repeat('a', 64),
                'files' => [],
            ]],
        ]);

        $provider = new FirmwareLibrarySourceProvider($this->storageRoot);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('The selected library archive reference is invalid.');

        iterator_to_array($provider->provide($snapshot));
    }

    private function createSnapshot(
        string $libraryId,
        string $versionId,
        string $archiveChecksum,
        array $files,
    ): FirmwareGenerationSnapshot {
        $manifest = [];

        foreach ($files as $path => $contents) {
            $manifest[] = [
                'path' => $path,
                'size' => strlen($contents),
                'sha256' => hash('sha256', $contents),
            ];
        }

        return new FirmwareGenerationSnapshot([
            'project_id' => Uuid::v4()->toRfc4122(),
            'libraries' => [[
                'library_id' => $libraryId,
                'library_name' => 'ExampleLibrary',
                'version_id' => $versionId,
                'version' => '1.0.0',
                'archive_storage_key' => $libraryId . '/' . $versionId . '/archive.zip',
                'archive_sha256' => $archiveChecksum,
                'files' => $manifest,
            ]],
        ]);
    }

    private function createLibraryDirectory(
        string $libraryId,
        string $versionId,
    ): string {
        $directory = $this->storageRoot
            . DIRECTORY_SEPARATOR
            . $libraryId
            . DIRECTORY_SEPARATOR
            . $versionId;

        self::assertTrue(mkdir($directory, 0770, true));

        return $directory;
    }

    private function createArchive(string $archivePath, array $files): void
    {
        $zip = new ZipArchive();

        self::assertSame(
            true,
            $zip->open($archivePath, ZipArchive::CREATE | ZipArchive::OVERWRITE),
        );

        foreach ($files as $path => $contents) {
            self::assertTrue($zip->addFromString($path, $contents));
        }

        self::assertTrue($zip->close());
    }

    private function writeExtractedFiles(string $root, array $files): void
    {
        foreach ($files as $path => $contents) {
            $target = $root . DIRECTORY_SEPARATOR
                . str_replace('/', DIRECTORY_SEPARATOR, $path);

            $directory = dirname($target);

            if (!is_dir($directory)) {
                self::assertTrue(mkdir($directory, 0770, true));
            }

            self::assertNotFalse(file_put_contents($target, $contents));
        }
    }

    private function removeDirectory(string $directory): void
    {
        if (!is_dir($directory) || is_link($directory)) {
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
            if ($item->isDir() && !$item->isLink()) {
                rmdir($item->getPathname());
            } else {
                unlink($item->getPathname());
            }
        }

        rmdir($directory);
    }
}
