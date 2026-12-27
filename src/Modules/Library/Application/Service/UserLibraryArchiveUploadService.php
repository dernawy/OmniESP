<?php

declare(strict_types=1);

namespace App\Modules\Library\Application\Service;

use App\Modules\Library\Application\Contract\LibraryArchiveProcessorInterface;
use App\Modules\Library\Domain\Entity\UserLibraryVersion;
use App\Modules\Library\Domain\ValueObject\LibraryArchive;
use RuntimeException;
use Symfony\Component\Uid\Uuid;
use Throwable;

final readonly class UserLibraryArchiveUploadService
{
    public function __construct(
        private LibraryArchiveProcessorInterface $archiveProcessor,
        private UserLibraryManagementService $libraryManagementService,
        private UserLibraryVersionManagementService $versionManagementService,
    ) {
    }

    /**
     * Securely processes an uploaded ZIP and registers its library version.
     *
     * A version becomes AVAILABLE only after secure archive processing and
     * successful persistence of its version record.
     *
     * If persistence fails after extraction, the extracted storage is removed.
     *
     * If the final status update fails, the pending version and its storage
     * are retained so validation can be retried.
     */
    public function uploadVersion(string $ownerId, string $libraryId, string $versionNumber, string $archivePath, string $originalFilename,): UserLibraryVersion {

        $library = $this->libraryManagementService->getOwnedLibrary($ownerId, $libraryId,);

        if (!$library->isActive()) {
            throw new \DomainException('New versions cannot be uploaded to an archived library.',);
        }

        $versionId = Uuid::v7()->toRfc4122();

        $processingResult = $this->archiveProcessor->process($archivePath, $library->getId(), $versionId,);

        try {

            $archive = new LibraryArchive(originalFilename: $originalFilename, storageKey: $processingResult->archiveStorageKey, sha256: $processingResult->sha256, sizeBytes: $processingResult->archiveSizeBytes,);

            $this->versionManagementService->registerVersionWithId(ownerId: $ownerId, libraryId: $library->getId(), versionNumber: $versionNumber, versionId: $versionId, archive: $archive,);
        }
        catch (Throwable $exception) {

            try {
                $this->archiveProcessor->removeVersionStorage($library->getId(), $versionId,);
            }
            catch (Throwable $cleanupException) {
                throw new RuntimeException(sprintf('Library version registration failed, and its processed storage could not be removed: %s', $cleanupException->getMessage(),), previous: $exception,);
            }

            throw $exception;
        }

        return $this->versionManagementService->markVersionAvailable(ownerId: $ownerId, libraryId: $library->getId(), versionId: $versionId,);
    }
}
