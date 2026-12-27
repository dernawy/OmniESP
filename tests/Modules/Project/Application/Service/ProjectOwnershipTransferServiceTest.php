<?php


declare(strict_types=1);

namespace App\Tests\Modules\Project\Application\Service;

use App\Modules\Project\Application\Contract\ProjectMemberReferenceValidatorInterface;
use App\Modules\Project\Application\Contract\ProjectTransactionInterface;
use App\Modules\Project\Application\Service\ProjectOwnershipTransferService;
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

final class ProjectOwnershipTransferServiceTest extends TestCase
{
    private string $currentOwnerId;
    private string $newOwnerId;
    private string $projectId;

    private Project $project;

    protected function setUp(): void
    {
        $this->currentOwnerId = Uuid::v4()->toRfc4122();
        $this->newOwnerId = Uuid::v4()->toRfc4122();

        $this->project = Project::create(
            $this->currentOwnerId,
            new ProjectName('Ownership transfer test'),
            new ProjectDescription('Project description'),
            new ProjectTypeCode('internet-radio'),
            new ProjectMetadata([])
        );

        $this->projectId = $this->project->getId();
    }

    public function testItTransfersOwnershipAndPromotesTheFormerOwnerToAdmin(): void
    {
        $dependencies = $this->createDependencies();

        $dependencies['projectRepository']
            ->expects(self::once())
            ->method('findById')
            ->with($this->projectId)
            ->willReturn($this->project);

        $dependencies['userValidator']
            ->expects(self::once())
            ->method('assertEligibleForProjectMembership')
            ->with($this->newOwnerId);

        $dependencies['memberRepository']
            ->expects(self::exactly(2))
            ->method('findByProjectAndUser')
            ->willReturnCallback(
                function (string $projectId, string $userId): ?ProjectMember {
                    self::assertSame($this->projectId, $projectId);

                    return match ($userId) {
                        $this->newOwnerId, $this->currentOwnerId => null,
                        default => throw new \LogicException('Unexpected user identifier.'),
                    };
                }
            );

        $savedMembers = [];

        $dependencies['memberRepository']
            ->expects(self::exactly(1))
            ->method('save')
            ->willReturnCallback(
                static function (ProjectMember $member) use (&$savedMembers): void {
                    $savedMembers[] = $member;
                }
            );

        $dependencies['projectRepository']
            ->expects(self::once())
            ->method('save')
            ->with($this->project);

        $result = $this->createService($dependencies)->transferOwnership(
            $this->projectId,
            $this->currentOwnerId,
            $this->newOwnerId
        );

        self::assertSame($this->currentOwnerId, $result);
        self::assertSame($this->newOwnerId, $this->project->getOwnerId());

        self::assertCount(1, $savedMembers);
        self::assertSame($this->currentOwnerId, $savedMembers[0]->getUserId());
        self::assertSame(ProjectMemberRole::ADMIN, $savedMembers[0]->getRole());
        self::assertTrue($savedMembers[0]->isActive());
    }

    public function testItRevokesTheNewOwnersExistingActiveMembership(): void
    {
        $dependencies = $this->createDependencies();

        $newOwnerMembership = new ProjectMember(
            $this->project,
            $this->newOwnerId,
            ProjectMemberRole::EDITOR
        );

        $dependencies['projectRepository']
            ->method('findById')
            ->willReturn($this->project);

        $dependencies['userValidator']
            ->expects(self::once())
            ->method('assertEligibleForProjectMembership')
            ->with($this->newOwnerId);

        $dependencies['memberRepository']
            ->expects(self::exactly(2))
            ->method('findByProjectAndUser')
            ->willReturnCallback(
                function (string $projectId, string $userId) use ($newOwnerMembership): ?ProjectMember {
                    return match ($userId) {
                        $this->newOwnerId => $newOwnerMembership,
                        $this->currentOwnerId => null,
                        default => throw new \LogicException('Unexpected user identifier.'),
                    };
                }
            );

        $savedMembers = [];

        $dependencies['memberRepository']
            ->expects(self::exactly(2))
            ->method('save')
            ->willReturnCallback(
                static function (ProjectMember $member) use (&$savedMembers): void {
                    $savedMembers[] = $member;
                }
            );

        $dependencies['projectRepository']
            ->expects(self::once())
            ->method('save');

        $this->createService($dependencies)->transferOwnership(
            $this->projectId,
            $this->currentOwnerId,
            $this->newOwnerId
        );

        self::assertFalse($newOwnerMembership->isActive());
        self::assertCount(2, $savedMembers);

        self::assertSame($newOwnerMembership, $savedMembers[0]);
        self::assertSame($this->currentOwnerId, $savedMembers[1]->getUserId());
        self::assertSame(ProjectMemberRole::ADMIN, $savedMembers[1]->getRole());
    }

    public function testItDoesNotReactivateAnAlreadyRevokedNewOwnerMembership(): void
    {
        $dependencies = $this->createDependencies();

        $newOwnerMembership = new ProjectMember(
            $this->project,
            $this->newOwnerId,
            ProjectMemberRole::VIEWER
        );

        $newOwnerMembership->revoke();

        $dependencies['projectRepository']
            ->method('findById')
            ->willReturn($this->project);

        $dependencies['userValidator']
            ->method('assertEligibleForProjectMembership');

        $dependencies['memberRepository']
            ->expects(self::exactly(2))
            ->method('findByProjectAndUser')
            ->willReturnCallback(
                function (string $projectId, string $userId) use ($newOwnerMembership): ?ProjectMember {
                    return match ($userId) {
                        $this->newOwnerId => $newOwnerMembership,
                        $this->currentOwnerId => null,
                        default => throw new \LogicException('Unexpected user identifier.'),
                    };
                }
            );

        $savedMembers = [];

        $dependencies['memberRepository']
            ->expects(self::once())
            ->method('save')
            ->willReturnCallback(
                static function (ProjectMember $member) use (&$savedMembers): void {
                    $savedMembers[] = $member;
                }
            );

        $dependencies['projectRepository']
            ->expects(self::once())
            ->method('save');

        $this->createService($dependencies)->transferOwnership(
            $this->projectId,
            $this->currentOwnerId,
            $this->newOwnerId
        );

        self::assertFalse($newOwnerMembership->isActive());
        self::assertCount(1, $savedMembers);
        self::assertSame($this->currentOwnerId, $savedMembers[0]->getUserId());
    }

    public function testItReactivatesAnExistingRevokedMembershipForTheFormerOwner(): void
    {
        $dependencies = $this->createDependencies();

        // Create the project under a different owner first.
        $originalOwnerId = Uuid::v4()->toRfc4122();

        $project = Project::create(
            $originalOwnerId,
            new ProjectName('Ownership transfer test'),
            new ProjectDescription('Project description'),
            new ProjectTypeCode('internet-radio'),
            new ProjectMetadata([])
        );

        // The future current owner is initially a regular member.
        $formerOwnerMembership = new ProjectMember(
            $project,
            $this->currentOwnerId,
            ProjectMemberRole::VIEWER
        );

        // The membership remains revoked when this user later becomes owner.
        $formerOwnerMembership->revoke();

        // Simulate the earlier ownership transfer that made this member the owner.
        $project->transferOwnershipTo($this->currentOwnerId);

        $this->project = $project;
        $this->projectId = $project->getId();

        $dependencies['projectRepository']
            ->method('findById')
            ->willReturn($this->project);

        $dependencies['userValidator']
            ->expects(self::once())
            ->method('assertEligibleForProjectMembership')
            ->with($this->newOwnerId);

        $dependencies['memberRepository']
            ->expects(self::exactly(2))
            ->method('findByProjectAndUser')
            ->willReturnCallback(
                function (string $projectId, string $userId) use ($formerOwnerMembership): ?ProjectMember {
                    self::assertSame($this->projectId, $projectId);

                    return match ($userId) {
                        $this->newOwnerId => null,
                        $this->currentOwnerId => $formerOwnerMembership,
                        default => throw new \LogicException('Unexpected user identifier.'),
                    };
                }
            );

        $dependencies['memberRepository']
            ->expects(self::once())
            ->method('save')
            ->with($formerOwnerMembership);

        $dependencies['projectRepository']
            ->expects(self::once())
            ->method('save')
            ->with($this->project);

        $result = $this->createService($dependencies)->transferOwnership(
            $this->projectId,
            $this->currentOwnerId,
            $this->newOwnerId
        );

        self::assertSame($this->currentOwnerId, $result);
        self::assertSame($this->newOwnerId, $this->project->getOwnerId());
        self::assertTrue($formerOwnerMembership->isActive());
        self::assertSame(ProjectMemberRole::ADMIN, $formerOwnerMembership->getRole());
    }

    public function testItRejectsTransferringOwnershipToTheCurrentOwner(): void
    {
        $dependencies = $this->createDependencies();


        $this->expectException(DomainException::class);
        $this->expectExceptionMessage(
            'The new owner must be different from the current owner.'
        );

        $this->createService($dependencies)->transferOwnership(
            $this->projectId,
            $this->currentOwnerId,
            $this->currentOwnerId
        );
    }

    public function testItRejectsInvalidUserIdentifiers(): void
    {
        $dependencies = $this->createDependencies();

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('The supplied user identifier is invalid.');

        $this->createService($dependencies)->transferOwnership(
            $this->projectId,
            $this->currentOwnerId,
            'invalid-user-id'
        );
    }

    public function testItRejectsAnUnknownProject(): void
    {
        $dependencies = $this->createDependencies();

        $dependencies['projectRepository']
            ->expects(self::once())
            ->method('findById')
            ->with($this->projectId)
            ->willReturn(null);

        $dependencies['userValidator']
            ->expects(self::never())
            ->method('assertEligibleForProjectMembership');

        $dependencies['projectRepository']
            ->expects(self::never())
            ->method('save');

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('The requested project does not exist.');

        $this->createService($dependencies)->transferOwnership(
            $this->projectId,
            $this->currentOwnerId,
            $this->newOwnerId
        );
    }

    public function testItRejectsAnActorWhoIsNotTheCurrentOwner(): void
    {
        $dependencies = $this->createDependencies();

        $unauthorizedUserId = Uuid::v4()->toRfc4122();

        $dependencies['projectRepository']
            ->expects(self::once())
            ->method('findById')
            ->with($this->projectId)
            ->willReturn($this->project);

        $dependencies['userValidator']
            ->expects(self::never())
            ->method('assertEligibleForProjectMembership');

        $dependencies['memberRepository']
            ->expects(self::never())
            ->method('findByProjectAndUser');

        $dependencies['projectRepository']
            ->expects(self::never())
            ->method('save');

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage(
            'Only the current project owner can transfer ownership.'
        );

        $this->createService($dependencies)->transferOwnership(
            $this->projectId,
            $unauthorizedUserId,
            $this->newOwnerId
        );
    }

    public function testItRejectsAnIneligibleNewOwner(): void
    {
        $dependencies = $this->createDependencies();

        $dependencies['projectRepository']
            ->method('findById')
            ->willReturn($this->project);

        $dependencies['userValidator']
            ->expects(self::once())
            ->method('assertEligibleForProjectMembership')
            ->with($this->newOwnerId)
            ->willThrowException(new DomainException('User is not eligible.'));

        $dependencies['memberRepository']
            ->expects(self::never())
            ->method('findByProjectAndUser');

        $dependencies['projectRepository']
            ->expects(self::never())
            ->method('save');

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('User is not eligible.');

        $this->createService($dependencies)->transferOwnership(
            $this->projectId,
            $this->currentOwnerId,
            $this->newOwnerId
        );
    }

    public function testItExecutesTheTransferInsideATransaction(): void
    {
        $dependencies = $this->createDependencies();

        $dependencies['transaction']
            ->expects(self::once())
            ->method('transactional');

        $dependencies['projectRepository']
            ->method('findById')
            ->willReturn($this->project);

        $dependencies['userValidator']
            ->expects(self::once())
            ->method('assertEligibleForProjectMembership')
            ->with($this->newOwnerId);

        $dependencies['memberRepository']
            ->method('findByProjectAndUser')
            ->willReturn(null);

        $service = $this->createService($dependencies);

        $result = $service->transferOwnership(
            $this->projectId,
            $this->currentOwnerId,
            $this->newOwnerId
        );

        self::assertSame($this->currentOwnerId, $result);
        self::assertSame($this->newOwnerId, $this->project->getOwnerId());
    }

    /**
     * Creates all mocked dependencies for the ownership transfer service.
     *
     * The transaction mock executes its callback so that the service's
     * transactional business logic and expected exceptions are exercised.
     *
     * @return array{
     *     projectRepository: ProjectRepositoryInterface&MockObject,
     *     memberRepository: ProjectMemberRepositoryInterface&MockObject,
     *     userValidator: ProjectMemberReferenceValidatorInterface&MockObject,
     *     transaction: ProjectTransactionInterface&MockObject
     * }
     */
    private function createDependencies(): array
    {
        $transaction = $this->createMock(ProjectTransactionInterface::class);

        $transaction->method('transactional')->willReturnCallback(static function (callable $operation): mixed {return $operation();});

        return [
            'projectRepository' => $this->createMock(ProjectRepositoryInterface::class),
            'memberRepository' => $this->createMock(ProjectMemberRepositoryInterface::class),
            'userValidator' => $this->createMock(ProjectMemberReferenceValidatorInterface::class),
            'transaction' => $transaction,
        ];
    }

    /**
     * Creates the ownership transfer service using the supplied dependencies.
     *
     * @param array{
     *     projectRepository: ProjectRepositoryInterface&MockObject,
     *     memberRepository: ProjectMemberRepositoryInterface&MockObject,
     *     userValidator: ProjectMemberReferenceValidatorInterface&MockObject,
     *     transaction: ProjectTransactionInterface&MockObject
     * } $dependencies
     */
    private function createService(array $dependencies): ProjectOwnershipTransferService
    {
        return new ProjectOwnershipTransferService(
            $dependencies['projectRepository'],
            $dependencies['memberRepository'],
            $dependencies['userValidator'],
            $dependencies['transaction']
        );
    }
}
