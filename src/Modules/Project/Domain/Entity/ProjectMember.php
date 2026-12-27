<?php

declare(strict_types=1);

namespace App\Modules\Project\Domain\Entity;

use App\Modules\Project\Domain\Enum\ProjectMemberRole;
use App\Modules\Project\Domain\Enum\ProjectMemberStatus;
use DomainException;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

/**
 * Represents a user's membership in a project.
 *
 * The project relationship is internal to the Project module. The user
 * identifier is stored as a scalar UUID to preserve module boundaries.
 */
#[ORM\Entity]
#[ORM\Table(name: 'project_members')]
#[ORM\UniqueConstraint(
    name: 'uniq_project_member_user',
    columns: ['project_id', 'user_id']
)]
#[ORM\Index(name: 'idx_project_member_user', columns: ['user_id'])]
#[ORM\Index(name: 'idx_project_member_status', columns: ['status'])]
class ProjectMember
{
    /**
     * Unique membership identifier.
     */
    #[ORM\Id]
    #[ORM\Column(type: 'guid')]
    private string $id;

    /**
     * Project to which this membership belongs.
     */
    #[ORM\ManyToOne(targetEntity: Project::class)]
    #[ORM\JoinColumn(
        name: 'project_id',
        referencedColumnName: 'id',
        nullable: false,
        onDelete: 'CASCADE'
    )]
    private Project $project;

    /**
     * UUID of the member in the User module.
     */
    #[ORM\Column(name: 'user_id', type: 'guid')]
    private string $userId;

    /**
     * Permissions granted to the member.
     */
    #[ORM\Column(
        type: 'string',
        length: 20,
        enumType: ProjectMemberRole::class
    )]
    private ProjectMemberRole $role;

    /**
     * Current membership status.
     */
    #[ORM\Column(
        type: 'string',
        length: 20,
        enumType: ProjectMemberStatus::class
    )]
    private ProjectMemberStatus $status;

    /**
     * Date when the membership was created.
     */
    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    /**
     * Date when the membership was last modified.
     */
    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $updatedAt;

    /**
     * Creates a project membership.
     *
     * @param Project $project The project receiving the member.
     * @param string $userId The member's User UUID.
     * @param ProjectMemberRole $role The permissions assigned to the member.
     *
     * @throws DomainException If the user identifier is invalid or the
     *                         project owner is added as a regular member.
     */
    public function __construct(
        Project $project,
        string $userId,
        ProjectMemberRole $role,
    ) {
        $normalizedUserId = strtolower(trim($userId));

        if (!Uuid::isValid($normalizedUserId)) {
            throw new DomainException('The project member user ID must be a valid UUID.');
        }

        if ($normalizedUserId === strtolower($project->getOwnerId())) {
            throw new DomainException('The project owner must not be added as a regular member.');
        }

        $now = new \DateTimeImmutable();

        $this->id = Uuid::v7()->toRfc4122();
        $this->project = $project;
        $this->userId = $normalizedUserId;
        $this->role = $role;
        $this->status = ProjectMemberStatus::ACTIVE;
        $this->createdAt = $now;
        $this->updatedAt = $now;
    }

    /**
     * Returns the membership identifier.
     */
    public function getId(): string
    {
        return $this->id;
    }

    /**
     * Returns the associated project.
     */
    public function getProject(): Project
    {
        return $this->project;
    }

    /**
     * Returns the project identifier.
     */
    public function getProjectId(): string
    {
        return $this->project->getId();
    }

    /**
     * Returns the member's User UUID.
     */
    public function getUserId(): string
    {
        return $this->userId;
    }

    /**
     * Returns the member's role.
     */
    public function getRole(): ProjectMemberRole
    {
        return $this->role;
    }

    /**
     * Returns the membership status.
     */
    public function getStatus(): ProjectMemberStatus
    {
        return $this->status;
    }

    /**
     * Checks whether the membership is active.
     */
    public function isActive(): bool
    {
        return $this->status === ProjectMemberStatus::ACTIVE;
    }

    /**
     * Changes the member's role.
     *
     * @throws DomainException If the membership has been revoked.
     */
    public function changeRole(ProjectMemberRole $role): void
    {
        $this->assertActive();

        if ($this->role === $role) {
            return;
        }

        $this->role = $role;
        $this->touch();
    }

    /**
     * Revokes the membership.
     */
    public function revoke(): void
    {
        if (!$this->isActive()) {
            return;
        }

        $this->status = ProjectMemberStatus::REVOKED;
        $this->touch();
    }

    /**
     * Reactivates a previously revoked membership.
     */
    public function reactivate(): void
    {
        if ($this->isActive()) {
            return;
        }

        $this->status = ProjectMemberStatus::ACTIVE;
        $this->touch();
    }

    /**
     * Returns the creation timestamp.
     */
    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    /**
     * Returns the last modification timestamp.
     */
    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /**
     * Ensures that an operation is performed on an active membership.
     *
     * @throws DomainException If the membership is revoked.
     */
    private function assertActive(): void
    {
        if (!$this->isActive()) {
            throw new DomainException('A revoked project membership cannot be modified.');
        }
    }

    /**
     * Updates the modification timestamp.
     */
    private function touch(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }
}
