<?php

declare(strict_types=1);

namespace App\Tests\Modules\Project\Application\Service;

use App\Modules\Project\Application\Contract\ProjectMemberReferenceValidatorInterface;
use App\Modules\Project\Application\Service\ProjectAccessAuthorizationService;
use App\Modules\Project\Application\Service\ProjectMembershipManagementService;
use App\Modules\Project\Domain\Entity\Project;
use App\Modules\Project\Domain\Entity\ProjectMember;
use App\Modules\Project\Domain\Enum\ProjectMemberRole;
use App\Modules\Project\Domain\Repository\ProjectMemberRepositoryInterface;
use App\Modules\Project\Domain\Repository\ProjectRepositoryInterface;
use App\Modules\Project\Domain\ValueObject\ProjectDescription;
use App\Modules\Project\Domain\ValueObject\ProjectMetadata;
use App\Modules\Project\Domain\ValueObject\ProjectName;
use App\Modules\Project\Domain\ValueObject\ProjectTypeCode;
use DomainException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class ProjectMembershipManagementServiceTest extends TestCase
{
    private string $ownerId;
    private string $memberUserId;
    private Project $project;

    protected function setUp(): void
    {
        $this->ownerId = Uuid::v4()->toRfc4122();
        $this->memberUserId = Uuid::v4()->toRfc4122();

        $this->project = Project::create(
            $this->ownerId,
            new ProjectName('Test project'),
            new ProjectDescription('Project description'),
            new ProjectTypeCode('internet-radio'),
            new ProjectMetadata([])
        );
    }

    public function testItAddsANewMember(): void
    {
        $dependencies = $this->createDependencies();

        $dependencies['projectRepository']
            ->expects(self::atLeastOnce())
            ->method('findById')
            ->with($this->project->getId())
            ->willReturn($this->project);

        $dependencies['memberRepository']
            ->expects(self::once())
            ->method('findByProjectAndUser')
            ->with($this->project->getId(), $this->memberUserId)
            ->willReturn(null);

        $dependencies['userValidator']
            ->expects(self::once())
            ->method('assertEligibleForProjectMembership')
            ->with($this->memberUserId);

        $dependencies['memberRepository']
            ->expects(self::once())
            ->method('save')
            ->with(self::callback(
                fn (ProjectMember $member): bool =>
                    $member->getProjectId() === $this->project->getId()
                    && $member->getUserId() === $this->memberUserId
                    && $member->getRole() === ProjectMemberRole::EDITOR
                    && $member->isActive()
            ));

        $service = $this->createService($dependencies);

        $member = $service->addMember(
            $this->project->getId(),
            $this->ownerId,
            $this->memberUserId,
            ProjectMemberRole::EDITOR
        );

        self::assertInstanceOf(ProjectMember::class, $member);
        self::assertSame($this->memberUserId, $member->getUserId());
        self::assertSame(ProjectMemberRole::EDITOR, $member->getRole());
        self::assertTrue($member->isActive());
    }

    public function testItRejectsAddingAnAlreadyActiveMember(): void
    {
        $dependencies = $this->createDependencies();
        $existingMember = new ProjectMember(
            $this->project,
            $this->memberUserId,
            ProjectMemberRole::VIEWER
        );

        $dependencies['projectRepository']
            ->method('findById')
            ->willReturn($this->project);

        $dependencies['memberRepository']
            ->expects(self::once())
            ->method('findByProjectAndUser')
            ->with($this->project->getId(), $this->memberUserId)
            ->willReturn($existingMember);

        $dependencies['userValidator']
            ->expects(self::once())
            ->method('assertEligibleForProjectMembership');

        $dependencies['memberRepository']
            ->expects(self::never())
            ->method('save');

        $this->expectException(DomainException::class);

        $this->createService($dependencies)->addMember(
            $this->project->getId(),
            $this->ownerId,
            $this->memberUserId,
            ProjectMemberRole::EDITOR
        );
    }

    public function testItReactivatesAnExistingRevokedMemberWhenAddingThemAgain(): void
    {
        $dependencies = $this->createDependencies();

        $existingMember = new ProjectMember(
            $this->project,
            $this->memberUserId,
            ProjectMemberRole::VIEWER
        );

        $existingMember->revoke();

        $dependencies['projectRepository']
            ->method('findById')
            ->willReturn($this->project);

        $dependencies['memberRepository']
            ->expects(self::once())
            ->method('findByProjectAndUser')
            ->with($this->project->getId(), $this->memberUserId)
            ->willReturn($existingMember);

        $dependencies['userValidator']
            ->expects(self::once())
            ->method('assertEligibleForProjectMembership')
            ->with($this->memberUserId);

        $dependencies['memberRepository']
            ->expects(self::once())
            ->method('save')
            ->with($existingMember);

        $member = $this->createService($dependencies)->addMember(
            $this->project->getId(),
            $this->ownerId,
            $this->memberUserId,
            ProjectMemberRole::EDITOR
        );

        self::assertSame($existingMember, $member);
        self::assertTrue($member->isActive());
        self::assertSame(ProjectMemberRole::EDITOR, $member->getRole());
    }

    public function testItChangesAMemberRole(): void
    {
        $dependencies = $this->createDependencies();

        $member = new ProjectMember(
            $this->project,
            $this->memberUserId,
            ProjectMemberRole::VIEWER
        );

        $dependencies['projectRepository']
            ->method('findById')
            ->willReturn($this->project);

        $dependencies['memberRepository']
            ->expects(self::once())
            ->method('findById')
            ->with($member->getId())
            ->willReturn($member);

        $dependencies['memberRepository']
            ->expects(self::once())
            ->method('save')
            ->with($member);

        $this->createService($dependencies)->changeMemberRole(
            $this->project->getId(),
            $this->ownerId,
            $member->getId(),
            ProjectMemberRole::ADMIN
        );

        self::assertSame(ProjectMemberRole::ADMIN, $member->getRole());
    }

    public function testItRevokesAMember(): void
    {
        $dependencies = $this->createDependencies();

        $member = new ProjectMember(
            $this->project,
            $this->memberUserId,
            ProjectMemberRole::EDITOR
        );

        $dependencies['projectRepository']
            ->method('findById')
            ->willReturn($this->project);

        $dependencies['memberRepository']
            ->expects(self::once())
            ->method('findById')
            ->with($member->getId())
            ->willReturn($member);

        $dependencies['memberRepository']
            ->expects(self::once())
            ->method('save')
            ->with($member);

        $this->createService($dependencies)->revokeMember(
            $this->project->getId(),
            $this->ownerId,
            $member->getId()
        );

        self::assertFalse($member->isActive());
    }

    public function testItReactivatesARevokedMember(): void
    {
        $dependencies = $this->createDependencies();

        $member = new ProjectMember(
            $this->project,
            $this->memberUserId,
            ProjectMemberRole::EDITOR
        );

        $member->revoke();

        $dependencies['projectRepository']
            ->method('findById')
            ->willReturn($this->project);

        $dependencies['memberRepository']
            ->expects(self::once())
            ->method('findById')
            ->with($member->getId())
            ->willReturn($member);

        $dependencies['userValidator']
            ->expects(self::once())
            ->method('assertEligibleForProjectMembership')
            ->with($this->memberUserId);

        $dependencies['memberRepository']
            ->expects(self::once())
            ->method('save')
            ->with($member);

        $this->createService($dependencies)->reactivateMember(
            $this->project->getId(),
            $this->ownerId,
            $member->getId()
        );

        self::assertTrue($member->isActive());
    }

    public function testItRejectsChangingAMembershipFromAnotherProject(): void
    {
        $dependencies = $this->createDependencies();

        $otherProject = Project::create(
            Uuid::v4()->toRfc4122(),
            new ProjectName('Another project'),
            new ProjectDescription('Another description'),
            new ProjectTypeCode('internet-radio'),
            new ProjectMetadata([])
        );

        $member = new ProjectMember(
            $otherProject,
            $this->memberUserId,
            ProjectMemberRole::EDITOR
        );

        $dependencies['projectRepository']
            ->method('findById')
            ->willReturn($this->project);

        $dependencies['memberRepository']
            ->expects(self::once())
            ->method('findById')
            ->with($member->getId())
            ->willReturn($member);

        $dependencies['memberRepository']
            ->expects(self::never())
            ->method('save');

        $this->expectException(DomainException::class);

        $this->createService($dependencies)->changeMemberRole(
            $this->project->getId(),
            $this->ownerId,
            $member->getId(),
            ProjectMemberRole::ADMIN
        );
    }

    public function testItListsProjectMembers(): void
    {
        $dependencies = $this->createDependencies();

        $members = [
            new ProjectMember(
                $this->project,
                $this->memberUserId,
                ProjectMemberRole::VIEWER
            ),
        ];

        $dependencies['projectRepository']
            ->expects(self::once())
            ->method('findById')
            ->with($this->project->getId())
            ->willReturn($this->project);

        $dependencies['memberRepository']
            ->expects(self::once())
            ->method('findByProject')
            ->with($this->project->getId())
            ->willReturn($members);

        $result = $this->createService($dependencies)->listMembers(
            $this->project->getId(),
            $this->ownerId
        );

        self::assertSame($members, $result);
    }

    public function testItRejectsAnInvalidMemberIdentifier(): void
    {
        $dependencies = $this->createDependencies();

        $dependencies['projectRepository']
            ->method('findById')
            ->willReturn($this->project);

        $this->expectException(DomainException::class);

        $this->createService($dependencies)->addMember(
            $this->project->getId(),
            $this->ownerId,
            'invalid-user-id',
            ProjectMemberRole::VIEWER
        );
    }

    public function testItRejectsReactivatingAnIneligibleUser(): void
    {
        $dependencies = $this->createDependencies();

        $member = new ProjectMember(
            $this->project,
            $this->memberUserId,
            ProjectMemberRole::VIEWER
        );

        $member->revoke();

        $dependencies['projectRepository']
            ->method('findById')
            ->willReturn($this->project);

        $dependencies['memberRepository']
            ->method('findById')
            ->with($member->getId())
            ->willReturn($member);

        $dependencies['userValidator']
            ->expects(self::once())
            ->method('assertEligibleForProjectMembership')
            ->with($this->memberUserId)
            ->willThrowException(new DomainException('User is not eligible.'));

        $dependencies['memberRepository']
            ->expects(self::never())
            ->method('save');

        $this->expectException(DomainException::class);

        $this->createService($dependencies)->reactivateMember(
            $this->project->getId(),
            $this->ownerId,
            $member->getId()
        );
    }

    /**
     * Creates the mocked dependencies required by the membership service.
     *
     * @return array{
     *     projectRepository: ProjectRepositoryInterface&MockObject,
     *     memberRepository: ProjectMemberRepositoryInterface&MockObject,
     *     userValidator: ProjectMemberReferenceValidatorInterface&MockObject
     * }
     */
    private function createDependencies(): array
    {
        return [
            'projectRepository' => $this->createMock(ProjectRepositoryInterface::class),
            'memberRepository' => $this->createMock(ProjectMemberRepositoryInterface::class),
            'userValidator' => $this->createMock(ProjectMemberReferenceValidatorInterface::class),
        ];
    }

    /**
     * Creates the membership service with a real access authorization service.
     *
     * @param array{
     *     projectRepository: ProjectRepositoryInterface&MockObject,
     *     memberRepository: ProjectMemberRepositoryInterface&MockObject,
     *     userValidator: ProjectMemberReferenceValidatorInterface&MockObject
     * } $dependencies
     */
    private function createService(array $dependencies): ProjectMembershipManagementService
    {
        $authorizationService = new ProjectAccessAuthorizationService(
            $dependencies['projectRepository'],
            $dependencies['memberRepository']
        );

        return new ProjectMembershipManagementService(
            $dependencies['projectRepository'],
            $dependencies['memberRepository'],
            $authorizationService,
            $dependencies['userValidator']
        );
    }
}
