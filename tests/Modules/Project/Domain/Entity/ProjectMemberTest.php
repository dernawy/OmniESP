<?php

declare(strict_types=1);

namespace App\Tests\Modules\Project\Domain\Entity;

use App\Modules\Project\Domain\Entity\Project;
use App\Modules\Project\Domain\Entity\ProjectMember;
use App\Modules\Project\Domain\Enum\ProjectMemberRole;
use App\Modules\Project\Domain\Enum\ProjectMemberStatus;
use App\Modules\Project\Domain\ValueObject\ProjectDescription;
use App\Modules\Project\Domain\ValueObject\ProjectMetadata;
use App\Modules\Project\Domain\ValueObject\ProjectName;
use App\Modules\Project\Domain\ValueObject\ProjectTypeCode;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class ProjectMemberTest extends TestCase
{
    private string $ownerId;

    private string $memberId;

    private Project $project;

    protected function setUp(): void
    {
        $this->ownerId = Uuid::v7()->toRfc4122();
        $this->memberId = Uuid::v7()->toRfc4122();

        $this->project = Project::create(
            $this->ownerId,
            new ProjectName('Test Project'),
            new ProjectDescription('Initial description'),
            new ProjectTypeCode('internet-radio'),
            new ProjectMetadata()
        );
    }

    public function testItCreatesAnActiveProjectMember(): void
    {
        $member = new ProjectMember(
            $this->project,
            $this->memberId,
            ProjectMemberRole::EDITOR
        );

        self::assertTrue($member->isActive());
        self::assertSame(ProjectMemberStatus::ACTIVE, $member->getStatus());
        self::assertSame(ProjectMemberRole::EDITOR, $member->getRole());
        self::assertSame($this->memberId, $member->getUserId());
        self::assertSame($this->project->getId(), $member->getProjectId());
        self::assertInstanceOf(Uuid::class, Uuid::fromString($member->getId()));
    }

    public function testItNormalizesTheMemberUserId(): void
    {
        $memberId = strtoupper($this->memberId);

        $member = new ProjectMember(
            $this->project,
            $memberId,
            ProjectMemberRole::VIEWER
        );

        self::assertSame(strtolower($memberId), $member->getUserId());
    }

    public function testItRejectsAnInvalidMemberUserId(): void
    {
        $this->expectException(\DomainException::class);

        new ProjectMember(
            $this->project,
            'invalid-user-id',
            ProjectMemberRole::VIEWER
        );
    }

    public function testItRejectsAddingTheProjectOwnerAsARegularMember(): void
    {
        $this->expectException(\DomainException::class);

        new ProjectMember(
            $this->project,
            strtoupper($this->ownerId),
            ProjectMemberRole::ADMIN
        );
    }

    public function testItChangesTheMemberRole(): void
    {
        $member = new ProjectMember(
            $this->project,
            $this->memberId,
            ProjectMemberRole::VIEWER
        );

        $member->changeRole(ProjectMemberRole::EDITOR);

        self::assertSame(ProjectMemberRole::EDITOR, $member->getRole());
        self::assertTrue($member->isActive());
    }

    public function testItCanChangeTheMemberRoleToAdministrator(): void
    {
        $member = new ProjectMember(
            $this->project,
            $this->memberId,
            ProjectMemberRole::EDITOR
        );

        $member->changeRole(ProjectMemberRole::ADMIN);

        self::assertSame(ProjectMemberRole::ADMIN, $member->getRole());
    }

    public function testItRevokesAnActiveMembership(): void
    {
        $member = new ProjectMember(
            $this->project,
            $this->memberId,
            ProjectMemberRole::EDITOR
        );

        $member->revoke();

        self::assertFalse($member->isActive());
        self::assertSame(ProjectMemberStatus::REVOKED, $member->getStatus());
    }

    public function testRevokingAnAlreadyRevokedMembershipIsIdempotent(): void
    {
        $member = new ProjectMember(
            $this->project,
            $this->memberId,
            ProjectMemberRole::EDITOR
        );

        $member->revoke();
        $member->revoke();

        self::assertSame(ProjectMemberStatus::REVOKED, $member->getStatus());
        self::assertFalse($member->isActive());
    }

    public function testItReactivatesARevokedMembership(): void
    {
        $member = new ProjectMember(
            $this->project,
            $this->memberId,
            ProjectMemberRole::EDITOR
        );

        $member->revoke();
        $member->reactivate();

        self::assertTrue($member->isActive());
        self::assertSame(ProjectMemberStatus::ACTIVE, $member->getStatus());
    }

    public function testReactivatingAnActiveMembershipIsIdempotent(): void
    {
        $member = new ProjectMember(
            $this->project,
            $this->memberId,
            ProjectMemberRole::EDITOR
        );

        $member->reactivate();

        self::assertTrue($member->isActive());
        self::assertSame(ProjectMemberStatus::ACTIVE, $member->getStatus());
    }

    public function testItRejectsChangingTheRoleOfARevokedMembership(): void
    {
        $member = new ProjectMember(
            $this->project,
            $this->memberId,
            ProjectMemberRole::EDITOR
        );

        $member->revoke();

        $this->expectException(\DomainException::class);

        $member->changeRole(ProjectMemberRole::ADMIN);
    }

    public function testItCanChangeTheRoleAgainAfterReactivation(): void
    {
        $member = new ProjectMember(
            $this->project,
            $this->memberId,
            ProjectMemberRole::VIEWER
        );

        $member->revoke();
        $member->reactivate();
        $member->changeRole(ProjectMemberRole::ADMIN);

        self::assertTrue($member->isActive());
        self::assertSame(ProjectMemberRole::ADMIN, $member->getRole());
    }

    public function testItExposesItsCreationAndUpdateTimestamps(): void
    {
        $member = new ProjectMember(
            $this->project,
            $this->memberId,
            ProjectMemberRole::EDITOR
        );

        self::assertInstanceOf(\DateTimeImmutable::class, $member->getCreatedAt());
        self::assertInstanceOf(\DateTimeImmutable::class, $member->getUpdatedAt());
    }
}
