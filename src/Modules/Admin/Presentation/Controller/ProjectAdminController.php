<?php

declare(strict_types=1);

namespace App\Modules\Admin\Presentation\Controller;

use App\Modules\Project\Application\Service\ProjectInvitationManagementService;
use App\Modules\Project\Application\Service\ProjectMembershipManagementService;
use App\Modules\Project\Domain\Enum\ProjectMemberRole;
use App\Modules\Project\Domain\Repository\ProjectInvitationRepositoryInterface;
use App\Modules\Project\Domain\Repository\ProjectMemberRepositoryInterface;
use App\Modules\Project\Domain\Repository\ProjectRepositoryInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use App\Modules\Project\Domain\Repository\ProjectRevisionRepositoryInterface;
use App\Modules\Project\Domain\Repository\ProjectRevisionChangeRepositoryInterface;
use App\Modules\Project\Application\Service\ProjectDraftManagementService;
use App\Modules\Project\Application\Service\ProjectLifecycleService;
use App\Modules\Project\Application\Service\ProjectPublicationService;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Provides administrative read-only access to the project catalogue.
 *
 * Project mutations remain delegated to Project application services.
 */
#[IsGranted('ROLE_ADMIN')]
#[AdminRoute(path: '/projects', name: 'projects')]
final class ProjectAdminController extends AbstractController
{
    private const PAGE_SIZE = 50;

    /**
     * Creates the project administration controller.
     *
     * @param ProjectRepositoryInterface $projectRepository
     * @param ProjectRevisionRepositoryInterface $revisionRepository
     * @param ProjectRevisionChangeRepositoryInterface $revisionChangeRepository
     * @param ProjectDraftManagementService $draftManagementService
     * @param ProjectLifecycleService $projectLifecycleService
     * @param ProjectPublicationService $projectPublicationService
     * @param ProjectMemberRepositoryInterface $memberRepository
     * @param ProjectInvitationRepositoryInterface $invitationRepository
     * @param ProjectMembershipManagementService $membershipManagementService
     * @param ProjectInvitationManagementService $invitationManagementService
     */
    public function __construct(
        private readonly ProjectRepositoryInterface $projectRepository,
        private readonly ProjectRevisionRepositoryInterface $revisionRepository,
        private readonly ProjectRevisionChangeRepositoryInterface $revisionChangeRepository,
        private readonly ProjectDraftManagementService $draftManagementService,
        private readonly ProjectLifecycleService $projectLifecycleService,
        private readonly ProjectPublicationService $projectPublicationService,
        private readonly ProjectMemberRepositoryInterface $memberRepository,
        private readonly ProjectInvitationRepositoryInterface $invitationRepository,
        private readonly ProjectMembershipManagementService $membershipManagementService,
        private readonly ProjectInvitationManagementService $invitationManagementService,
    ) {
    }

    /**
     * Displays the most recently updated projects.
     *
     * @return Response Rendered project administration page.
     */
    #[AdminRoute(path: '', name: 'index', options: ['methods' => ['GET']])]
    public function index(): Response
    {
        $projects = $this->projectRepository->findAllOrderedByUpdatedAt(self::PAGE_SIZE);

        return $this->render('modules/admin/project/index.html.twig', [
            'projects' => $projects,
            'page_size' => self::PAGE_SIZE,
        ]);
    }

    /**
     * Displays project details and its published revision history.
     *
     * The page is read-only. Project lifecycle changes must go through
     * the Project application services.
     */
    #[AdminRoute(path: '/{id}', name: 'show', options: ['methods' => ['GET'], 'requirements' => ['id' => '[0-9a-fA-F-]{36}']])]
    public function show(string $id): Response
    {
        $project = $this->projectRepository->findById($id);

        if ($project === null) {
            throw $this->createNotFoundException('Project not found.');
        }

        $revisions = $this->revisionRepository->findByProject($project->getId(), 50, 0);

        return $this->render('modules/admin/project/show.html.twig', [
            'project' => $project,
            'revisions' => $revisions,
        ]);
    }

    /**
     * Displays an immutable published revision and its recorded changes.
     */
    #[AdminRoute(path: '/{projectId}/revisions/{revisionNumber}', name: 'revision_show', options: ['methods' => ['GET'], 'requirements' => ['projectId' => '[0-9a-fA-F-]{36}', 'revisionNumber' => '\d+']])]
    public function showRevision(string $projectId, int $revisionNumber): Response {

        $project = $this->projectRepository->findById($projectId);

        if ($project === null) {
            throw $this->createNotFoundException('Project not found.');
        }

        $revision = $this->revisionRepository->findByProjectAndNumber($projectId, $revisionNumber);

        if ($revision === null) {
            throw $this->createNotFoundException('Project revision not found.');
        }

        $changes = $this->revisionChangeRepository->findByRevisionId($revision->getId());

        return $this->render('modules/admin/project/revision.html.twig', [
            'project' => $project,
            'revision' => $revision,
            'changes' => $changes,
        ]);
    }

    /**
     * Starts a new working draft for a project.
     *
     * @param string $id The project identifier.
     * @param Request $request The HTTP request containing the CSRF token.
     *
     * @return RedirectResponse Redirects to the project detail page.
     */
    #[AdminRoute(
        path: '/{id}/draft/start',
        name: 'draft_start',
        options: [
            'methods' => ['POST'],
            'requirements' => [
                'id' => '[0-9a-fA-F-]{36}',
            ],
        ],
    )]
    public function startDraft(string $id, Request $request): RedirectResponse
    {
        $this->validateProjectActionToken($id, 'start_draft', $request);

        try {
            $this->draftManagementService->startDraft($id);
        } catch (\DomainException $exception) {
            return $this->handleProjectActionFailure($exception, $id, 'The project draft could not be started.');
        }

        $this->addFlash('success', 'The project draft was started successfully.');

        return $this->redirectToRoute('admin_dashboard_projects_show', [
            'id' => $id,
        ]);
    }

    /**
     * Discards the current working draft of a project.
     *
     * @param string $id The project identifier.
     * @param Request $request The HTTP request containing the CSRF token.
     *
     * @return RedirectResponse Redirects to the project detail page.
     */
    #[AdminRoute(
        path: '/{id}/draft/discard',
        name: 'draft_discard',
        options: [
            'methods' => ['POST'],
            'requirements' => [
                'id' => '[0-9a-fA-F-]{36}',
            ],
        ],
    )]
    public function discardDraft(string $id, Request $request): RedirectResponse
    {
        $this->validateProjectActionToken($id, 'discard_draft', $request);

        try {
            $this->draftManagementService->discardDraft($id);
        }
        catch (\DomainException $exception) {
            return $this->handleProjectActionFailure($exception, $id, 'The project draft could not be discarded.');
        }

        $this->addFlash('success', 'The project draft was discarded successfully.');

        return $this->redirectToRoute('admin_dashboard_projects_show', [
            'id' => $id,
        ]);
    }

    /**
     * Publishes the current project draft as an immutable revision.
     *
     * @param string $id The project identifier.
     * @param Request $request The HTTP request containing the CSRF token.
     *
     * @return RedirectResponse Redirects to the project detail page.
     */
    #[AdminRoute(path: '/{id}/publish', name: 'publish', options: ['methods' => ['POST'], 'requirements' => ['id' => '[0-9a-fA-F-]{36}'],],)]
    public function publish(string $id, Request $request): RedirectResponse
    {
        $this->validateProjectActionToken($id, 'publish', $request);

        $authorId = $this->getAuthenticatedUserId();

        try {
            $this->projectPublicationService->publish($id, $authorId);
        }
        catch (\DomainException $exception) {
            return $this->handleProjectActionFailure($exception, $id, 'The project could not be published.');
        }

        $this->addFlash('success', 'The project was published successfully.');

        return $this->redirectToRoute('admin_dashboard_projects_show', [
            'id' => $id,
        ]);
    }

    /**
     * Activates a project after its initial draft has been published.
     *
     * @param string $id The project identifier.
     * @param Request $request The HTTP request containing the CSRF token.
     *
     * @return RedirectResponse Redirects to the project detail page.
     */
    #[AdminRoute(
        path: '/{id}/activate',
        name: 'activate',
        options: [
            'methods' => ['POST'],
            'requirements' => [
                'id' => '[0-9a-fA-F-]{36}',
            ],
        ],
    )]
    public function activate(string $id, Request $request): RedirectResponse
    {
        $this->validateProjectActionToken($id, 'activate', $request);

        try {
            $this->projectLifecycleService->activate($id);
        }
        catch (\DomainException $exception) {
            return $this->handleProjectActionFailure($exception, $id, 'The project could not be activated.');
        }

        $this->addFlash('success', 'The project was activated successfully.');

        return $this->redirectToRoute('admin_dashboard_projects_show', [
            'id' => $id,
        ]);
    }

    /**
     * Archives a project without changing the lifecycle of its devices.
     *
     * @param string $id The project identifier.
     * @param Request $request The HTTP request containing the CSRF token.
     *
     * @return RedirectResponse Redirects to the project detail page.
     */
    #[AdminRoute(
        path: '/{id}/archive',
        name: 'archive',
        options: [
            'methods' => ['POST'],
            'requirements' => [
                'id' => '[0-9a-fA-F-]{36}',
            ],
        ],
    )]
    public function archive(string $id, Request $request): RedirectResponse
    {
        $this->validateProjectActionToken($id, 'archive', $request);

        try {
            $this->projectLifecycleService->archive($id);
        }
        catch (\DomainException $exception) {
            return $this->handleProjectActionFailure($exception, $id, 'The project could not be archived.');
        }

        $this->addFlash('success', 'The project was archived successfully.');

        return $this->redirectToRoute('admin_dashboard_projects_show', [
            'id' => $id,
        ]);
    }

    /**
     * Displays project members and invitations.
     *
     * Raw invitation tokens and token hashes are never exposed by this page.
     */
    #[AdminRoute(path: '/{id}/access', name: 'access', options: ['methods' => ['GET'], 'requirements' => ['id' => '[0-9a-fA-F-]{36}']])]
    public function access(string $id): Response
    {
        $project = $this->projectRepository->findById($id);

        if ($project === null) {
            throw $this->createNotFoundException('Project not found.');
        }

        return $this->render('modules/admin/project/access.html.twig', [
            'project' => $project,
            'members' => $this->memberRepository->findByProject($id),
            'invitations' => $this->invitationRepository->findByProject($id),
            'member_roles' => ProjectMemberRole::cases(),
        ]);
    }

    /**
     * Changes the role of an existing project member.
     */
    #[AdminRoute(path: '/{projectId}/members/{memberId}/role', name: 'member_role', options: ['methods' => ['POST'], 'requirements' => ['projectId' => '[0-9a-fA-F-]{36}', 'memberId' => '[0-9a-fA-F-]{36}']])]
    public function changeMemberRole(string $projectId, string $memberId, Request $request): RedirectResponse {

        $this->validateProjectActionToken($projectId, 'member_role_' . $memberId, $request);

        $roleValue = $request->request->get('role');

        if (!is_string($roleValue) || ($role = ProjectMemberRole::tryFrom($roleValue)) === null) {
            throw $this->createNotFoundException('Invalid member role.');
        }

        $this->membershipManagementService->changeMemberRole($this->getAuthenticatedUserId(), $projectId, $memberId, $role);

        $this->addFlash('success', 'The project member role was updated.');

        return $this->redirectToRoute('admin_dashboard_projects_access', ['id' => $projectId]);
    }

    /**
     * Revokes an existing project membership.
     */
    #[AdminRoute(path: '/{projectId}/members/{memberId}/revoke', name: 'member_revoke', options: ['methods' => ['POST'], 'requirements' => ['projectId' => '[0-9a-fA-F-]{36}', 'memberId' => '[0-9a-fA-F-]{36}']])]
    public function revokeMember(string $projectId, string $memberId, Request $request): RedirectResponse {

        $this->validateProjectActionToken($projectId, 'member_revoke_' . $memberId, $request);

        $this->membershipManagementService->revokeMember($this->getAuthenticatedUserId(), $projectId, $memberId);

        $this->addFlash('success', 'The project membership was revoked.');

        return $this->redirectToRoute('admin_dashboard_projects_access', ['id' => $projectId]);
    }

    /**
     * Revokes a pending project invitation.
     */
    #[AdminRoute(path: '/{projectId}/invitations/{invitationId}/revoke', name: 'invitation_revoke', options: ['methods' => ['POST'], 'requirements' => ['projectId' => '[0-9a-fA-F-]{36}', 'invitationId' => '[0-9a-fA-F-]{36}']])]
    public function revokeInvitation(string $projectId, string $invitationId, Request $request): RedirectResponse {

        $this->validateProjectActionToken($projectId, 'invitation_revoke_' . $invitationId, $request);

        $this->invitationManagementService->revoke($this->getAuthenticatedUserId(), $projectId, $invitationId);

        $this->addFlash('success', 'The project invitation was revoked.');

        return $this->redirectToRoute('admin_dashboard_projects_access', ['id' => $projectId]);
    }

    /**
     * Validates the CSRF token for a project administration action.
     *
     * The token identifier must match the identifier generated by the
     * corresponding Twig form.
     *
     * @param string $projectId The project identifier.
     * @param string $action The action identifier.
     * @param Request $request The HTTP request.
     *
     * @throws AccessDeniedHttpException When the CSRF token is invalid.
     */
    private function validateProjectActionToken(string $projectId, string $action, Request $request): void {

        $token = $request->request->get('_token');
        $tokenId = sprintf('project_%s_%s', $action, $projectId);

        if (!is_string($token) || !$this->isCsrfTokenValid($tokenId, $token)) {
            throw new AccessDeniedHttpException('Invalid CSRF token.');
        }
    }

    /**
     * Gets the UUID of the currently authenticated administrator.
     *
     * The Project module records the actual account UUID as revision author;
     * the login identifier (such as an email address) must not be used here.
     */
    private function getAuthenticatedUserId(): string
    {
        $user = $this->getUser();

        if (!is_object($user) || !method_exists($user, 'getId')) {
            throw $this->createAccessDeniedException('The authenticated account does not expose a user identifier.');
        }

        $userId = $user->getId();

        if (!is_string($userId) || $userId === '') {
            throw $this->createAccessDeniedException('The authenticated account has an invalid user identifier.');
        }

        return $userId;
    }

    /**
     * Loads a project or returns an HTTP 404 response.
     */
    private function getRequiredProject(string $projectId): \App\Modules\Project\Domain\Entity\Project
    {
        $project = $this->projectRepository->findById($projectId);

        if ($project === null) {
            throw $this->createNotFoundException('Project not found.');
        }

        return $project;
    }

    /**
     * Handles an expected domain failure during a project administration action.
     *
     * The administrator receives a safe message instead of internal exception
     * details. Unexpected infrastructure and programming errors are not caught.
     *
     * @param \DomainException $exception The domain-operation failure.
     * @param string $projectId The affected project identifier.
     * @param string $fallbackMessage The safe message displayed to the administrator.
     *
     * @return RedirectResponse Redirects to the project detail page.
     */
    private function handleProjectActionFailure(\DomainException $exception, string $projectId, string $fallbackMessage): RedirectResponse {

        $this->addFlash('danger', $fallbackMessage);

        return $this->redirectToRoute('admin_dashboard_projects_show', [
            'id' => $projectId,
        ]);
    }
}
