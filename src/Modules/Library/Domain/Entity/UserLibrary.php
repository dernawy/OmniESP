<?php

declare(strict_types=1);

namespace App\Modules\Library\Domain\Entity;

use App\Modules\Library\Domain\Enum\UserLibraryStatus;
use App\Modules\Library\Domain\ValueObject\LibraryDescription;
use App\Modules\Library\Domain\ValueObject\LibraryName;
use DateTimeImmutable;
use DomainException;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'user_libraries')]
#[ORM\Index(name: 'idx_user_library_owner_status', columns: ['owner_id', 'status'])]
#[ORM\Index(name: 'idx_user_library_updated_at', columns: ['updated_at'])]
final class UserLibrary
{
    #[ORM\Id]
    #[ORM\Column(type: 'guid', length: 36)]
    private string $id;

    #[ORM\Column(name: 'owner_id', type: 'guid', length: 36)]
    private string $ownerId;

    #[ORM\Column(length: 120)]
    private string $name;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $description = null;

    #[ORM\Column(length: 20, enumType: UserLibraryStatus::class)]
    private UserLibraryStatus $status;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'updated_at', type: 'datetime_immutable')]
    private DateTimeImmutable $updatedAt;

    private function __construct(string $id, string $ownerId, LibraryName $name, ?LibraryDescription $description,) {

        $this->id = $id;
        $this->ownerId = $ownerId;
        $this->name = $name->value();
        $this->description = $description?->value();
        $this->status = UserLibraryStatus::ACTIVE;

        $this->createdAt = new DateTimeImmutable();
        $this->updatedAt = $this->createdAt;
    }

    public static function create(string $ownerId, LibraryName $name, ?LibraryDescription $description = null,): self {

        $ownerId = strtolower(trim($ownerId));

        if (!Uuid::isValid($ownerId)) {
            throw new DomainException('The library owner identifier must be a valid UUID.');
        }

        return new self(id: Uuid::v7()->toRfc4122(), ownerId: $ownerId, name: $name, description: $description,);
    }

    public function rename(LibraryName $name): void
    {
        $this->assertActive();

        if ($this->name === $name->value()) {
            return;
        }

        $this->name = $name->value();
        $this->touch();
    }

    public function updateDescription(?LibraryDescription $description): void
    {
        $this->assertActive();

        $newDescription = $description?->value();

        if ($this->description === $newDescription) {
            return;
        }

        $this->description = $newDescription;
        $this->touch();
    }

    public function archive(): void
    {
        if ($this->status !== UserLibraryStatus::ACTIVE) {
            throw new DomainException('Only active libraries can be archived.');
        }

        $this->status = UserLibraryStatus::ARCHIVED;
        $this->touch();
    }

    public function restore(): void
    {
        if ($this->status !== UserLibraryStatus::ARCHIVED) {
            throw new DomainException('Only archived libraries can be restored.');
        }

        $this->status = UserLibraryStatus::ACTIVE;
        $this->touch();
    }

    public function isActive(): bool
    {
        return $this->status === UserLibraryStatus::ACTIVE;
    }

    private function assertActive(): void
    {
        if (!$this->isActive()) {
            throw new DomainException('An archived library cannot be modified.');
        }
    }

    private function touch(): void
    {
        $this->updatedAt = new DateTimeImmutable();
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getOwnerId(): string
    {
        return $this->ownerId;
    }

    public function getName(): LibraryName
    {
        return new LibraryName($this->name);
    }

    public function getDescription(): ?LibraryDescription
    {
        return $this->description !== null ? new LibraryDescription($this->description) : null;
    }

    public function getStatus(): UserLibraryStatus
    {
        return $this->status;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }
}
