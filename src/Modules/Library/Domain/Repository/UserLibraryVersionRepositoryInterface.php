<?php

declare(strict_types=1);

namespace App\Modules\Library\Domain\Repository;

use App\Modules\Library\Domain\Entity\UserLibraryVersion;

interface UserLibraryVersionRepositoryInterface
{
    public function save(UserLibraryVersion $version): void;

    public function findById(string $id): ?UserLibraryVersion;

    /**
     * Finds a version belonging to the specified library.
     *
     * This prevents a caller from resolving a version ID without
     * also establishing which library it belongs to.
     */
    public function findByIdAndLibraryId(string $id, string $libraryId,): ?UserLibraryVersion;

    /**
     * @return list<UserLibraryVersion>
     */
    public function findByLibraryId(string $libraryId, int $limit = 50, int $offset = 0,): array;

    /**
     * @return list<UserLibraryVersion>
     */
    public function findAvailableByLibraryId(string $libraryId, int $limit = 50, int $offset = 0,): array;

    public function existsVersionNumber(string $libraryId, string $versionNumber, ?string $excludedVersionId = null,): bool;
}
