<?php

declare(strict_types=1);

namespace App\Modules\Library\Application\Service;

use App\Modules\Library\Domain\Entity\UserLibrary;
use App\Modules\Library\Domain\Repository\UserLibraryRepositoryInterface;
use App\Modules\Library\Domain\ValueObject\LibraryDescription;
use App\Modules\Library\Domain\ValueObject\LibraryName;
use DomainException;

final readonly class UserLibraryManagementService
{
    public function __construct(private UserLibraryRepositoryInterface $libraryRepository,) {
    }

    public function createLibrary(string $ownerId, string $name, ?string $description = null,): UserLibrary {

        $ownerId = trim($ownerId);

        if ($ownerId === '') {
            throw new DomainException('A library owner is required.');
        }

        $libraryName = new LibraryName($name);

        if ($this->libraryRepository->existsByOwnerAndName($ownerId, $libraryName->value(),)) {
            throw new DomainException('You already have a library with this name.',);
        }

        $library = UserLibrary::create($ownerId, $libraryName, $description !== null && trim($description) !== '' ? new LibraryDescription($description) : null,);

        $this->libraryRepository->save($library);

        return $library;
    }

    public function renameLibrary(string $ownerId, string $libraryId, string $newName,): UserLibrary {

        $library = $this->getOwnedLibrary($ownerId, $libraryId);
        $name = new LibraryName($newName);

        if ($this->libraryRepository->existsByOwnerAndName($ownerId, $name->value(), $library->getId(),)) {
            throw new DomainException('You already have another library with this name.',);
        }

        $library->rename($name);
        $this->libraryRepository->save($library);

        return $library;
    }

    public function updateDescription(string $ownerId, string $libraryId, ?string $description,): UserLibrary {

        $library = $this->getOwnedLibrary($ownerId, $libraryId);

        $valueObject = $description !== null && trim($description) !== '' ? new LibraryDescription($description) : null;

        $library->updateDescription($valueObject);
        $this->libraryRepository->save($library);

        return $library;
    }

    public function archiveLibrary(string $ownerId, string $libraryId,): UserLibrary {

        $library = $this->getOwnedLibrary($ownerId, $libraryId);

        $library->archive();
        $this->libraryRepository->save($library);

        return $library;
    }

    public function restoreLibrary(string $ownerId, string $libraryId,): UserLibrary {

        $library = $this->getOwnedLibrary($ownerId, $libraryId);

        $library->restore();
        $this->libraryRepository->save($library);

        return $library;
    }

    public function getOwnedLibrary(string $ownerId, string $libraryId,): UserLibrary {

        $ownerId = trim($ownerId);
        $libraryId = trim($libraryId);

        if ($ownerId === '' || $libraryId === '') {
            throw new DomainException('Both the owner and library identifiers are required.',);
        }

        $library = $this->libraryRepository->findOwnedById($libraryId, $ownerId,);

        if ($library === null) {
            // Do not reveal whether another user owns this library.
            throw new DomainException('The requested library was not found.');
        }

        return $library;
    }
}
