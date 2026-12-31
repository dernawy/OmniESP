<?php

declare(strict_types=1);

namespace App\Tests\Modules\Firmware\Integration\Presentation\Controller;

use App\Modules\Firmware\Application\Contract\FirmwareBinaryArchiveStorageInterface;
use App\Modules\Firmware\Domain\Entity\Firmware;
use App\Modules\Firmware\Domain\Repository\FirmwareRepositoryInterface;
use App\Modules\Firmware\Domain\ValueObject\FirmwareVersion;
use App\Modules\Project\Domain\Entity\Project;
use App\Modules\Project\Domain\Repository\ProjectMemberRepositoryInterface;
use App\Modules\Project\Domain\Repository\ProjectRepositoryInterface;
use App\Modules\Project\Domain\ValueObject\ProjectDescription;
use App\Modules\Project\Domain\ValueObject\ProjectMetadata;
use App\Modules\Project\Domain\ValueObject\ProjectName;
use App\Modules\Project\Domain\ValueObject\ProjectTypeCode;
use App\Modules\Security\Infrastructure\Authentication\Provider\PlatformUserProvider;
use App\Modules\User\Domain\Entity\User;
use App\Modules\User\Domain\Enum\UserStatus;
use App\Modules\User\Domain\Repository\UserRepositoryInterface;
use PHPUnit\Framework\MockObject\MockObject;
use Random\RandomException;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\BrowserKit\AbstractBrowser;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Uid\Uuid;

final class ProjectFirmwareArchiveHttpTest extends WebTestCase
{
    private AbstractBrowser $client;

    private User $owner;

    private Project $project;

    private Firmware $firmware;

    /** @var array<string, User> */
    private array $users = [];

    /** @var array<string, Firmware> */
    private array $firmwares = [];

    private FirmwareBinaryArchiveStorageInterface&MockObject $archiveStorage;

    private CsrfTokenManagerInterface&MockObject $csrfTokenManager;

    /** @var list<string> */
    private array $temporaryFiles = [];

    /**
     * @throws RandomException
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->client = static::createClient();

        $this->owner = $this->createActiveUser('archive-owner');
        $this->users[$this->owner->getId()] = $this->owner;

        $this->project = Project::create(
            $this->owner->getId(),
            new ProjectName('Firmware archive HTTP test'),
            new ProjectDescription(''),
            new ProjectTypeCode('internet-radio'),
            new ProjectMetadata(),
        );

        $this->firmware = Firmware::create(
            $this->project->getId(),
            Uuid::v4()->toRfc4122(),
            'Archived firmware',
            new FirmwareVersion('1.0.0'),
        );

        // Archived download routes must continue working after soft deletion.
        $this->firmware->markDeleted();
        $this->firmwares[$this->firmware->getId()] = $this->firmware;

        $container = static::getContainer();

        $userRepository = $this->createMock(UserRepositoryInterface::class);
        $userRepository
            ->method('findById')
            ->willReturnCallback(
                fn (string $userId): ?User => $this->users[$userId] ?? null,
            );
        $userRepository
            ->method('findByLoginIdentifier')
            ->willReturnCallback(function (string $identifier): ?User {
                foreach ($this->users as $user) {
                    if (
                        $user->getUserIdentifier() === strtolower(trim($identifier))
                        || $user->getUsername() === strtolower(trim($identifier))
                    ) {
                        return $user;
                    }
                }

                return null;
            });

        $container->set(UserRepositoryInterface::class, $userRepository);

        $projectRepository = $this->createMock(ProjectRepositoryInterface::class);
        $projectRepository
            ->method('findById')
            ->with($this->project->getId())
            ->willReturn($this->project);

        $container->set(ProjectRepositoryInterface::class, $projectRepository);

        $memberRepository = $this->createMock(ProjectMemberRepositoryInterface::class);
        $memberRepository
            ->method('findByProjectAndUser')
            ->willReturn(null);

        $container->set(ProjectMemberRepositoryInterface::class, $memberRepository);

        // Install this repository once. Individual tests add records to the
        // map instead of trying to replace an already initialized service.
        $firmwareRepository = $this->createMock(FirmwareRepositoryInterface::class);
        $firmwareRepository
            ->method('findById')
            ->willReturnCallback(
                fn (string $firmwareId): ?Firmware => $this->firmwares[$firmwareId] ?? null,
            );

        $container->set(FirmwareRepositoryInterface::class, $firmwareRepository);

        $this->archiveStorage = $this->createMock(
            FirmwareBinaryArchiveStorageInterface::class,
        );

        // Execute the callback immediately in HTTP tests.
        // Real filesystem locking is tested separately by
        // FilesystemFirmwareBinaryArchiveStorageTest.
        $this->archiveStorage
            ->method('synchronized')
            ->willReturnCallback(
                static fn (
                    string $firmwareId,
                    callable $operation,
                ): mixed => $operation(),
            );

        $container->set(
            FirmwareBinaryArchiveStorageInterface::class,
            $this->archiveStorage,
        );

        $this->csrfTokenManager = $this->createMock(
            CsrfTokenManagerInterface::class,
        );

        $this->csrfTokenManager
            ->method('isTokenValid')
            ->willReturnCallback(function (CsrfToken $token): bool {
                return $token->getId() === $this->archiveDeletionTokenId()
                    && $token->getValue() === 'valid-test-token';
            });

        $container->set(
            CsrfTokenManagerInterface::class,
            $this->csrfTokenManager,
        );

        $this->client->loginUser($this->owner);
    }

    protected function tearDown(): void
    {
        foreach ($this->temporaryFiles as $path) {
            if (is_file($path)) {
                @unlink($path);
            }
        }

        parent::tearDown();
    }

    public function testOwnerCanDownloadArchivedFirmwareBinaryAfterSoftDeletion(): void
    {
        $binaryContents = "\xE9\x01\x02firmware-binary";

        $this->archiveStorage
            ->expects(self::once())
            ->method('readLatestBinary')
            ->with($this->firmware->getId())
            ->willReturn($binaryContents);

        $this->client->request(
            'GET',
            $this->url('app_project_firmware_download_archived_bin'),
        );

        $response = $this->client->getResponse();

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertSame($binaryContents, $response->getContent());
        self::assertStringContainsString(
            'application/octet-stream',
            (string) $response->headers->get('Content-Type'),
        );
        self::assertStringContainsString(
            'firmware.bin',
            (string) $response->headers->get('Content-Disposition'),
        );
        self::assertSame(
            'max-age=0, must-revalidate, no-store, private',
            $response->headers->get('Cache-Control'),
        );
    }

    public function testOwnerCanDownloadPreservedZipAfterSoftDeletion(): void
    {
        $zipContents = 'verified-archive-content';
        $zipPath = tempnam(sys_get_temp_dir(), 'omniesp-http-archive-');

        self::assertNotFalse($zipPath);

        $this->temporaryFiles[] = $zipPath;

        self::assertSame(
            strlen($zipContents),
            file_put_contents($zipPath, $zipContents),
        );

        $this->archiveStorage
            ->expects(self::once())
            ->method('getZipFilePath')
            ->with($this->firmware->getId())
            ->willReturn($zipPath);

        $this->client->request(
            'GET',
            $this->url('app_project_firmware_download_archived_binaries'),
        );

        $response = $this->client->getResponse();

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());

        self::assertStringContainsString(
            'application/zip',
            (string) $response->headers->get('Content-Type'),
        );

        self::assertStringContainsString(
            'firmware-binaries.zip',
            (string) $response->headers->get('Content-Disposition'),
        );

        self::assertSame(
            'max-age=0, must-revalidate, no-store, private',
            $response->headers->get('Cache-Control'),
        );

        // BinaryFileResponse streams the file; BrowserKit does not expose
        // its bytes through the response content.
        self::assertFileExists($zipPath);
        self::assertSame(strlen($zipContents), filesize($zipPath));
        self::assertSame($zipContents, file_get_contents($zipPath));
    }

    /**
     * @throws RandomException
     */
    public function testAnotherUserCannotDownloadTheProjectsArchivedBinary(): void
    {
        $attacker = $this->createActiveUser('archive-attacker');
        $this->users[$attacker->getId()] = $attacker;

        $this->client->loginUser($attacker);

        $this->archiveStorage
            ->expects(self::never())
            ->method('readLatestBinary');

        $this->client->request(
            'GET',
            $this->url('app_project_firmware_download_archived_bin'),
        );

        self::assertGreaterThanOrEqual(
            Response::HTTP_BAD_REQUEST,
            $this->client->getResponse()->getStatusCode(),
            'A user without project edit access must not receive the archived binary.',
        );
    }

    public function testAnotherUserCannotRetryFirmwareCleanup(): void
    {
        $attacker = $this->createActiveUser('cleanup-attacker');
        $this->users[$attacker->getId()] = $attacker;

        $this->client->loginUser($attacker);

        $this->client->request(
            'POST',
            $this->url('app_project_firmware_retry_deletion_cleanup'),
            [
                '_token' => 'valid-test-token',
            ],
        );

        self::assertGreaterThanOrEqual(
            Response::HTTP_BAD_REQUEST,
            $this->client->getResponse()->getStatusCode(),
            'A user without project edit access must not retry firmware cleanup.',
        );
    }

    public function testFirmwareFromAnotherProjectCannotHaveItsCleanupRetriedThroughThisProjectRoute(): void
    {
        $foreignFirmware = Firmware::create(
            Uuid::v4()->toRfc4122(),
            Uuid::v4()->toRfc4122(),
            'Foreign firmware',
            new FirmwareVersion('2.0.0'),
        );

        $foreignFirmware->markDeleted();

        $this->firmwares[$foreignFirmware->getId()] = $foreignFirmware;

        $this->client->request(
            'POST',
            $this->url(
                'app_project_firmware_retry_deletion_cleanup',
                ['firmwareId' => $foreignFirmware->getId()],
            ),
            [
                '_token' => 'valid-test-token',
            ],
        );

        self::assertSame(
            Response::HTTP_NOT_FOUND,
            $this->client->getResponse()->getStatusCode(),
        );
    }

    public function testFirmwareCleanupRetryRejectsInvalidCsrfToken(): void
    {
        $this->client->request(
            'POST',
            $this->url('app_project_firmware_retry_deletion_cleanup'),
            [
                '_token' => 'invalid-test-token',
            ],
        );

        self::assertSame(
            Response::HTTP_FORBIDDEN,
            $this->client->getResponse()->getStatusCode(),
        );
    }

    public function testFirmwareFromAnotherProjectCannotBeDownloadedThroughThisProjectRoute(): void
    {
        $foreignFirmware = Firmware::create(
            Uuid::v4()->toRfc4122(),
            Uuid::v4()->toRfc4122(),
            'Foreign firmware',
            new FirmwareVersion('2.0.0'),
        );

        $this->firmwares[$foreignFirmware->getId()] = $foreignFirmware;

        $this->archiveStorage
            ->expects(self::never())
            ->method('readLatestBinary');

        $this->client->request(
            'GET',
            $this->url(
                'app_project_firmware_download_archived_bin',
                ['firmwareId' => $foreignFirmware->getId()],
            ),
        );

        self::assertSame(
            Response::HTTP_NOT_FOUND,
            $this->client->getResponse()->getStatusCode(),
        );
    }

    public function testPermanentArchiveDeletionRejectsInvalidCsrfToken(): void
    {
        $this->archiveStorage
            ->expects(self::never())
            ->method('hasArchive');

        $this->archiveStorage
            ->expects(self::never())
            ->method('delete');

        $this->client->request(
            'POST',
            $this->url('app_project_firmware_delete_binary_archive'),
            [
                '_token' => 'invalid-test-token',
                'confirmation' => 'yes',
            ],
        );

        self::assertSame(
            Response::HTTP_FORBIDDEN,
            $this->client->getResponse()->getStatusCode(),
        );
    }

    public function testPermanentArchiveDeletionRequiresExplicitConfirmation(): void
    {
        $this->archiveStorage
            ->expects(self::never())
            ->method('hasArchive');

        $this->archiveStorage
            ->expects(self::never())
            ->method('delete');

        $this->client->request(
            'POST',
            $this->url('app_project_firmware_delete_binary_archive'),
            [
                '_token' => 'valid-test-token',
                'confirmation' => 'no',
            ],
        );

        self::assertSame(
            Response::HTTP_FORBIDDEN,
            $this->client->getResponse()->getStatusCode(),
        );
    }

    public function testPermanentArchiveDeletionRejectsFirmwareThatIsNotSoftDeleted(): void
    {
        $activeFirmware = Firmware::create(
            $this->project->getId(),
            Uuid::v4()->toRfc4122(),
            'Not deleted firmware',
            new FirmwareVersion('3.0.0'),
        );

        $this->firmwares[$activeFirmware->getId()] = $activeFirmware;

        $this->archiveStorage
            ->expects(self::never())
            ->method('hasArchive');

        $this->archiveStorage
            ->expects(self::never())
            ->method('delete');

        $this->client->request(
            'POST',
            $this->url(
                'app_project_firmware_delete_binary_archive',
                ['firmwareId' => $activeFirmware->getId()],
            ),
            [
                '_token' => 'valid-test-token',
                'confirmation' => 'yes',
            ],
        );

        self::assertSame(
            Response::HTTP_FORBIDDEN,
            $this->client->getResponse()->getStatusCode(),
        );
    }

    public function testOwnerCanPermanentlyDeleteArchiveWithValidCsrfAndConfirmation(): void
    {

        $this->firmware->markDeletionCleanupCompleted();

        $this->archiveStorage
            ->expects(self::once())
            ->method('hasArchive')
            ->with($this->firmware->getId())
            ->willReturn(true);

        $this->archiveStorage
            ->expects(self::once())
            ->method('delete')
            ->with($this->firmware->getId());

        $this->client->request(
            'POST',
            $this->url('app_project_firmware_delete_binary_archive'),
            [
                '_token' => 'valid-test-token',
                'confirmation' => 'yes',
            ],
        );

        self::assertSame(
            Response::HTTP_FOUND,
            $this->client->getResponse()->getStatusCode(),
        );
    }

    public function testAnotherUserCannotPermanentlyDeleteTheProjectsFirmwareArchive(): void
    {
        $attacker = $this->createActiveUser('archive-delete-attacker');
        $this->users[$attacker->getId()] = $attacker;

        $this->client->loginUser($attacker);

        $this->archiveStorage
            ->expects(self::never())
            ->method('hasArchive');

        $this->archiveStorage
            ->expects(self::never())
            ->method('delete');

        $this->client->request(
            'POST',
            $this->url('app_project_firmware_delete_binary_archive'),
            [
                '_token' => 'valid-test-token',
                'confirmation' => 'yes',
            ],
        );

        self::assertGreaterThanOrEqual(
            Response::HTTP_BAD_REQUEST,
            $this->client->getResponse()->getStatusCode(),
            'A user without project edit access must not permanently delete its firmware archive.',
        );
    }

    public function testFirmwareFromAnotherProjectCannotHaveItsArchiveDeletedThroughThisProjectRoute(): void
    {
        $foreignFirmware = Firmware::create(
            Uuid::v4()->toRfc4122(),
            Uuid::v4()->toRfc4122(),
            'Foreign archived firmware',
            new FirmwareVersion('2.0.0'),
        );

        $foreignFirmware->markDeleted();

        $this->firmwares[$foreignFirmware->getId()] = $foreignFirmware;

        $this->archiveStorage
            ->expects(self::never())
            ->method('hasArchive');

        $this->archiveStorage
            ->expects(self::never())
            ->method('delete');

        $this->client->request(
            'POST',
            $this->url(
                'app_project_firmware_delete_binary_archive',
                ['firmwareId' => $foreignFirmware->getId()],
            ),
            [
                '_token' => 'invalid-test-token',
                'confirmation' => 'yes',
            ],
        );

        self::assertSame(
            Response::HTTP_NOT_FOUND,
            $this->client->getResponse()->getStatusCode(),
        );
    }

    /**
     * @throws RandomException
     */
    private function createActiveUser(string $prefix): User
    {
        $suffix = bin2hex(random_bytes(6));

        $user = new User(
            'Archive',
            'Test',
            $prefix . '-' . $suffix,
            $prefix . '-' . $suffix . '@example.test',
            UserStatus::ACTIVE,
        );

        $user->markEmailAsVerified();

        return $user;
    }

    /**
     * @param array<string, string> $overrides
     */
    private function url(string $routeName, array $overrides = []): string
    {
        $parameters = array_merge([
            '_locale' => 'en',
            'projectId' => $this->project->getId(),
            'firmwareId' => $this->firmware->getId(),
        ], $overrides);

        return static::getContainer()
            ->get('router')
            ->generate(
                $routeName,
                $parameters,
                UrlGeneratorInterface::ABSOLUTE_PATH,
            );
    }

    private function archiveDeletionTokenId(): string
    {
        return 'delete_firmware_binary_archive_' . $this->firmware->getId();
    }

    public function testArchivedDownloadsAreUnavailableBeforeFirmwareSoftDeletion(): void
    {
        $activeFirmware = Firmware::create(
            $this->project->getId(),
            Uuid::v4()->toRfc4122(),
            'Active firmware',
            new FirmwareVersion('4.0.0'),
        );

        $this->firmwares[$activeFirmware->getId()] = $activeFirmware;

        $this->archiveStorage
            ->expects(self::never())
            ->method('readLatestBinary');

        $this->archiveStorage
            ->expects(self::never())
            ->method('getZipFilePath');

        $this->client->request(
            'GET',
            $this->url(
                'app_project_firmware_download_archived_bin',
                ['firmwareId' => $activeFirmware->getId()],
            ),
        );

        self::assertSame(
            Response::HTTP_NOT_FOUND,
            $this->client->getResponse()->getStatusCode(),
        );

        $this->client->request(
            'GET',
            $this->url(
                'app_project_firmware_download_archived_binaries',
                ['firmwareId' => $activeFirmware->getId()],
            ),
        );

        self::assertSame(
            Response::HTTP_FOUND,
            $this->client->getResponse()->getStatusCode(),
        );
    }

    public function testPermanentArchiveDeletionIsBlockedWhileFileCleanupIsPending(): void
    {
        // setUp() soft-deletes the fixture but deliberately leaves its
        // deletion cleanup pending.
        self::assertTrue($this->firmware->isDeleted());
        self::assertFalse($this->firmware->isDeletionCleanupCompleted());

        $this->archiveStorage
            ->expects(self::never())
            ->method('hasArchive');

        $this->archiveStorage
            ->expects(self::never())
            ->method('delete');

        $this->client->request(
            'POST',
            $this->url('app_project_firmware_delete_binary_archive'),
            [
                '_token' => 'valid-test-token',
                'confirmation' => 'yes',
            ],
        );

        self::assertSame(
            Response::HTTP_FORBIDDEN,
            $this->client->getResponse()->getStatusCode(),
        );
    }
}
