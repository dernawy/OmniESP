<?php

declare(strict_types=1);

namespace App\Modules\User\Presentation\Controller\Admin;

use App\Modules\User\Application\Exception\UserRoleManagementException;
use App\Modules\User\Application\Service\UserRoleManagementService;
use App\Modules\User\Domain\Entity\User;
use App\Modules\User\Domain\Repository\UserRepositoryInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Provides a dedicated interface for managing ROLE_ADMIN.
 *
 * Only super administrators may access these operations.
 */
#[IsGranted('ROLE_SUPER_ADMIN')]
final class UserRoleController extends AbstractController
{
    /**
     * Displays administrator privilege management for a user.
     */
    #[Route('/admin/users/{id}/roles', name: 'admin_user_roles', requirements: ['id' => '[a-fA-F0-9-]{36}'], methods: ['GET'])]
    public function index(string $id, UserRepositoryInterface $userRepository,): Response {

        $user = $userRepository->findById($id);

        if ($user === null) {
            throw $this->createNotFoundException('The requested user does not exist.');
        }

        return $this->render('admin/user_roles.html.twig', [
                'managedUser' => $user,
            ]
        );
    }

    /**
     * Applies an administrator privilege modification.
     */
    #[Route('/admin/users/{id}/roles', name: 'admin_user_roles_update', requirements: ['id' => '[a-fA-F0-9-]{36}'], methods: ['POST'])]
    public function update(string $id, Request $request, UserRoleManagementService $roleManagementService,): RedirectResponse {
        $currentAdministrator = $this->getUser();

        if (!$currentAdministrator instanceof User) {
            throw $this->createAccessDeniedException();
        }

        if (!$this->isCsrfTokenValid('manage_user_roles_' . $id, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Invalid security token.');
        }

        $enabled = $request->request->get('administrator') === '1';

        try {

            $roleManagementService->setAdministratorPrivilege($id, $currentAdministrator->getId(), $enabled);

            $this->addFlash('success', 'Administrator privileges have been updated.');
        }
        catch (UserRoleManagementException $exception) {
            $this->addFlash('danger', $exception->getMessage());
        }

        return $this->redirectToRoute('admin_user_roles', ['id' => $id]);
    }
}
