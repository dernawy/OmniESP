<?php

declare(strict_types=1);

namespace App\Modules\Library\Domain\Repository;

use App\Modules\Library\Domain\Entity\UserLibrary;

interface UserLibraryRepositoryInterface
{
    public function save(UserLibrary $library): void;

    public function findById(string $id): ?UserLibrary;

    /**
     * Finds a library only when it belongs to the specified owner.
     */
    public function findOwnedById(string $id, string $ownerId): ?UserLibrary;

    /**
     * @return list<UserLibrary>
     */
    public function findByOwnerId(string $ownerId, int $limit = 50, int $offset = 0,): array;

    /**
     * @return list<UserLibrary>
     */
    public function findActiveByOwnerId(string $ownerId, int $limit = 50, int $offset = 0,): array;

    /**
     * Checks for a case-insensitive library name collision for one owner.
     *
     * The optional excluded ID supports renaming an existing library.
     */
    public function existsByOwnerAndName(string $ownerId, string $name, ?string $excludedLibraryId = null,): bool;
}
