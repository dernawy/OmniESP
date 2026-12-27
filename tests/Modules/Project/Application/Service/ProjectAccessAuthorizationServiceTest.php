<?php

declare(strict_types=1);

namespace App\Tests\Modules\Project\Application\Service;

use App\Modules\Project\Application\Service\ProjectAccessAuthorizationService;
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

final class ProjectAccessAuthorizationServiceTest extends TestCase
{
    /**
     * Owners can view their projects without a membership record.
     */
    public function testItAllowsTheProjectOwnerToViewTheProject(): void
    {
        $project = $this->createProject();
        $dependencies = $this->createService($project);

        $this->expectProjectLookup($dependencies, $project);
        $dependencies['memberRepository']->expects(self::never())->method('findByProjectAndUser');

        $dependencies['service']->assertCanView($project->getId(), $project->getOwnerId());

        self::assertTrue(true);
    }

    /**
     * Active viewers can view a project.
     */
    public function testItAllowsAnActiveViewerToViewTheProject(): void
    {
        $this->assertMembershipPermission(ProjectMemberRole::VIEWER, 'assertCanView', true);
    }

    /**
     * Viewers cannot edit project content.
     */
    public function testItRejectsAViewerWhenEditingTheProject(): void
    {
        $this->assertMembershipPermission(ProjectMemberRole::VIEWER, 'assertCanEdit', false);
    }

    /**
     * Editors can edit project content.
     */
    public function testItAllowsAnEditorToEditTheProject(): void
    {
        $this->assertMembershipPermission(ProjectMemberRole::EDITOR, 'assertCanEdit', true);
    }

    /**
     * Editors cannot manage project memberships.
     */
    public function testItRejectsAnEditorWhenManagingMembers(): void
    {
        $this->assertMembershipPermission(ProjectMemberRole::EDITOR, 'assertCanManageMembers', false);
    }

    /**
     * Administrators can manage project memberships.
     */
    public function testItAllowsAnAdministratorToManageMembers(): void
    {
        $this->assertMembershipPermission(ProjectMemberRole::ADMIN, 'assertCanManageMembers', true);
    }

    /**
     * Administrators can perform administrative project operations.
     */
    public function testItAllowsAnAdministratorToManageTheProject(): void
    {
        $this->assertMembershipPermission(ProjectMemberRole::ADMIN, 'assertCanManageProject', true);
    }

    /**
     * Active viewers cannot perform administrative project operations.
     */
    public function testItRejectsAViewerWhenManagingTheProject(): void
    {
        $this->assertMembershipPermission(ProjectMemberRole::VIEWER, 'assertCanManageProject', false);
    }

    /**
     * Project owners can perform administrative operations without membership.
     */
    public function testItAllowsTheOwnerToManageTheProject(): void
    {
        $project = $this->createProject();
        $dependencies = $this->createService($project);

        $this->expectProjectLookup($dependencies, $project);

        $dependencies['memberRepository']->expects(self::never())->method('findByProjectAndUser');

        $dependencies['service']->assertCanManageProject($project->getId(), $project->getOwnerId());

        self::assertTrue(true);
    }

    /**
     * Rejects access when no membership exists for a non-owner.
     */
    public function testItRejectsAUserWithoutMembership(): void
    {
        $project = $this->createProject();
        $userId = Uuid::v7()->toRfc4122();

        $dependencies = $this->createService($project);

        $this->expectProjectLookup($dependencies, $project);

        $dependencies['memberRepository']->expects(self::once())->method('findByProjectAndUser')->with($project->getId(), $userId)->willReturn(null);

        $this->expectException(DomainException::class);

        $dependencies['service']->assertCanView($project->getId(), $userId);
    }

    /**
     * Rejects access when the user's membership has been revoked.
     */
    public function testItRejectsAUserWithAnInactiveMembership(): void
    {
        $project = $this->createProject();
        $userId = Uuid::v7()->toRfc4122();
        $membership = $this->createMock(ProjectMember::class);

        $dependencies = $this->createService($project);

        $this->expectProjectLookup($dependencies, $project);

        $dependencies['memberRepository']->expects(self::once())->method('findByProjectAndUser')->with($project->getId(), $userId)->willReturn($membership);

        $membership->expects(self::once())->method('isActive')->willReturn(false);

        $membership->expects(self::never())->method('getRole');

        $this->expectException(DomainException::class);

        $dependencies['service']->assertCanView($project->getId(), $userId);
    }

    /**
     * Rejects access when the requested project does not exist.
     */
    public function testItRejectsAccessToANonexistentProject(): void
    {
        $projectId = Uuid::v7()->toRfc4122();
        $userId = Uuid::v7()->toRfc4122();

        $dependencies = $this->createService(null);

        $dependencies['projectRepository']->expects(self::once())->method('findById')->with($projectId)->willReturn(null);

        $dependencies['memberRepository']->expects(self::never())->method('findByProjectAndUser');

        $this->expectException(DomainException::class);

        $dependencies['service']->assertCanView($projectId, $userId);
    }

    /**
     * Verifies owner matching ignores surrounding whitespace and case.
     */
    public function testItNormalizesTheOwnerIdentifierWhenCheckingOwnership(): void
    {
        $project = $this->createProject();
        $dependencies = $this->createService($project);

        $this->expectProjectLookup($dependencies, $project);

        $dependencies['memberRepository']->expects(self::never())->method('findByProjectAndUser');

        $dependencies['service']->assertCanView($project->getId(), '  ' . strtoupper($project->getOwnerId()) . '  ');

        self::assertTrue(true);
    }

    /**
     * Tests a membership role against one authorization operation.
     */
    private function assertMembershipPermission(ProjectMemberRole $role, string $method, bool $allowed): void {

        $project = $this->createProject();
        $userId = Uuid::v7()->toRfc4122();
        $membership = $this->createMock(ProjectMember::class);

        $dependencies = $this->createService($project);

        $this->expectProjectLookup($dependencies, $project);

        $dependencies['memberRepository']->expects(self::once())->method('findByProjectAndUser')->with($project->getId(), $userId)->willReturn($membership);

        $membership->expects(self::once())->method('isActive')->willReturn(true);

        $membership->expects(self::once())->method('getRole')->willReturn($role);

        if (!$allowed) {
            $this->expectException(DomainException::class);
        }

        $dependencies['service']->{$method}(
            $project->getId(),
            $userId
        );

        if ($allowed) {
            self::assertTrue(true);
        }
    }

    /**
     * Creates the authorization service and mocked repositories.
     *
     * @return array{
     *     service: ProjectAccessAuthorizationService,
     *     projectRepository: ProjectRepositoryInterface&MockObject,
     *     memberRepository: ProjectMemberRepositoryInterface&MockObject
     * }
     */
    private function createService(?Project $project): array
    {
        $projectRepository = $this->createMock(ProjectRepositoryInterface::class);
        $memberRepository = $this->createMock(ProjectMemberRepositoryInterface::class);

        return [
            'service' => new ProjectAccessAuthorizationService($projectRepository, $memberRepository),
            'projectRepository' => $projectRepository,
            'memberRepository' => $memberRepository,
        ];
    }

    /**
     * Configures the expected project lookup.
     *
     * @param array{
     *     projectRepository: ProjectRepositoryInterface&MockObject
     * } $dependencies
     */
    private function expectProjectLookup(array $dependencies, Project $project): void
    {
        $dependencies['projectRepository']->expects(self::once())->method('findById')->with($project->getId())->willReturn($project);
    }

    /**
     * Creates a project with a valid owner identifier.
     */
    private function createProject(): Project
    {
        return Project::create(
            Uuid::v7()->toRfc4122(),
            new ProjectName('Authorization Test Project'),
            new ProjectDescription('Authorization test description'),
            new ProjectTypeCode('internet-radio'),
            new ProjectMetadata(['platform' => 'esp32',])
        );
    }
}
