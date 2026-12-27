<?php


declare(strict_types=1);

namespace App\Tests\Modules\Project\Application\Service;

use App\Modules\Project\Application\Contract\ProjectInvitationAccountValidatorInterface;
use App\Modules\Project\Application\Contract\ProjectTransactionInterface;
use App\Modules\Project\Application\Service\ProjectAccessAuthorizationService;
use App\Modules\Project\Application\Service\ProjectInvitationManagementService;
use App\Modules\Project\Domain\Entity\Project;
use App\Modules\Project\Domain\Entity\ProjectInvitation;
use App\Modules\Project\Domain\Entity\ProjectMember;
use App\Modules\Project\Domain\Enum\ProjectInvitationStatus;
use App\Modules\Project\Domain\Enum\ProjectMemberRole;
use App\Modules\Project\Domain\Repository\ProjectInvitationRepositoryInterface;
use App\Modules\Project\Domain\Repository\ProjectMemberRepositoryInterface;
use App\Modules\Project\Domain\Repository\ProjectRepositoryInterface;
use App\Modules\Project\Domain\ValueObject\ProjectDescription;
use App\Modules\Project\Domain\ValueObject\ProjectMetadata;
use App\Modules\Project\Domain\ValueObject\ProjectName;
use App\Modules\Project\Domain\ValueObject\ProjectTypeCode;
use DateTimeImmutable;
use DomainException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class ProjectInvitationManagementServiceTest extends TestCase
{
    private string $ownerId;
    private string $inviteeId;
    private string $inviteeEmail;
    private Project $project;

    protected function setUp(): void
    {
        $this->ownerId = Uuid::v4()->toRfc4122();
        $this->inviteeId = Uuid::v4()->toRfc4122();
        $this->inviteeEmail = 'invitee@example.com';

        $this->project = Project::create(
            $this->ownerId,
            new ProjectName('Invitation test project'),
            new ProjectDescription('Project description'),
            new ProjectTypeCode('internet-radio'),
            new ProjectMetadata([])
        );
    }

    public function testItCreatesAnInvitationWithAHashedToken(): void
    {
        $dependencies = $this->createDependencies();

        $this->configureProjectLookup($dependencies);

        $dependencies['invitationRepository']
            ->expects(self::once())
            ->method('findPendingByProjectAndEmail')
            ->with($this->project->getId(), $this->inviteeEmail)
            ->willReturn(null);

        $savedInvitation = null;

        $dependencies['invitationRepository']
            ->expects(self::once())
            ->method('save')
            ->willReturnCallback(
                static function (ProjectInvitation $invitation) use (&$savedInvitation): void {
                    $savedInvitation = $invitation;
                }
            );

        $result = $this->createService($dependencies)->invite(
            $this->project->getId(),
            $this->ownerId,
            '  INVITEE@EXAMPLE.COM  ',
            ProjectMemberRole::EDITOR
        );

        $rawToken = $result->getRawToken();
        $invitation = $result->getInvitation();

        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $rawToken);
        self::assertSame($invitation, $savedInvitation);
        self::assertSame($this->inviteeEmail, $invitation->getEmail());
        self::assertSame(
            hash('sha256', $rawToken),
            $invitation->getTokenHash()
        );
        self::assertNotSame($rawToken, $invitation->getTokenHash());
        self::assertSame(ProjectMemberRole::EDITOR, $invitation->getRole());
        self::assertSame(ProjectInvitationStatus::PENDING, $invitation->getStatus());
        self::assertGreaterThan(
            new DateTimeImmutable(),
            $invitation->getExpiresAt()
        );
    }

    public function testItRejectsAnInvalidInvitationEmail(): void
    {
        $dependencies = $this->createDependencies();

        $this->configureProjectLookup($dependencies);

        $dependencies['invitationRepository']
            ->expects(self::never())
            ->method('save');

        $this->expectException(DomainException::class);

        $this->createService($dependencies)->invite(
            $this->project->getId(),
            $this->ownerId,
            'not-an-email',
            ProjectMemberRole::VIEWER
        );
    }

    public function testItRejectsASecondPendingInvitationForTheSameEmail(): void
    {
        $dependencies = $this->createDependencies();

        $this->configureProjectLookup($dependencies);

        $existingInvitation = $this->createInvitation();

        $dependencies['invitationRepository']
            ->expects(self::once())
            ->method('findPendingByProjectAndEmail')
            ->with($this->project->getId(), $this->inviteeEmail)
            ->willReturn($existingInvitation);

        $dependencies['invitationRepository']
            ->expects(self::never())
            ->method('save');

        $this->expectException(DomainException::class);

        $this->createService($dependencies)->invite(
            $this->project->getId(),
            $this->ownerId,
            $this->inviteeEmail,
            ProjectMemberRole::VIEWER
        );
    }

    public function testItAcceptsAValidInvitationAndCreatesMembership(): void
    {
        $dependencies = $this->createDependencies();

        $rawToken = bin2hex(random_bytes(32));
        $invitation = $this->createInvitation(
            hash('sha256', $rawToken)
        );

        $this->configureProjectLookup($dependencies);

        $dependencies['invitationRepository']
            ->expects(self::once())
            ->method('findByTokenHashForUpdate')
            ->with(hash('sha256', $rawToken))
            ->willReturn($invitation);

        $dependencies['accountValidator']
            ->expects(self::once())
            ->method('assertCanAcceptInvitation')
            ->with($this->inviteeId, $this->inviteeEmail);

        $dependencies['memberRepository']
            ->expects(self::once())
            ->method('findByProjectAndUser')
            ->with($this->project->getId(), $this->inviteeId)
            ->willReturn(null);

        $savedInvitation = null;
        $savedMember = null;

        $dependencies['invitationRepository']
            ->expects(self::once())
            ->method('save')
            ->willReturnCallback(
                static function (ProjectInvitation $value) use (&$savedInvitation): void {
                    $savedInvitation = $value;
                }
            );

        $dependencies['memberRepository']
            ->expects(self::once())
            ->method('save')
            ->willReturnCallback(
                static function (ProjectMember $value) use (&$savedMember): void {
                    $savedMember = $value;
                }
            );

        $member = $this->createService($dependencies)->accept(
            $rawToken,
            $this->inviteeId,
            $this->inviteeEmail
        );

        self::assertSame($member, $savedMember);
        self::assertSame($invitation, $savedInvitation);
        self::assertSame($this->inviteeId, $member->getUserId());
        self::assertSame($this->project->getId(), $member->getProjectId());
        self::assertSame(ProjectMemberRole::EDITOR, $member->getRole());
        self::assertTrue($member->isActive());
        self::assertSame(
            ProjectInvitationStatus::ACCEPTED,
            $invitation->getStatus()
        );
    }

    public function testItRejectsAnInvalidTokenFormat(): void
    {
        $dependencies = $this->createDependencies();

        $dependencies['invitationRepository']
            ->expects(self::never())
            ->method('findByTokenHashForUpdate');

        $dependencies['accountValidator']
            ->expects(self::never())
            ->method('assertCanAcceptInvitation');

        $this->expectException(DomainException::class);

        $this->createService($dependencies)->accept(
            'invalid-token',
            $this->inviteeId,
            $this->inviteeEmail
        );
    }

    public function testItRejectsAnUnknownInvitationToken(): void
    {
        $dependencies = $this->createDependencies();

        $rawToken = bin2hex(random_bytes(32));

        $dependencies['invitationRepository']
            ->expects(self::once())
            ->method('findByTokenHashForUpdate')
            ->with(hash('sha256', $rawToken))
            ->willReturn(null);

        $dependencies['accountValidator']
            ->expects(self::never())
            ->method('assertCanAcceptInvitation');

        $this->expectException(DomainException::class);

        $this->createService($dependencies)->accept(
            $rawToken,
            $this->inviteeId,
            $this->inviteeEmail
        );
    }

    public function testItRejectsAcceptanceByTheProjectOwner(): void
    {
        $dependencies = $this->createDependencies();

        $rawToken = bin2hex(random_bytes(32));
        $invitation = $this->createInvitation(
            hash('sha256', $rawToken)
        );

        $dependencies['invitationRepository']
            ->method('findByTokenHashForUpdate')
            ->willReturn($invitation);

        $dependencies['accountValidator']
            ->expects(self::once())
            ->method('assertCanAcceptInvitation')
            ->with($this->ownerId, $this->inviteeEmail);

        $dependencies['projectRepository']
            ->method('findById')
            ->willReturn($this->project);

        $dependencies['memberRepository']
            ->expects(self::never())
            ->method('save');

        $dependencies['invitationRepository']
            ->expects(self::never())
            ->method('save');

        $this->expectException(DomainException::class);

        $this->createService($dependencies)->accept(
            $rawToken,
            $this->ownerId,
            $this->inviteeEmail
        );
    }

    public function testItRejectsAcceptanceByAnExistingActiveMember(): void
    {
        $dependencies = $this->createDependencies();

        $rawToken = bin2hex(random_bytes(32));
        $invitation = $this->createInvitation(
            hash('sha256', $rawToken)
        );

        $existingMember = new ProjectMember(
            $this->project,
            $this->inviteeId,
            ProjectMemberRole::VIEWER
        );

        $dependencies['invitationRepository']
            ->method('findByTokenHashForUpdate')
            ->willReturn($invitation);

        $dependencies['accountValidator']
            ->expects(self::once())
            ->method('assertCanAcceptInvitation')
            ->with($this->inviteeId, $this->inviteeEmail);

        $dependencies['projectRepository']
            ->method('findById')
            ->willReturn($this->project);

        $dependencies['memberRepository']
            ->expects(self::once())
            ->method('findByProjectAndUser')
            ->with($this->project->getId(), $this->inviteeId)
            ->willReturn($existingMember);

        $dependencies['memberRepository']
            ->expects(self::never())
            ->method('save');

        $dependencies['invitationRepository']
            ->expects(self::never())
            ->method('save');

        $this->expectException(DomainException::class);

        $this->createService($dependencies)->accept(
            $rawToken,
            $this->inviteeId,
            $this->inviteeEmail
        );
    }

    public function testItRevokesAPendingInvitation(): void
    {
        $dependencies = $this->createDependencies();

        $invitation = $this->createInvitation();

        $this->configureProjectLookup($dependencies);

        $dependencies['invitationRepository']
            ->expects(self::once())
            ->method('findById')
            ->with($invitation->getId())
            ->willReturn($invitation);

        $dependencies['invitationRepository']
            ->expects(self::once())
            ->method('save')
            ->with($invitation);

        $this->createService($dependencies)->revoke(
            $this->project->getId(),
            $this->ownerId,
            $invitation->getId()
        );

        self::assertSame(ProjectInvitationStatus::REVOKED, $invitation->getStatus());
        self::assertFalse($invitation->isUsable());
    }

    public function testItRejectsRevokingAnInvitationFromAnotherProject(): void
    {
        $dependencies = $this->createDependencies();

        $otherProject = Project::create(
            Uuid::v4()->toRfc4122(),
            new ProjectName('Another project'),
            new ProjectDescription('Another description'),
            new ProjectTypeCode('internet-radio'),
            new ProjectMetadata([])
        );

        $invitation = new ProjectInvitation(
            $otherProject,
            $this->inviteeEmail,
            $this->ownerId,
            ProjectMemberRole::VIEWER,
            hash('sha256', 'another-token'),
            new DateTimeImmutable('+7 days')
        );

        $this->configureProjectLookup($dependencies);

        $dependencies['invitationRepository']
            ->expects(self::once())
            ->method('findById')
            ->with($invitation->getId())
            ->willReturn($invitation);

        $dependencies['invitationRepository']
            ->expects(self::never())
            ->method('save');

        $this->expectException(DomainException::class);

        $this->createService($dependencies)->revoke(
            $this->project->getId(),
            $this->ownerId,
            $invitation->getId()
        );
    }

    /**
     * Creates the invitation entity used by the tests.
     */
    private function createInvitation(?string $tokenHash = null): ProjectInvitation
    {
        return new ProjectInvitation(
            $this->project,
            $this->inviteeEmail,
            $this->ownerId,
            ProjectMemberRole::EDITOR,
            $tokenHash ?? hash('sha256', 'test-invitation-token'),
            new DateTimeImmutable('+7 days')
        );
    }

    /**
     * Configures project lookup for operations performed by the owner.
     *
     * @param array{
     *     projectRepository: ProjectRepositoryInterface&MockObject
     * } $dependencies
     */
    private function configureProjectLookup(array $dependencies): void
    {
        $dependencies['projectRepository']
            ->method('findById')
            ->with($this->project->getId())
            ->willReturn($this->project);
    }

    /**
     * Creates all mocked dependencies.
     *
     * @return array{
     *     projectRepository: ProjectRepositoryInterface&MockObject,
     *     invitationRepository: ProjectInvitationRepositoryInterface&MockObject,
     *     memberRepository: ProjectMemberRepositoryInterface&MockObject,
     *     accountValidator: ProjectInvitationAccountValidatorInterface&MockObject,
     *     transaction: ProjectTransactionInterface&MockObject
     * }
     */
    private function createDependencies(): array
    {
        $transaction = $this->createMock(ProjectTransactionInterface::class);

        $transaction
            ->method('transactional')
            ->willReturnCallback(
                static function (callable $operation): mixed {
                    return $operation();
                }
            );

        return [
            'projectRepository' => $this->createMock(ProjectRepositoryInterface::class),
            'invitationRepository' => $this->createMock(ProjectInvitationRepositoryInterface::class),
            'memberRepository' => $this->createMock(ProjectMemberRepositoryInterface::class),
            'accountValidator' => $this->createMock(ProjectInvitationAccountValidatorInterface::class),
            'transaction' => $transaction,
        ];
    }

    /**
     * Creates the invitation management service with real access authorization.
     *
     * @param array{
     *     projectRepository: ProjectRepositoryInterface&MockObject,
     *     invitationRepository: ProjectInvitationRepositoryInterface&MockObject,
     *     memberRepository: ProjectMemberRepositoryInterface&MockObject,
     *     accountValidator: ProjectInvitationAccountValidatorInterface&MockObject,
     *     transaction: ProjectTransactionInterface&MockObject
     * } $dependencies
     */
    private function createService(array $dependencies): ProjectInvitationManagementService
    {
        $authorizationService = new ProjectAccessAuthorizationService(
            $dependencies['projectRepository'],
            $dependencies['memberRepository']
        );

        return new ProjectInvitationManagementService(
            $dependencies['transaction'],
            $dependencies['projectRepository'],
            $dependencies['invitationRepository'],
            $dependencies['memberRepository'],
            $authorizationService,
            $dependencies['accountValidator']
        );
    }
}
