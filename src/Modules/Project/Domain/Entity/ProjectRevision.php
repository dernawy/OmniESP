<?php

declare(strict_types=1);

namespace App\Modules\Project\Domain\Entity;

use App\Modules\Project\Domain\Exception\ProjectDomainException;
use App\Modules\Project\Domain\ValueObject\ProjectRevisionSnapshot;
use Symfony\Component\Uid\Uuid;
use Doctrine\ORM\Mapping as ORM;

/**
 * Represents an immutable published project revision.
 *
 * Once created, its project identity, revision number, parent revision,
 * author, snapshot, checksum, and publication timestamp cannot be changed
 * through the domain API.
 *
 * A new publication always creates a new revision instead of modifying
 * an existing revision.
 */
#[ORM\Entity]
#[ORM\Table(name: 'project_revisions')]
#[ORM\UniqueConstraint(name: 'uniq_project_revision_number', columns: ['project_id', 'revision_number'])]
#[ORM\Index(name: 'idx_project_revision_project', columns: ['project_id'])]
#[ORM\Index(name: 'idx_project_revision_published', columns: ['published_at'])]
class ProjectRevision
{
    #[ORM\Id]
    #[ORM\Column(type: 'guid', length: 36)]
    private string $id;

    #[ORM\Column(name: 'project_id', type: 'guid', length: 36)]
    private string $projectId;

    #[ORM\Column(name: 'revision_number', type: 'integer')]
    private int $revisionNumber;

    #[ORM\Column(name: 'previous_revision_id', type: 'guid', length: 36, nullable: true)]
    private ?string $previousRevisionId;

    #[ORM\Column(name: 'author_id', type: 'guid', length: 36)]
    private string $authorId;

    #[ORM\Column(type: 'project_revision_snapshot')]
    private ProjectRevisionSnapshot $snapshot;

    #[ORM\Column(type: 'string', length: 64)]
    private string $checksum;

    #[ORM\Column(name: 'published_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $publishedAt;

    /**
     * Creates an immutable project revision.
     */
    private function __construct(string $id, string $projectId, int $revisionNumber, ?string $previousRevisionId, string $authorId, ProjectRevisionSnapshot $snapshot, string $checksum, \DateTimeImmutable $publishedAt) {
        $this->id = $id;
        $this->projectId = $projectId;
        $this->revisionNumber = $revisionNumber;
        $this->previousRevisionId = $previousRevisionId;
        $this->authorId = $authorId;
        $this->snapshot = $snapshot;
        $this->checksum = $checksum;
        $this->publishedAt = $publishedAt;
    }

    /**
     * Publishes a new immutable revision.
     *
     * Revision numbering and uniqueness must also be protected by a database
     * unique constraint on (project_id, revision_number), and creation must
     * occur inside the publication transaction.
     *
     * @throws ProjectDomainException When an identifier or revision number
     *                                is invalid.
     */
    public static function publish(string $projectId, int $revisionNumber, ?string $previousRevisionId, string $authorId, ProjectRevisionSnapshot $snapshot): self {

        if (!Uuid::isValid($projectId) || !Uuid::isValid($authorId)) {
            throw new ProjectDomainException('Project and revision author identifiers must be valid UUIDs.');
        }

        if ($revisionNumber < 1) {
            throw new ProjectDomainException('A project revision number must be greater than zero.');
        }

        if ($previousRevisionId !== null && !Uuid::isValid($previousRevisionId)) {
            throw new ProjectDomainException('The previous revision identifier must be a valid UUID.');
        }

        if ($revisionNumber === 1 && $previousRevisionId !== null) {
            throw new ProjectDomainException('The initial project revision cannot have a previous revision.');
        }

        if ($revisionNumber > 1 && $previousRevisionId === null) {
            throw new ProjectDomainException('A subsequent project revision must reference its previous revision.');
        }

        $checksum = hash('sha256', $snapshot->toCanonicalJson());

        return new self(Uuid::v7()->toRfc4122(), $projectId, $revisionNumber, $previousRevisionId, $authorId, $snapshot, $checksum, new \DateTimeImmutable());
    }

    /**
     * Returns the revision UUID.
     */
    public function getId(): string
    {
        return $this->id;
    }

    /**
     * Returns the owning project UUID.
     */
    public function getProjectId(): string
    {
        return $this->projectId;
    }

    /**
     * Returns the sequential revision number.
     */
    public function getRevisionNumber(): int
    {
        return $this->revisionNumber;
    }

    /**
     * Returns the previous revision UUID, if any.
     */
    public function getPreviousRevisionId(): ?string
    {
        return $this->previousRevisionId;
    }

    /**
     * Returns the author user UUID.
     */
    public function getAuthorId(): string
    {
        return $this->authorId;
    }

    /**
     * Returns the immutable snapshot.
     */
    public function getSnapshot(): ProjectRevisionSnapshot
    {
        return $this->snapshot;
    }

    /**
     * Returns the SHA-256 checksum of the snapshot.
     */
    public function getChecksum(): string
    {
        return $this->checksum;
    }

    /**
     * Returns the publication timestamp.
     */
    public function getPublishedAt(): \DateTimeImmutable
    {
        return $this->publishedAt;
    }

    /**
     * Verifies the integrity of the stored snapshot.
     *
     * This detects accidental changes to snapshot data. It is not a
     * substitute for database access controls or a cryptographic signature.
     */
    public function verifyIntegrity(): bool
    {
        return hash_equals($this->checksum, hash('sha256', $this->snapshot->toCanonicalJson()));
    }
}
