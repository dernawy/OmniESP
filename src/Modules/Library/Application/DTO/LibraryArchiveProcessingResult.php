<?php

declare(strict_types=1);

namespace App\Modules\Library\Application\DTO;

final readonly class LibraryArchiveProcessingResult
{
    /**
     * @param list<string> $extractedFiles
     */
    public function __construct(public string $archiveStorageKey, public string $extractedStorageKey, public string $sha256, public int $archiveSizeBytes, public int $totalExtractedBytes, public int $fileCount, public array $extractedFiles,) {
    }
}
