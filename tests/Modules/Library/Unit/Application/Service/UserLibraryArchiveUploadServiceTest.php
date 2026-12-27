<?php

declare(strict_types=1);

namespace App\Tests\Modules\Library\Unit\Application\Service;

use App\Modules\Library\Application\Contract\LibraryArchiveProcessorInterface;
use App\Modules\Library\Application\DTO\LibraryArchiveProcessingResult;
use App\Modules\Library\Application\Service\UserLibraryArchiveUploadService;
use App\Modules\Library\Application\Service\UserLibraryManagementService;
use App\Modules\Library\Application\Service\UserLibraryVersionManagementService;
use App\Modules\Library\Domain\Entity\UserLibrary;
use App\Modules\Library\Domain\Entity\UserLibraryVersion;
use App\Modules\Library\Domain\Enum\UserLibraryVersionStatus;
use App\Modules\Library\Domain\Repository\UserLibraryRepositoryInterface;
use App\Modules\Library\Domain\Repository\UserLibraryVersionRepositoryInterface;
use App\Modules\Library\Domain\ValueObject\LibraryName;
use DomainException;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Uid\Uuid;

final class UserLibraryArchiveUploadServiceTest extends TestCase
{
    private const OWNER_ID = '01900000-0000-7000-8000-000000000001';

    public function testItProcessesAndRegistersAnAvailableLibraryVersion(): void
    {
        [$library, $libraryManagementService] = $this->createLibraryFixture();

        $versionRepository = $this->createMock(
            UserLibraryVersionRepositoryInterface::class,
        );

        $storedVersion = null;
        $savedStatuses = [];

        $versionRepository
            ->expects(self::exactly(2))
            ->method('save')
            ->willReturnCallback(
                function (UserLibraryVersion $version) use (
                    &$storedVersion,
                    &$savedStatuses,
                ): void {
                    $storedVersion = $version;
                    $savedStatuses[] = $version->getStatus();
                },
            );

        $versionRepository
            ->method('existsVersionNumber')
            ->willReturn(false);

        $versionRepository
            ->method('findByIdAndLibraryId')
            ->willReturnCallback(static function (string $versionId, string $libraryId,) use (&$storedVersion): ?UserLibraryVersion {return $storedVersion;},);

        $processor = $this->createMock(
            LibraryArchiveProcessorInterface::class,
        );

        $processedVersionId = null;

        $processor
            ->expects(self::once())
            ->method('process')
            ->with(
                '/tmp/audio-library.zip',
                $library->getId(),
                self::callback(
                    static function (string $versionId) use (
                        &$processedVersionId,
                    ): bool {
                        $processedVersionId = $versionId;

                        return Uuid::isValid($versionId);
                    },
                ),
            )
            ->willReturnCallback(
                fn (
                    string $archivePath,
                    string $libraryId,
                    string $versionId,
                ): LibraryArchiveProcessingResult => $this->createProcessingResult(
                    $libraryId,
                    $versionId,
                ),
            );

        $processor
            ->expects(self::never())
            ->method('removeVersionStorage');

        $service = new UserLibraryArchiveUploadService(
            $processor,
            $libraryManagementService,
            new UserLibraryVersionManagementService(
                $libraryManagementService,
                $versionRepository,
            ),
        );

        $version = $service->uploadVersion(
            ownerId: self::OWNER_ID,
            libraryId: $library->getId(),
            versionNumber: '1.0.0',
            archivePath: '/tmp/audio-library.zip',
            originalFilename: 'audio-library.zip',
        );

        self::assertNotNull($processedVersionId);
        self::assertSame($processedVersionId, $version->getId());
        self::assertSame($library->getId(), $version->getLibraryId());

        self::assertSame(
            UserLibraryVersionStatus::AVAILABLE,
            $version->getStatus(),
        );

        self::assertSame(
            [
                UserLibraryVersionStatus::PENDING_VALIDATION,
                UserLibraryVersionStatus::AVAILABLE,
            ],
            $savedStatuses,
        );

        self::assertSame(
            $library->getId() . '/' . $version->getId() . '/archive.zip',
            $version->getArchive()->storageKey(),
        );
    }

    public function testItRemovesProcessedStorageWhenVersionAlreadyExists(): void
    {
        [$library, $libraryManagementService] = $this->createLibraryFixture();

        $versionRepository = $this->createMock(
            UserLibraryVersionRepositoryInterface::class,
        );

        $versionRepository
            ->method('existsVersionNumber')
            ->willReturn(true);

        $versionRepository
            ->expects(self::never())
            ->method('save');

        $processor = $this->createMock(
            LibraryArchiveProcessorInterface::class,
        );

        $processedVersionId = null;

        $processor
            ->expects(self::once())
            ->method('process')
            ->willReturnCallback(
                function (
                    string $archivePath,
                    string $libraryId,
                    string $versionId,
                ) use (&$processedVersionId): LibraryArchiveProcessingResult {
                    $processedVersionId = $versionId;

                    return $this->createProcessingResult(
                        $libraryId,
                        $versionId,
                    );
                },
            );

        $processor
            ->expects(self::once())
            ->method('removeVersionStorage')
            ->with(
                $library->getId(),
                self::callback(
                    static fn (string $versionId): bool =>
                    Uuid::isValid($versionId),
                ),
            );

        $service = new UserLibraryArchiveUploadService(
            $processor,
            $libraryManagementService,
            new UserLibraryVersionManagementService(
                $libraryManagementService,
                $versionRepository,
            ),
        );

        try {
            $service->uploadVersion(
                ownerId: self::OWNER_ID,
                libraryId: $library->getId(),
                versionNumber: '1.0.0',
                archivePath: '/tmp/audio-library.zip',
                originalFilename: 'audio-library.zip',
            );

            self::fail('An existing version number must be rejected.');
        } catch (DomainException) {
            self::assertNotNull($processedVersionId);
        }
    }

    public function testItRemovesProcessedStorageWhenPersistenceFails(): void
    {
        [$library, $libraryManagementService] = $this->createLibraryFixture();

        $versionRepository = $this->createMock(
            UserLibraryVersionRepositoryInterface::class,
        );

        $versionRepository
            ->method('existsVersionNumber')
            ->willReturn(false);

        $versionRepository
            ->method('findByIdAndLibraryId')
            ->willReturn(null);

        $versionRepository
            ->expects(self::once())
            ->method('save')
            ->willThrowException(
                new RuntimeException('Database persistence failed.'),
            );

        $processor = $this->createMock(
            LibraryArchiveProcessorInterface::class,
        );

        $processor
            ->expects(self::once())
            ->method('process')
            ->willReturnCallback(
                fn (
                    string $archivePath,
                    string $libraryId,
                    string $versionId,
                ): LibraryArchiveProcessingResult => $this->createProcessingResult(
                    $libraryId,
                    $versionId,
                ),
            );

        $processor
            ->expects(self::once())
            ->method('removeVersionStorage')
            ->with(
                $library->getId(),
                self::callback(
                    static fn (string $versionId): bool =>
                    Uuid::isValid($versionId),
                ),
            );

        $service = new UserLibraryArchiveUploadService(
            $processor,
            $libraryManagementService,
            new UserLibraryVersionManagementService(
                $libraryManagementService,
                $versionRepository,
            ),
        );

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Database persistence failed.');

        $service->uploadVersion(
            ownerId: self::OWNER_ID,
            libraryId: $library->getId(),
            versionNumber: '1.0.0',
            archivePath: '/tmp/audio-library.zip',
            originalFilename: 'audio-library.zip',
        );
    }

    public function testItDoesNotRegisterAVersionWhenArchiveProcessingFails(): void
    {
        [$library, $libraryManagementService] = $this->createLibraryFixture();

        $versionRepository = $this->createMock(
            UserLibraryVersionRepositoryInterface::class,
        );

        $versionRepository
            ->expects(self::never())
            ->method('save');

        $processor = $this->createMock(
            LibraryArchiveProcessorInterface::class,
        );

        $processor
            ->expects(self::once())
            ->method('process')
            ->willThrowException(
                new RuntimeException('The ZIP archive is invalid.'),
            );

        $processor
            ->expects(self::never())
            ->method('removeVersionStorage');

        $service = new UserLibraryArchiveUploadService(
            $processor,
            $libraryManagementService,
            new UserLibraryVersionManagementService(
                $libraryManagementService,
                $versionRepository,
            ),
        );

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('The ZIP archive is invalid.');

        $service->uploadVersion(
            ownerId: self::OWNER_ID,
            libraryId: $library->getId(),
            versionNumber: '1.0.0',
            archivePath: '/tmp/audio-library.zip',
            originalFilename: 'audio-library.zip',
        );
    }

    /**
     * @return array{UserLibrary, UserLibraryManagementService}
     */
    private function createLibraryFixture(): array
    {
        $library = UserLibrary::create(
            self::OWNER_ID,
            new LibraryName('Audio Library'),
        );

        $repository = $this->createMock(
            UserLibraryRepositoryInterface::class,
        );

        $repository
            ->method('findOwnedById')
            ->with($library->getId(), self::OWNER_ID)
            ->willReturn($library);

        return [
            $library,
            new UserLibraryManagementService($repository),
        ];
    }

    private function createProcessingResult(
        string $libraryId,
        string $versionId,
    ): LibraryArchiveProcessingResult {
        return new LibraryArchiveProcessingResult(
            archiveStorageKey: $libraryId . '/' . $versionId . '/archive.zip',
            extractedStorageKey: $libraryId . '/' . $versionId . '/content',
            sha256: str_repeat('a', 64),
            archiveSizeBytes: 1024,
            totalExtractedBytes: 512,
            fileCount: 1,
            extractedFiles: ['src/Audio.h'],
        );
    }
}
