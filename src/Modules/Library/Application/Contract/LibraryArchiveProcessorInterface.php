<?php

declare(strict_types=1);

namespace App\Modules\Library\Application\Contract;

use App\Modules\Library\Application\DTO\LibraryArchiveProcessingResult;

interface LibraryArchiveProcessorInterface
{
    /**
     * Validates, stores, and safely extracts an uploaded ZIP library archive.
     *
     * The library and version identifiers must be UUIDs.
     *
     * The destination is allocated internally under the configured storage
     * root. The caller cannot supply an extraction path.
     *
     * @throws \InvalidArgumentException When an identifier or archive is invalid.
     * @throws \RuntimeException When storage or extraction fails.
     */
    public function process(string $archivePath, string $libraryId, string $versionId,): LibraryArchiveProcessingResult;

    /**
     * Removes the storage created for one processed library version.
     *
     * The implementation must restrict deletion to the exact library/version
     * directory beneath its configured storage root.
     */
    public function removeVersionStorage(string $libraryId, string $versionId,): void;
}
