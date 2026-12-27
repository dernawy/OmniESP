<?php

declare(strict_types=1);

namespace App\Modules\Project\Domain\Entity;

use App\Modules\Project\Domain\Enum\ProjectStatus;
use App\Modules\Project\Domain\Exception\ProjectDomainException;
use App\Modules\Project\Domain\ValueObject\ProjectDescription;
use App\Modules\Project\Domain\ValueObject\ProjectMetadata;
use App\Modules\Project\Domain\ValueObject\ProjectName;
use App\Modules\Project\Domain\ValueObject\ProjectRevisionSnapshot;
use App\Modules\Project\Domain\ValueObject\ProjectTypeCode;
use Symfony\Component\Uid\Uuid;
use Doctrine\ORM\Mapping as ORM;

/**
 * Project aggregate root.
 *
 * Owns:
 * - Project identity and ownership reference.
 * - Project name, description, type, and metadata.
 * - Project lifecycle.
 * - The current mutable working draft.
 *
 * Does not own:
 * - Feature definitions or feature configurations.
 * - Physical hardware components or resources.
 * - Device entities or device lifecycles.
 * - Firmware generation or build execution.
 *
 * External module relationships are represented by stable identifiers
 * and are validated through application-level contracts.
 */
#[ORM\Entity]
#[ORM\Table(name: 'projects')]
#[ORM\Index(name: 'idx_project_owner', columns: ['owner_id'])]
#[ORM\Index(name: 'idx_project_status', columns: ['status'])]
#[ORM\Index(name: 'idx_project_updated_at', columns: ['updated_at'])]
final class Project
{
    #[ORM\Id]
    #[ORM\Column(type: 'guid', length: 36)]
    private string $id;

    #[ORM\Column(name: 'owner_id', type: 'guid', length: 36)]
    private string $ownerId;

    #[ORM\Column(type: 'project_name', length: 120)]
    private ProjectName $name;

    #[ORM\Column(name: 'description', type: 'project_description', length: 2000, nullable: true)]
    private ProjectDescription $description;

    #[ORM\Column(name: 'type_code', type: 'project_type_code', length: 64)]
    private ProjectTypeCode $typeCode;

    #[ORM\Column(type: 'project_metadata', options: ['default' => '{}'])]
    private ProjectMetadata $metadata;

    #[ORM\Column(type: 'string', length: 20, enumType: ProjectStatus::class)]
    private ProjectStatus $status;

    #[ORM\OneToOne(targetEntity: ProjectDraft::class, cascade: ['persist'])]
    #[ORM\JoinColumn(name: 'current_draft_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?ProjectDraft $currentDraft = null;

    /**
     * UUID of the most recently published revision.
     */
    #[ORM\Column(name: 'current_revision_id', type: 'guid', length: 36, nullable: true)]
    private ?string $currentRevisionId = null;

    /**
     * Sequential number of the most recently published revision.
     */
    #[ORM\Column(name: 'revision_number', type: 'integer', options: ['default' => 0])]
    private int $revisionNumber = 0;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'updated_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $updatedAt;

    /**
     * Creates a new project.
     *
     * Use the static create() method to create a project together with
     * its initial working draft.
     */
    private function __construct(string $id, string $ownerId, ProjectName $name, ProjectDescription $description, ProjectTypeCode $typeCode, ProjectMetadata $metadata) {
        $this->id = $id;
        $this->ownerId = $ownerId;
        $this->name = $name;
        $this->description = $description;
        $this->typeCode = $typeCode;
        $this->metadata = $metadata;
        $this->status = ProjectStatus::DRAFT;
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = $this->createdAt;
    }

    /**
     * Creates a new project and its initial working draft.
     *
     * The owner identifier must be a valid UUID belonging to an existing
     * user. User existence is checked by an application service before
     * calling this factory.
     *
     * @param string             $ownerId     Owner user UUID.
     * @param ProjectName        $name        Initial project name.
     * @param ProjectDescription $description Initial description.
     * @param ProjectTypeCode    $typeCode    Initial project type.
     * @param ProjectMetadata    $metadata    Initial metadata.
     *
     * @throws ProjectDomainException When the owner identifier is invalid.
     */
    public static function create(string $ownerId, ProjectName $name, ProjectDescription $description, ProjectTypeCode $typeCode, ProjectMetadata $metadata): self {
        if (!Uuid::isValid($ownerId)) {
            throw new ProjectDomainException('The project owner identifier must be a valid UUID.');
        }

        $project = new self(Uuid::v7()->toRfc4122(), $ownerId, $name, $description, $typeCode, $metadata);

        $project->currentDraft = new ProjectDraft($project->id, $name, $description, $typeCode, $metadata);

        return $project;
    }

    /**
     * Transfers project ownership to another user.
     *
     * Ownership transfer does not modify the project's lifecycle status,
     * current draft, revision history, or configuration.
     *
     * @param string $newOwnerId UUID of the new owner.
     *
     * @throws \DomainException If the new owner identifier is invalid or
     *                          is already the current owner.
     */
    public function transferOwnershipTo(string $newOwnerId): void
    {
        $normalizedOwnerId = strtolower(trim($newOwnerId));

        if (!\Symfony\Component\Uid\Uuid::isValid($normalizedOwnerId)) {
            throw new \DomainException('The new project owner ID must be a valid UUID.');
        }

        if (strtolower($this->ownerId) === $normalizedOwnerId) {
            throw new \DomainException('The specified user is already the project owner.');
        }

        $this->ownerId = $normalizedOwnerId;
        $this->touch();
    }

    /**
     * Returns the UUID of the latest published revision.
     */
    public function getCurrentRevisionId(): ?string
    {
        return $this->currentRevisionId;
    }

    /**
     * Returns the latest published revision number.
     *
     * Zero indicates that the project has not yet been published.
     */
    public function getRevisionNumber(): int
    {
        return $this->revisionNumber;
    }

    /**
     * Returns the project UUID.
     */
    public function getId(): string
    {
        return $this->id;
    }

    /**
     * Returns the owner user UUID.
     */
    public function getOwnerId(): string
    {
        return $this->ownerId;
    }

    /**
     * Returns the published project name.
     */
    public function getName(): ProjectName
    {
        return $this->name;
    }

    /**
     * Returns the published project description.
     */
    public function getDescription(): ProjectDescription
    {
        return $this->description;
    }

    /**
     * Returns the published project type code.
     */
    public function getTypeCode(): ProjectTypeCode
    {
        return $this->typeCode;
    }

    /**
     * Returns the published project metadata.
     */
    public function getMetadata(): ProjectMetadata
    {
        return $this->metadata;
    }

    /**
     * Returns the project lifecycle status.
     */
    public function getStatus(): ProjectStatus
    {
        return $this->status;
    }

    /**
     * Returns the current working draft, if one exists.
     */
    public function getCurrentDraft(): ?ProjectDraft
    {
        return $this->currentDraft;
    }

    /**
     * Returns the project creation timestamp.
     */
    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    /**
     * Returns the last project modification timestamp.
     */
    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /**
     * Starts a new working draft for an active project.
     *
     * Only one active draft is permitted per project. A discarded draft
     * may be replaced by a new one.
     *
     * The new draft starts from the currently published project properties.
     * Restoring the last published structure tree will be connected to the
     * immutable revision snapshot mechanism in Step 15.4.
     *
     * @throws ProjectDomainException When the project is not active or
     *                                already has an active draft.
     */
    public function startDraft(): ProjectDraft
    {
        if (!$this->status->canCreateDraft()) {
            throw new ProjectDomainException('An archived project cannot create a new working draft.');
        }

        if ($this->status !== ProjectStatus::ACTIVE) {
            throw new ProjectDomainException('A new working draft can only be started for an active project.');
        }

        if ($this->currentDraft?->isEditable()) {
            throw new ProjectDomainException('The project already has an active working draft.');
        }

        $this->currentDraft = new ProjectDraft($this->id, $this->name, $this->description, $this->typeCode, $this->metadata);

        $this->touch();

        return $this->currentDraft;
    }

    /**
     * Activates a draft project.
     *
     * The project must first have its initial draft published. Publication
     * and revision creation will be implemented in Step 15.4.
     *
     * @throws ProjectDomainException When the project cannot be activated.
     */
    public function activate(): void
    {
        if (!$this->status->canActivate()) {
            throw new ProjectDomainException('The project cannot be activated from its current lifecycle state.');
        }

        if ($this->currentDraft?->isEditable()) {
            throw new ProjectDomainException('The initial working draft must be published before activation.');
        }

        $this->status = ProjectStatus::ACTIVE;
        $this->touch();
    }

    /**
     * Archives the project.
     *
     * Archiving is independent of the lifecycle of devices belonging
     * to the project. It does not delete, deactivate, or modify devices.
     *
     * An active working draft is discarded before the project is archived.
     *
     * @throws ProjectDomainException When the project is already archived.
     */
    public function archive(): void
    {
        if (!$this->status->canArchive()) {
            throw new ProjectDomainException('The project is already archived.');
        }

        if ($this->currentDraft?->isEditable()) {
            $this->currentDraft->discard();
        }

        $this->status = ProjectStatus::ARCHIVED;
        $this->touch();
    }

    /**
     * Discards the current working draft.
     *
     * The draft remains associated with the project so its state can be
     * inspected. A new draft may subsequently replace it when the project
     * is active.
     *
     * @throws ProjectDomainException When no active draft exists.
     */
    public function discardCurrentDraft(): void
    {
        if ($this->currentDraft === null || !$this->currentDraft->isEditable()) {
            throw new ProjectDomainException('The project does not have an active working draft.');
        }

        $this->currentDraft->discard();
        $this->touch();
    }

    /**
     * Publishes the current working draft using an immutable revision.
     *
     * The revision must:
     * - Belong to this project.
     * - Have the next sequential revision number.
     * - Reference the current revision as its predecessor.
     * - Contain the same project-owned draft data as the current working copy.
     *
     * Configuration snapshot data may additionally be included in the revision.
     * It is validated and supplied by the application integration layer.
     *
     * Revision persistence and this aggregate update must occur in the same
     * database transaction.
     *
     * @throws ProjectDomainException When the revision does not match the
     *                                current project or draft.
     */
    public function publishDraft(ProjectRevision $revision): void
    {
        $draft = $this->currentDraft;

        if ($draft === null || !$draft->isEditable()) {
            throw new ProjectDomainException(
                'The project does not have an active working draft to publish.'
            );
        }

        if ($revision->getProjectId() !== $this->id) {
            throw new ProjectDomainException(
                'The revision does not belong to this project.'
            );
        }

        if ($revision->getRevisionNumber() !== $this->revisionNumber + 1) {
            throw new ProjectDomainException(
                'The revision number is not the next expected project revision.'
            );
        }

        if ($revision->getPreviousRevisionId() !== $this->currentRevisionId) {
            throw new ProjectDomainException(
                'The revision does not reference the current project revision.'
            );
        }

        if (!$revision->verifyIntegrity()) {
            throw new ProjectDomainException(
                'The revision snapshot failed its integrity verification.'
            );
        }

        $expectedSnapshot = ProjectRevisionSnapshot::fromDraft($draft)->toArray();
        $actualSnapshot = $revision->getSnapshot()->toArray();

        if (($actualSnapshot['project'] ?? null) !== $expectedSnapshot['project'] || ($actualSnapshot['structure'] ?? null) !== $expectedSnapshot['structure']) {
            throw new ProjectDomainException(
                'The revision does not contain the current draft project data.'
            );
        }

        $this->name = $draft->getName();
        $this->description = $draft->getDescription();
        $this->typeCode = $draft->getTypeCode();
        $this->metadata = $draft->getMetadata();

        $draft->discard();

        $this->currentRevisionId = $revision->getId();
        $this->revisionNumber = $revision->getRevisionNumber();

        $this->touch();
    }

    /**
     * Updates the project modification timestamp.
     */
    private function touch(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }
}
