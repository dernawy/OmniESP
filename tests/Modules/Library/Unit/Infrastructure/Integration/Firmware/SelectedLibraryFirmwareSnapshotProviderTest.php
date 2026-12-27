<?php

declare(strict_types=1);

namespace App\Tests\Modules\Library\Unit\Infrastructure\Integration\Firmware;

use App\Modules\Library\Domain\Entity\ProjectLibrarySelection;
use App\Modules\Library\Domain\Entity\UserLibrary;
use App\Modules\Library\Domain\Entity\UserLibraryVersion;
use App\Modules\Library\Domain\Repository\ProjectLibrarySelectionRepositoryInterface;
use App\Modules\Library\Domain\Repository\UserLibraryRepositoryInterface;
use App\Modules\Library\Domain\Repository\UserLibraryVersionRepositoryInterface;
use App\Modules\Library\Domain\ValueObject\LibraryArchive;
use App\Modules\Library\Domain\ValueObject\LibraryName;
use App\Modules\Library\Domain\ValueObject\LibraryVersionNumber;
use App\Modules\Library\Infrastructure\Integration\Firmware\SelectedLibraryFirmwareSnapshotProvider;
use PHPUnit\Framework\TestCase;
use Random\RandomException;
use Symfony\Component\Uid\Uuid;
use ZipArchive;

final class SelectedLibraryFirmwareSnapshotProviderTest extends TestCase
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
            . 'omni-selected-library-snapshot-'
            . bin2hex(random_bytes(8));

        self::assertTrue(mkdir($this->storageRoot, 0700, true));
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->storageRoot);

        parent::tearDown();
    }

    public function testItSnapshotsTheExactVersionSelectedByTheProject(): void
    {
        $projectId = Uuid::v4()->toRfc4122();
        $ownerId = Uuid::v4()->toRfc4122();
        $libraryId = Uuid::v4()->toRfc4122();
        $selectedVersionId = Uuid::v4()->toRfc4122();
        $newerVersionId = Uuid::v4()->toRfc4122();

        $library = UserLibrary::create(
            $ownerId,
            new LibraryName('ESP32-audioI2S Modified'),
        );

        $files = [
            'ESP32-audioI2S/src/Audio.h' => "#pragma once\n// selected version header\n",
            'ESP32-audioI2S/src/Audio.cpp' => "// selected version implementation\n",
            'ESP32-audioI2S/library.json' => "{\"name\":\"ESP32-audioI2S\"}\n",
            'ESP32-audioI2S/library.properties' => "name=ESP32-audioI2S\n",
            'ESP32-audioI2S/docs/Release Notes (v2)+.txt' => "Custom library release notes.\n",
        ];

        $selectedVersion = $this->createAvailableVersion(
            $libraryId,
            $selectedVersionId,
            '2.3.0-custom.1',
            $files,
        );

        $selection = ProjectLibrarySelection::create(
            $projectId,
            $libraryId,
            $selectedVersionId,
            $ownerId,
        );

        $selectionRepository = $this->createMock(
            ProjectLibrarySelectionRepositoryInterface::class,
        );

        $selectionRepository->expects(self::once())
            ->method('findByProjectId')
            ->with($projectId)
            ->willReturn([$selection]);

        $libraryRepository = $this->createMock(
            UserLibraryRepositoryInterface::class,
        );

        $libraryRepository->expects(self::once())
            ->method('findById')
            ->with($libraryId)
            ->willReturn($library);

        $versionRepository = $this->createMock(
            UserLibraryVersionRepositoryInterface::class,
        );

        // The repository must receive the selected version ID, not the
        // latest version ID or an inferred version number.
        $versionRepository->expects(self::once())
            ->method('findByIdAndLibraryId')
            ->with($selectedVersionId, $libraryId)
            ->willReturn($selectedVersion);

        self::assertNotSame($selectedVersionId, $newerVersionId);

        $provider = new SelectedLibraryFirmwareSnapshotProvider(
            $selectionRepository,
            $libraryRepository,
            $versionRepository,
            $this->storageRoot,
        );

        $snapshot = $provider->createSnapshotForProject($projectId);

        self::assertCount(1, $snapshot);
        self::assertSame($libraryId, $snapshot[0]['library_id']);
        self::assertSame(
            'ESP32-audioI2S Modified',
            $snapshot[0]['library_name'],
        );
        self::assertSame(
            $selectedVersionId,
            $snapshot[0]['version_id'],
        );
        self::assertSame(
            '2.3.0-custom.1',
            $snapshot[0]['version'],
        );

        self::assertSame(
            $libraryId . '/' . $selectedVersionId . '/archive.zip',
            $snapshot[0]['archive_storage_key'],
        );

        $manifest = [];

        foreach ($snapshot[0]['files'] as $file) {
            $manifest[$file['path']] = $file;
        }

        self::assertArrayHasKey('src/Audio.h', $manifest);
        self::assertArrayHasKey('src/Audio.cpp', $manifest);
        self::assertArrayHasKey('library.properties', $manifest);
        self::assertArrayHasKey('docs/Release Notes (v2)+.txt', $manifest,);
        self::assertSame(hash('sha256', $files['ESP32-audioI2S/src/Audio.h']), $manifest['src/Audio.h']['sha256'],);
        self::assertSame(hash('sha256', $files['ESP32-audioI2S/src/Audio.cpp']), $manifest['src/Audio.cpp']['sha256'],);
        self::assertArrayNotHasKey('ESP32-audioI2S/src/Audio.h', $manifest,);
    }

    public function testItDoesNotAccessLibraryStorageWhenTheProjectHasNoSelections(): void
    {
        $projectId = Uuid::v4()->toRfc4122();

        $selectionRepository = $this->createMock(
            ProjectLibrarySelectionRepositoryInterface::class,
        );

        $selectionRepository->expects(self::once())
            ->method('findByProjectId')
            ->with($projectId)
            ->willReturn([]);

        $libraryRepository = $this->createMock(
            UserLibraryRepositoryInterface::class,
        );

        $libraryRepository->expects(self::never())
            ->method('findById');

        $versionRepository = $this->createMock(
            UserLibraryVersionRepositoryInterface::class,
        );

        $versionRepository->expects(self::never())
            ->method('findByIdAndLibraryId');

        $provider = new SelectedLibraryFirmwareSnapshotProvider(
            $selectionRepository,
            $libraryRepository,
            $versionRepository,
            $this->storageRoot . DIRECTORY_SEPARATOR . 'missing-storage',
        );

        self::assertSame(
            [],
            $provider->createSnapshotForProject($projectId),
        );
    }

    /**
     * @param array<string, string> $files
     */
    private function createAvailableVersion(
        string $libraryId,
        string $versionId,
        string $versionNumber,
        array $files,
    ): UserLibraryVersion {
        $versionDirectory = $this->storageRoot
            . DIRECTORY_SEPARATOR
            . $libraryId
            . DIRECTORY_SEPARATOR
            . $versionId;

        $contentDirectory = $versionDirectory
            . DIRECTORY_SEPARATOR
            . 'content';

        self::assertTrue(
            mkdir($contentDirectory, 0700, true),
        );

        $archivePath = $versionDirectory
            . DIRECTORY_SEPARATOR
            . 'archive.zip';

        $zip = new ZipArchive();

        self::assertSame(
            true,
            $zip->open(
                $archivePath,
                ZipArchive::CREATE | ZipArchive::OVERWRITE,
            ),
        );

        foreach ($files as $relativePath => $contents) {
            self::assertTrue(
                $zip->addFromString($relativePath, $contents),
            );

            $targetPath = $contentDirectory
                . DIRECTORY_SEPARATOR
                . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);

            $targetDirectory = dirname($targetPath);

            if (!is_dir($targetDirectory)) {
                self::assertTrue(
                    mkdir($targetDirectory, 0700, true),
                );
            }

            self::assertSame(
                strlen($contents),
                file_put_contents($targetPath, $contents),
            );
        }

        self::assertTrue($zip->close());

        $archiveChecksum = hash_file('sha256', $archivePath);

        self::assertIsString($archiveChecksum);

        $archiveSize = filesize($archivePath);

        self::assertIsInt($archiveSize);

        $version = UserLibraryVersion::createWithId(
            $versionId,
            $libraryId,
            new LibraryVersionNumber($versionNumber),
            new LibraryArchive(
                'ESP32-audioI2S.zip',
                $libraryId . '/' . $versionId . '/archive.zip',
                $archiveChecksum,
                $archiveSize,
            ),
        );

        $version->markAvailable();

        return $version;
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
