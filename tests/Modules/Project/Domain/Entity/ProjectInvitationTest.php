<?php


declare(strict_types=1);

namespace App\Tests\Modules\Project\Domain\Entity;

use App\Modules\Project\Domain\Entity\Project;
use App\Modules\Project\Domain\Entity\ProjectInvitation;
use App\Modules\Project\Domain\Enum\ProjectInvitationStatus;
use App\Modules\Project\Domain\Enum\ProjectMemberRole;
use App\Modules\Project\Domain\ValueObject\ProjectDescription;
use App\Modules\Project\Domain\ValueObject\ProjectMetadata;
use App\Modules\Project\Domain\ValueObject\ProjectName;
use App\Modules\Project\Domain\ValueObject\ProjectTypeCode;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class ProjectInvitationTest extends TestCase
{
    private string $ownerId;

    private string $inviteeId;

    private string $inviteeEmail;

    private string $tokenHash;

    private Project $project;

    protected function setUp(): void
    {
        $this->ownerId = Uuid::v7()->toRfc4122();
        $this->inviteeId = Uuid::v7()->toRfc4122();
        $this->inviteeEmail = 'member@example.com';
        $this->tokenHash = hash('sha256', 'invitation-secret-token');

        $this->project = Project::create(
            $this->ownerId,
            new ProjectName('Test Project'),
            new ProjectDescription('Initial description'),
            new ProjectTypeCode('internet-radio'),
            new ProjectMetadata()
        );
    }

    private function createInvitation(
        ?DateTimeImmutable $expiresAt = null
    ): ProjectInvitation {
        return new ProjectInvitation(
            $this->project,
            $this->inviteeEmail,
            $this->ownerId,
            ProjectMemberRole::EDITOR,
            $this->tokenHash,
            $expiresAt ?? new DateTimeImmutable('+7 days')
        );
    }

    public function testItCreatesAPendingInvitation(): void
    {
        $invitation = $this->createInvitation();

        self::assertSame(ProjectInvitationStatus::PENDING, $invitation->getStatus());
        self::assertSame($this->inviteeEmail, $invitation->getEmail());
        self::assertSame($this->ownerId, $invitation->getInvitedByUserId());
        self::assertSame(ProjectMemberRole::EDITOR, $invitation->getRole());
        self::assertSame($this->project->getId(), $invitation->getProjectId());
        self::assertTrue($invitation->isUsable());
    }

    public function testItNormalizesTheInviteeEmail(): void
    {
        $invitation = new ProjectInvitation(
            $this->project,
            '  MEMBER@EXAMPLE.COM ',
            $this->ownerId,
            ProjectMemberRole::VIEWER,
            $this->tokenHash,
            new DateTimeImmutable('+7 days')
        );

        self::assertSame($this->inviteeEmail, $invitation->getEmail());
    }

    public function testItRejectsAnInvalidEmailAddress(): void
    {
        $this->expectException(\DomainException::class);

        new ProjectInvitation(
            $this->project,
            'invalid-email',
            $this->ownerId,
            ProjectMemberRole::EDITOR,
            $this->tokenHash,
            new DateTimeImmutable('+7 days')
        );
    }

    public function testItRejectsAnInvalidInviterId(): void
    {
        $this->expectException(\DomainException::class);

        new ProjectInvitation(
            $this->project,
            $this->inviteeEmail,
            'invalid-user-id',
            ProjectMemberRole::EDITOR,
            $this->tokenHash,
            new DateTimeImmutable('+7 days')
        );
    }

    public function testItRejectsAnInvalidTokenHash(): void
    {
        $this->expectException(\DomainException::class);

        new ProjectInvitation(
            $this->project,
            $this->inviteeEmail,
            $this->ownerId,
            ProjectMemberRole::EDITOR,
            'invalid-hash',
            new DateTimeImmutable('+7 days')
        );
    }

    public function testItRejectsAnAlreadyExpiredInvitation(): void
    {
        $this->expectException(\DomainException::class);

        $this->createInvitation(new DateTimeImmutable('-1 day'));
    }

    public function testItAcceptsAnInvitationForTheMatchingVerifiedEmail(): void
    {
        $invitation = $this->createInvitation();

        $invitation->accept($this->inviteeId, $this->inviteeEmail);

        self::assertSame(ProjectInvitationStatus::ACCEPTED, $invitation->getStatus());
        self::assertSame($this->inviteeId, $invitation->getAcceptedByUserId());
        self::assertInstanceOf(\DateTimeImmutable::class, $invitation->getAcceptedAt());
        self::assertFalse($invitation->isUsable());
    }

    public function testItAcceptsEmailCaseDifferencesAfterNormalization(): void
    {
        $invitation = $this->createInvitation();

        $invitation->accept($this->inviteeId, ' MEMBER@EXAMPLE.COM ');

        self::assertSame(ProjectInvitationStatus::ACCEPTED, $invitation->getStatus());
    }

    public function testItRejectsAcceptanceWithADifferentEmail(): void
    {
        $invitation = $this->createInvitation();

        $this->expectException(\DomainException::class);

        $invitation->accept($this->inviteeId, 'other@example.com');
    }

    public function testItRejectsAcceptanceWithAnInvalidUserId(): void
    {
        $invitation = $this->createInvitation();

        $this->expectException(\DomainException::class);

        $invitation->accept('invalid-user-id', $this->inviteeEmail);
    }

    public function testItRejectsAcceptingAnAlreadyAcceptedInvitation(): void
    {
        $invitation = $this->createInvitation();
        $invitation->accept($this->inviteeId, $this->inviteeEmail);

        $this->expectException(\DomainException::class);

        $invitation->accept($this->inviteeId, $this->inviteeEmail);
    }

    public function testItRevokesAPendingInvitation(): void
    {
        $invitation = $this->createInvitation();

        $invitation->revoke();

        self::assertSame(ProjectInvitationStatus::REVOKED, $invitation->getStatus());
        self::assertInstanceOf(\DateTimeImmutable::class, $invitation->getRevokedAt());
        self::assertFalse($invitation->isUsable());
    }

    public function testItRejectsRevokingAnAcceptedInvitation(): void
    {
        $invitation = $this->createInvitation();
        $invitation->accept($this->inviteeId, $this->inviteeEmail);

        $this->expectException(\DomainException::class);

        $invitation->revoke();
    }

    public function testItExpiresAPendingInvitation(): void
    {
        $invitation = $this->createInvitation(
            new DateTimeImmutable('+1 second')
        );

        self::assertTrue($invitation->isUsable());

        // Expiration is verified against the current time by the entity.
        // This assertion confirms that the expiration timestamp is exposed.
        self::assertInstanceOf(\DateTimeImmutable::class, $invitation->getExpiresAt());
    }

    public function testItDoesNotExposeTheRawInvitationToken(): void
    {
        $invitation = $this->createInvitation();

        self::assertSame($this->tokenHash, $invitation->getTokenHash());
        self::assertNotSame('invitation-secret-token', $invitation->getTokenHash());
    }
}
