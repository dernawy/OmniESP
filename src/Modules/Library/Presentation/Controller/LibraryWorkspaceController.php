<?php

declare(strict_types=1);

namespace App\Modules\Library\Presentation\Controller;

use App\Modules\Library\Application\Service\UserLibraryArchiveUploadService;
use App\Modules\Library\Application\Service\UserLibraryManagementService;
use App\Modules\Library\Application\Service\UserLibraryVersionManagementService;
use App\Modules\Library\Domain\Repository\UserLibraryRepositoryInterface;
use App\Modules\Library\Domain\Repository\UserLibraryVersionRepositoryInterface;
use App\Modules\User\Domain\Entity\User;
use DomainException;
use InvalidArgumentException;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/{_locale<%app.supported_locales%>}/libraries')]
final class LibraryWorkspaceController extends AbstractController
{
    private const PAGE_SIZE = 50;

    public function __construct(
        private readonly UserLibraryRepositoryInterface $libraryRepository,
        private readonly UserLibraryVersionRepositoryInterface $versionRepository,
        private readonly UserLibraryManagementService $libraryManagementService,
        private readonly UserLibraryVersionManagementService $versionManagementService,
        private readonly UserLibraryArchiveUploadService $archiveUploadService,
        private readonly LoggerInterface $logger,
    ) {
    }

    #[Route('', name: 'app_library_index', methods: ['GET'])]
    public function index(): Response
    {
        $user = $this->requireUser();

        return $this->render('library_workspace/index.html.twig', [
            'libraries' => $this->libraryRepository->findByOwnerId(
                $user->getId(),
                self::PAGE_SIZE,
            ),
        ]);
    }

    #[Route('/new', name: 'app_library_create', methods: ['POST'])]
    public function create(Request $request): Response
    {
        $user = $this->requireUser();

        $this->assertCsrfToken(
            $request,
            'create_library',
        );

        try {
            $library = $this->libraryManagementService->createLibrary(
                ownerId: $user->getId(),
                name: (string) $request->request->get('name', ''),
                description: (string) $request->request->get('description', ''),
            );

            $this->addFlash('success', 'Library created successfully.');

            return $this->redirectToLibrary($request, $library->getId());
        } catch (DomainException | InvalidArgumentException $exception) {
            $this->addFlash('error', $exception->getMessage());

            return $this->redirectToRoute('app_library_index', [
                '_locale' => $request->getLocale(),
            ]);
        }
    }

    #[Route(
        '/{libraryId}',
        name: 'app_library_show',
        requirements: ['libraryId' => '[0-9a-fA-F-]{36}'],
        methods: ['GET'],
    )]
    public function show(string $libraryId): Response
    {
        $user = $this->requireUser();

        try {
            $library = $this->libraryManagementService->getOwnedLibrary(
                $user->getId(),
                $libraryId,
            );
        } catch (DomainException) {
            throw $this->createNotFoundException('Library not found.');
        }

        return $this->render('library_workspace/show.html.twig', [
            'library' => $library,
            'versions' => $this->versionRepository->findByLibraryId(
                $library->getId(),
                self::PAGE_SIZE,
            ),
        ]);
    }

    #[Route(
        '/{libraryId}/rename',
        name: 'app_library_rename',
        requirements: ['libraryId' => '[0-9a-fA-F-]{36}'],
        methods: ['POST'],
    )]
    public function rename(Request $request, string $libraryId): Response
    {
        $user = $this->requireUser();

        $this->assertCsrfToken($request, 'rename_library_' . $libraryId);

        try {
            $this->libraryManagementService->renameLibrary(
                ownerId: $user->getId(),
                libraryId: $libraryId,
                newName: (string) $request->request->get('name', ''),
            );

            $this->addFlash('success', 'Library name updated successfully.');
        } catch (DomainException | InvalidArgumentException $exception) {
            $this->addFlash('error', $exception->getMessage());
        }

        return $this->redirectToLibrary($request, $libraryId);
    }

    #[Route(
        '/{libraryId}/description',
        name: 'app_library_update_description',
        requirements: ['libraryId' => '[0-9a-fA-F-]{36}'],
        methods: ['POST'],
    )]
    public function updateDescription(Request $request, string $libraryId): Response
    {
        $user = $this->requireUser();

        $this->assertCsrfToken($request, 'update_library_description_' . $libraryId);

        try {
            $this->libraryManagementService->updateDescription(
                ownerId: $user->getId(),
                libraryId: $libraryId,
                description: (string) $request->request->get('description', ''),
            );

            $this->addFlash('success', 'Library description updated successfully.');
        } catch (DomainException | InvalidArgumentException $exception) {
            $this->addFlash('error', $exception->getMessage());
        }

        return $this->redirectToLibrary($request, $libraryId);
    }

    #[Route(
        '/{libraryId}/archive',
        name: 'app_library_archive',
        requirements: ['libraryId' => '[0-9a-fA-F-]{36}'],
        methods: ['POST'],
    )]
    public function archive(Request $request, string $libraryId): Response
    {
        $user = $this->requireUser();

        $this->assertCsrfToken($request, 'archive_library_' . $libraryId);

        try {
            $this->libraryManagementService->archiveLibrary(
                $user->getId(),
                $libraryId,
            );

            $this->addFlash(
                'success',
                'Library archived. Its uploaded versions have been preserved.',
            );
        } catch (DomainException $exception) {
            $this->addFlash('error', $exception->getMessage());
        }

        return $this->redirectToLibrary($request, $libraryId);
    }

    #[Route(
        '/{libraryId}/restore',
        name: 'app_library_restore',
        requirements: ['libraryId' => '[0-9a-fA-F-]{36}'],
        methods: ['POST'],
    )]
    public function restore(Request $request, string $libraryId): Response
    {
        $user = $this->requireUser();

        $this->assertCsrfToken($request, 'restore_library_' . $libraryId);

        try {
            $this->libraryManagementService->restoreLibrary(
                $user->getId(),
                $libraryId,
            );

            $this->addFlash('success', 'Library restored successfully.');
        } catch (DomainException $exception) {
            $this->addFlash('error', $exception->getMessage());
        }

        return $this->redirectToLibrary($request, $libraryId);
    }

    #[Route(
        '/{libraryId}/versions',
        name: 'app_library_upload_version',
        requirements: ['libraryId' => '[0-9a-fA-F-]{36}'],
        methods: ['POST'],
    )]
    public function uploadVersion(Request $request, string $libraryId): Response
    {
        $user = $this->requireUser();

        $this->assertCsrfToken(
            $request,
            'upload_library_version_' . $libraryId,
        );

        try {
            $this->libraryManagementService->getOwnedLibrary(
                $user->getId(),
                $libraryId,
            );

            $archive = $request->files->get('archive');

            if (!$archive instanceof UploadedFile) {
                throw new InvalidArgumentException('Select a ZIP archive to upload.');
            }

            if (!$archive->isValid()) {
                throw new InvalidArgumentException(
                    'The uploaded file is invalid: ' . $archive->getErrorMessage(),
                );
            }

            $originalFilename = $archive->getClientOriginalName();

            if (strtolower(pathinfo($originalFilename, PATHINFO_EXTENSION)) !== 'zip') {
                throw new InvalidArgumentException('Only ZIP archives are accepted.');
            }

            $version = $this->archiveUploadService->uploadVersion(
                ownerId: $user->getId(),
                libraryId: $libraryId,
                versionNumber: (string) $request->request->get('version', ''),
                archivePath: $archive->getPathname(),
                originalFilename: $originalFilename,
            );

            $this->addFlash(
                'success',
                sprintf(
                    'Version %s was uploaded and passed secure archive validation.',
                    $version->getVersion()->value(),
                ),
            );
        } catch (DomainException | InvalidArgumentException | RuntimeException $exception) {
            $this->addFlash('error', $exception->getMessage());
        } catch (\Throwable $exception) {
            $this->logger->error(
                'Unexpected library archive upload failure.',
                [
                    'exception' => $exception,
                    'library_id' => $libraryId,
                    'owner_id' => $user->getId(),
                ],
            );

            $this->addFlash(
                'error',
                'The upload could not be completed because of an unexpected server error.',
            );
        }

        return $this->redirectToLibrary($request, $libraryId);
    }

    #[Route(
        '/{libraryId}/versions/{versionId}/retry-validation',
        name: 'app_library_retry_version_validation',
        requirements: [
            'libraryId' => '[0-9a-fA-F-]{36}',
            'versionId' => '[0-9a-fA-F-]{36}',
        ],
        methods: ['POST'],
    )]
    public function retryVersionValidation(
        Request $request,
        string $libraryId,
        string $versionId,
    ): Response {
        $user = $this->requireUser();

        $this->assertCsrfToken(
            $request,
            'retry_library_version_validation_' . $libraryId . '_' . $versionId,
        );

        try {
            $this->versionManagementService->retryValidation(
                ownerId: $user->getId(),
                libraryId: $libraryId,
                versionId: $versionId,
            );

            $this->addFlash(
                'success',
                'The rejected version has been returned to pending validation.',
            );
        } catch (DomainException $exception) {
            $this->addFlash('error', $exception->getMessage());
        }

        return $this->redirectToLibrary($request, $libraryId);
    }

    private function assertCsrfToken(Request $request, string $tokenId): void
    {
        if (!$this->isCsrfTokenValid(
            $tokenId,
            (string) $request->request->get('_token', ''),
        )) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }
    }

    private function redirectToLibrary(Request $request, string $libraryId): Response
    {
        return $this->redirectToRoute('app_library_show', [
            '_locale' => $request->getLocale(),
            'libraryId' => $libraryId,
        ]);
    }

    private function requireUser(): User
    {
        $user = $this->getUser();

        if (!$user instanceof User) {
            throw $this->createAccessDeniedException('Authentication is required.');
        }

        return $user;
    }
}
