<?php

declare(strict_types=1);

namespace App\Modules\Library\Domain\Entity;

use App\Modules\Library\Domain\Enum\UserLibraryVersionStatus;
use App\Modules\Library\Domain\ValueObject\LibraryArchive;
use App\Modules\Library\Domain\ValueObject\LibraryVersionNumber;
use DateTimeImmutable;
use DomainException;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'user_library_versions',)]
#[ORM\Index(name: 'idx_user_library_version_status', columns: ['library_id', 'status'])]
#[ORM\UniqueConstraint(name: 'uniq_user_library_version_number', columns: ['library_id', 'version'])]
#[ORM\UniqueConstraint(name: 'uniq_user_library_archive_storage_key', columns: ['storage_key'])]
final class UserLibraryVersion
{
    #[ORM\Id]
    #[ORM\Column(type: 'guid', length: 36)]
    private string $id;

    #[ORM\Column(name: 'library_id', type: 'guid', length: 36)]
    private string $libraryId;

    #[ORM\Column(length: 64)]
    private string $version;

    #[ORM\Column(name: 'original_filename', length: 255)]
    private string $originalFilename;

    #[ORM\Column(name: 'storage_key', length: 512)]
    private string $storageKey;

    #[ORM\Column(length: 64)]
    private string $sha256;

    #[ORM\Column(name: 'size_bytes', type: 'bigint')]
    private string $sizeBytes;

    #[ORM\Column(length: 30, enumType: UserLibraryVersionStatus::class)]
    private UserLibraryVersionStatus $status;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'validated_at', type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $validatedAt = null;

    #[ORM\Column(name: 'rejection_reason', length: 1000, nullable: true)]
    private ?string $rejectionReason = null;

    private function __construct(string $id, string $libraryId, LibraryVersionNumber $version, LibraryArchive $archive,) {

        $this->id = $id;
        $this->libraryId = $libraryId;
        $this->version = $version->value();

        $this->originalFilename = $archive->originalFilename();
        $this->storageKey = $archive->storageKey();
        $this->sha256 = $archive->sha256();
        $this->sizeBytes = (string) $archive->sizeBytes();

        $this->status = UserLibraryVersionStatus::PENDING_VALIDATION;
        $this->createdAt = new DateTimeImmutable();
    }

    public static function create(string $libraryId, LibraryVersionNumber $version, LibraryArchive $archive,): self {

        $libraryId = strtolower(trim($libraryId));

        if (!Uuid::isValid($libraryId)) {
            throw new DomainException('The library identifier must be a valid UUID.');
        }

        return new self(id: Uuid::v7()->toRfc4122(), libraryId: $libraryId, version: $version, archive: $archive,);
    }

    public static function createWithId(string $id, string $libraryId, LibraryVersionNumber $version, LibraryArchive $archive,): self {

        $id = strtolower(trim($id));
        $libraryId = strtolower(trim($libraryId));

        if (!Uuid::isValid($id)) {
            throw new DomainException('The library version identifier must be a valid UUID.',);
        }

        if (!Uuid::isValid($libraryId)) {
            throw new DomainException('The library identifier must be a valid UUID.',);
        }

        return new self(id: $id, libraryId: $libraryId, version: $version, archive: $archive,);
    }

    /**
     * Marks the uploaded archive as validated and available for selection.
     *
     * ZIP structure, extracted paths, file types and resource limits must
     * have been checked by the infrastructure validation workflow first.
     */
    public function markAvailable(?DateTimeImmutable $validatedAt = null): void
    {
        if ($this->status !== UserLibraryVersionStatus::PENDING_VALIDATION) {
            throw new DomainException('Only library versions awaiting validation can be made available.');
        }

        $this->status = UserLibraryVersionStatus::AVAILABLE;
        $this->validatedAt = $validatedAt ?? new DateTimeImmutable();
        $this->rejectionReason = null;
    }

    public function reject(string $reason): void
    {
        if ($this->status !== UserLibraryVersionStatus::PENDING_VALIDATION) {
            throw new DomainException('Only library versions awaiting validation can be rejected.');
        }

        $reason = trim($reason);

        $length = preg_match_all('/./us', $reason);

        if ($length === false || $length < 1 || $length > 1000) {
            throw new DomainException('The library version rejection reason must contain between 1 and 1000 characters.');
        }

        $this->status = UserLibraryVersionStatus::REJECTED;
        $this->validatedAt = new DateTimeImmutable();
        $this->rejectionReason = $reason;
    }

    /**
     * Allows a rejected archive to be submitted to validation again.
     *
     * The archive metadata and checksum remain unchanged.
     */
    public function retryValidation(): void
    {
        if ($this->status !== UserLibraryVersionStatus::REJECTED) {
            throw new DomainException('Only rejected library versions can be submitted for validation again.');
        }

        $this->status = UserLibraryVersionStatus::PENDING_VALIDATION;
        $this->validatedAt = null;
        $this->rejectionReason = null;
    }

    public function isAvailable(): bool
    {
        return $this->status === UserLibraryVersionStatus::AVAILABLE;
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getLibraryId(): string
    {
        return $this->libraryId;
    }

    public function getVersion(): LibraryVersionNumber
    {
        return new LibraryVersionNumber($this->version);
    }

    public function getArchive(): LibraryArchive
    {
        return new LibraryArchive(originalFilename: $this->originalFilename, storageKey: $this->storageKey, sha256: $this->sha256, sizeBytes: (int) $this->sizeBytes,);
    }

    public function getStatus(): UserLibraryVersionStatus
    {
        return $this->status;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getValidatedAt(): ?DateTimeImmutable
    {
        return $this->validatedAt;
    }

    public function getRejectionReason(): ?string
    {
        return $this->rejectionReason;
    }
}
