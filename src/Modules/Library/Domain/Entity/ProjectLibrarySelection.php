<?php

declare(strict_types=1);

namespace App\Modules\Library\Domain\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'project_library_selection',)]
#[ORM\Index(name: 'idx_project_library_selection_project', columns: ['project_id'])]
#[ORM\Index(name: 'idx_project_library_selection_version', columns: ['version_id'])]
#[ORM\UniqueConstraint(name: 'uniq_project_library_selection', columns: ['project_id', 'library_id'])]
final class ProjectLibrarySelection
{
    #[ORM\Id]
    #[ORM\Column(type: 'guid', length: 36)]
    private string $id;

    #[ORM\Column(name: 'project_id', type: 'guid', length: 36)]
    private string $projectId;

    #[ORM\Column(name: 'library_id', type: 'guid', length: 36)]
    private string $libraryId;

    #[ORM\Column(name: 'version_id', type: 'guid', length: 36)]
    private string $versionId;

    #[ORM\Column(name: 'selected_by', type: 'guid', length: 36)]
    private string $selectedBy;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'updated_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $updatedAt;

    private function __construct(string $projectId, string $libraryId, string $versionId, string $selectedBy,) {

        $this->id = Uuid::v7()->toRfc4122();
        $this->projectId = self::normalizeUuid($projectId);
        $this->libraryId = self::normalizeUuid($libraryId);
        $this->versionId = self::normalizeUuid($versionId);
        $this->selectedBy = self::normalizeUuid($selectedBy);
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = $this->createdAt;
    }

    public static function create(string $projectId, string $libraryId, string $versionId, string $selectedBy,): self {
        return new self($projectId, $libraryId, $versionId, $selectedBy,);
    }

    public function changeVersion(string $versionId, string $selectedBy,): void {

        $versionId = self::normalizeUuid($versionId);
        $selectedBy = self::normalizeUuid($selectedBy);

        if ($this->versionId === $versionId && $this->selectedBy === $selectedBy) {
            return;
        }

        $this->versionId = $versionId;
        $this->selectedBy = $selectedBy;
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getProjectId(): string
    {
        return $this->projectId;
    }

    public function getLibraryId(): string
    {
        return $this->libraryId;
    }

    public function getVersionId(): string
    {
        return $this->versionId;
    }

    public function getSelectedBy(): string
    {
        return $this->selectedBy;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    private static function normalizeUuid(string $value): string
    {
        $value = strtolower(trim($value));

        if (!Uuid::isValid($value)) {
            throw new \InvalidArgumentException('Project library selection identifiers must be valid UUIDs.',);
        }

        return $value;
    }
}
