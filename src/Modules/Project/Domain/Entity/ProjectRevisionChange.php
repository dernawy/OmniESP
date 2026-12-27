<?php

declare(strict_types=1);

namespace App\Modules\Project\Domain\Entity;

use App\Modules\Project\Domain\Enum\ProjectRevisionChangeType;
use App\Modules\Project\Domain\Exception\ProjectDomainException;
use App\Modules\Project\Domain\ValueObject\ProjectRevisionChangeData;
use Symfony\Component\Uid\Uuid;
use Doctrine\ORM\Mapping as ORM;

/**
 * Represents one immutable change entry in a project revision.
 *
 * Change entries are created together with their published revision.
 * They cannot be edited or deleted through the domain API.
 */
#[ORM\Entity]
#[ORM\Table(name: 'project_revision_changes')]
#[ORM\Index(name: 'idx_project_change_revision', columns: ['revision_id'])]
#[ORM\Index(name: 'idx_project_change_occurred', columns: ['occurred_at'])]
class ProjectRevisionChange
{
    #[ORM\Id]
    #[ORM\Column(type: 'guid', length: 36)]
    private string $id;

    #[ORM\Column(name: 'revision_id', type: 'guid', length: 36)]
    private string $revisionId;

    #[ORM\Column(type: 'string', length: 50, enumType: ProjectRevisionChangeType::class)]
    private ProjectRevisionChangeType $type;

    #[ORM\Column(type: 'string', length: 255)]
    private string $path;

    #[ORM\Column(type: 'project_revision_change_data')]
    private ProjectRevisionChangeData $data;

    #[ORM\Column(name: 'actor_id', type: 'guid', length: 36)]
    private string $actorId;

    #[ORM\Column(name: 'occurred_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $occurredAt;

    /**
     * Creates a revision change record.
     *
     * @throws ProjectDomainException When an identifier or path is invalid.
     */
    private function __construct(string $id, string $revisionId, ProjectRevisionChangeType $type, string $path, ProjectRevisionChangeData $data, string $actorId, \DateTimeImmutable $occurredAt) {
        $this->id = $id;
        $this->revisionId = $revisionId;
        $this->type = $type;
        $this->path = $path;
        $this->data = $data;
        $this->actorId = $actorId;
        $this->occurredAt = $occurredAt;
    }

    /**
     * Records an immutable change associated with a published revision.
     *
     * The path uses a slash-separated notation, for example:
     * - /project/name
     * - /project/type_code
     * - /structure/0/name
     * - /configuration/features/feature-code
     *
     * @throws ProjectDomainException When the revision or actor identifier
     *                                is invalid, or the path is malformed.
     */
    public static function record(ProjectRevision $revision, ProjectRevisionChangeType $type, string $path, ProjectRevisionChangeData $data, string $actorId): self {
        $path = trim($path);

        if (!Uuid::isValid($actorId)) {
            throw new ProjectDomainException('The revision change actor identifier must be a valid UUID.');
        }

        if ($path === '' || strlen($path) > 255 || $path[0] !== '/' || str_contains($path, "\0")) {
            throw new ProjectDomainException(
                'A revision change path must be a valid absolute path ' . 'of no more than 255 bytes.');
        }

        return new self(Uuid::v7()->toRfc4122(), $revision->getId(), $type, $path, $data, $actorId, new \DateTimeImmutable());
    }

    /**
     * Returns the change record UUID.
     */
    public function getId(): string
    {
        return $this->id;
    }

    /**
     * Returns the associated revision UUID.
     */
    public function getRevisionId(): string
    {
        return $this->revisionId;
    }

    /**
     * Returns the change category.
     */
    public function getType(): ProjectRevisionChangeType
    {
        return $this->type;
    }

    /**
     * Returns the affected snapshot path.
     */
    public function getPath(): string
    {
        return $this->path;
    }

    /**
     * Returns the immutable before-and-after change data.
     */
    public function getData(): ProjectRevisionChangeData
    {
        return $this->data;
    }

    /**
     * Returns the actor user UUID.
     */
    public function getActorId(): string
    {
        return $this->actorId;
    }

    /**
     * Returns the timestamp when the change was recorded.
     */
    public function getOccurredAt(): \DateTimeImmutable
    {
        return $this->occurredAt;
    }
}
