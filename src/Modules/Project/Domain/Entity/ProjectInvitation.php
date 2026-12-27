<?php

declare(strict_types=1);

namespace App\Modules\Project\Domain\Entity;

use App\Modules\Project\Domain\Enum\ProjectInvitationStatus;
use App\Modules\Project\Domain\Enum\ProjectMemberRole;
use DomainException;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

/**
 * Represents an invitation to join a project.
 *
 * The recipient is identified by email until the invitation is accepted.
 * Only a cryptographic hash of the invitation token is persisted.
 */
#[ORM\Entity]
#[ORM\Table(name: 'project_invitations')]
#[ORM\UniqueConstraint(name: 'uniq_project_invitation_token', columns: ['token_hash'])]
#[ORM\Index(name: 'idx_project_invitation_project', columns: ['project_id'])]
#[ORM\Index(name: 'idx_project_invitation_email', columns: ['email'])]
#[ORM\Index(name: 'idx_project_invitation_status', columns: ['status'])]
class ProjectInvitation
{
    #[ORM\Id]
    #[ORM\Column(type: 'guid')]
    private string $id;

    #[ORM\ManyToOne(targetEntity: Project::class)]
    #[ORM\JoinColumn(name: 'project_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private Project $project;

    #[ORM\Column(length: 254)]
    private string $email;

    #[ORM\Column(name: 'invited_by_user_id', type: 'guid')]
    private string $invitedByUserId;

    #[ORM\Column(type: 'string', length: 20, enumType: ProjectMemberRole::class)]
    private ProjectMemberRole $role;

    #[ORM\Column(name: 'token_hash', length: 64, unique: true)]
    private string $tokenHash;

    #[ORM\Column(type: 'string', length: 20, enumType: ProjectInvitationStatus::class)]
    private ProjectInvitationStatus $status;

    #[ORM\Column(name: 'expires_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $expiresAt;

    #[ORM\Column(name: 'accepted_by_user_id', type: 'guid', nullable: true)]
    private ?string $acceptedByUserId = null;

    #[ORM\Column(name: 'accepted_at', type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $acceptedAt = null;

    #[ORM\Column(name: 'revoked_at', type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $revokedAt = null;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    /**
     * Creates a pending project invitation.
     *
     * @param Project $project Project receiving the invitee.
     * @param string $email Recipient email address.
     * @param string $invitedByUserId UUID of the inviting user.
     * @param ProjectMemberRole $role Role offered to the invitee.
     * @param string $tokenHash SHA-256 hash of the raw invitation token.
     * @param \DateTimeImmutable $expiresAt Invitation expiry.
     *
     * @throws DomainException If an identifier, email, token hash, or expiry
     *                         value is invalid.
     */
    public function __construct(Project $project, string $email, string $invitedByUserId, ProjectMemberRole $role, string $tokenHash, \DateTimeImmutable $expiresAt,) {

        $email = mb_strtolower(trim($email));
        $invitedByUserId = strtolower(trim($invitedByUserId));

        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 254) {
            throw new DomainException('The invitation email address is invalid.');
        }

        if (!Uuid::isValid($invitedByUserId)) {
            throw new DomainException('The inviting user ID must be a valid UUID.');
        }

        if (strtolower($project->getOwnerId()) === $invitedByUserId) {
            // The owner may invite others, so this is deliberately allowed.
        }

        if (!preg_match('/^[a-f0-9]{64}$/', $tokenHash)) {
            throw new DomainException('The invitation token hash is invalid.');
        }

        if ($expiresAt <= new \DateTimeImmutable()) {
            throw new DomainException('The invitation expiry must be in the future.');
        }

        $this->id = Uuid::v7()->toRfc4122();
        $this->project = $project;
        $this->email = $email;
        $this->invitedByUserId = $invitedByUserId;
        $this->role = $role;
        $this->tokenHash = $tokenHash;
        $this->status = ProjectInvitationStatus::PENDING;
        $this->expiresAt = $expiresAt;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getProject(): Project
    {
        return $this->project;
    }

    public function getProjectId(): string
    {
        return $this->project->getId();
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function getInvitedByUserId(): string
    {
        return $this->invitedByUserId;
    }

    public function getRole(): ProjectMemberRole
    {
        return $this->role;
    }

    public function getTokenHash(): string
    {
        return $this->tokenHash;
    }

    public function getStatus(): ProjectInvitationStatus
    {
        return $this->status;
    }

    public function getExpiresAt(): \DateTimeImmutable
    {
        return $this->expiresAt;
    }

    public function getAcceptedByUserId(): ?string
    {
        return $this->acceptedByUserId;
    }

    public function getAcceptedAt(): ?\DateTimeImmutable
    {
        return $this->acceptedAt;
    }

    public function getRevokedAt(): ?\DateTimeImmutable
    {
        return $this->revokedAt;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    /**
     * Determines whether the invitation is still pending and usable.
     */
    public function isUsable(?\DateTimeImmutable $now = null): bool
    {
        $now ??= new \DateTimeImmutable();

        return $this->status === ProjectInvitationStatus::PENDING && $this->expiresAt > $now;
    }

    /**
     * Marks an expired pending invitation as expired.
     */
    public function markExpired(?\DateTimeImmutable $now = null): void
    {
        $now ??= new \DateTimeImmutable();

        if ($this->status !== ProjectInvitationStatus::PENDING) {
            return;
        }

        if ($this->expiresAt > $now) {
            throw new DomainException('The invitation has not expired.');
        }

        $this->status = ProjectInvitationStatus::EXPIRED;
    }

    /**
     * Accepts the invitation for the authenticated recipient.
     *
     * @param string $userId UUID of the accepting user.
     * @param string $verifiedEmail Verified email address of that user.
     *
     * @throws DomainException If the invitation is unusable or the account
     *                         email does not match the invited address.
     */
    public function accept(string $userId, string $verifiedEmail, ?\DateTimeImmutable $now = null,): void {
        $now ??= new \DateTimeImmutable();

        if (!$this->isUsable($now)) {
            if ($this->status === ProjectInvitationStatus::PENDING && $this->expiresAt <= $now) {
                $this->status = ProjectInvitationStatus::EXPIRED;
            }

            throw new DomainException('This project invitation is no longer valid.');
        }

        $userId = strtolower(trim($userId));
        $verifiedEmail = mb_strtolower(trim($verifiedEmail));

        if (!Uuid::isValid($userId)) {
            throw new DomainException('The accepting user ID is invalid.');
        }

        if (!hash_equals($this->email, $verifiedEmail)) {
            throw new DomainException('The invitation must be accepted using the invited email address.');
        }

        $this->acceptedByUserId = $userId;
        $this->acceptedAt = $now;
        $this->status = ProjectInvitationStatus::ACCEPTED;
    }

    /**
     * Revokes a pending invitation.
     *
     * @throws DomainException If the invitation is not pending.
     */
    public function revoke(?\DateTimeImmutable $now = null): void
    {
        if ($this->status !== ProjectInvitationStatus::PENDING) {
            throw new DomainException('Only pending invitations can be revoked.');
        }

        $now ??= new \DateTimeImmutable();

        $this->status = ProjectInvitationStatus::REVOKED;
        $this->revokedAt = $now;
    }
}
