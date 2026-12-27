<?php

declare(strict_types=1);

namespace App\Modules\User\Presentation\Controller\Admin;

use App\Modules\User\Application\Exception\UserStatusChangeException;
use App\Modules\User\Application\Service\UserAdministrationService;
use App\Modules\User\Domain\Entity\User;
use App\Modules\User\Domain\Enum\UserStatus;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Handles dedicated administrative user lifecycle operations.
 */
#[IsGranted('ROLE_ADMIN')]
final class UserStatusController extends AbstractController
{
    /**
     * Changes an account's status using a CSRF-protected POST request.
     */
    #[Route('/admin/users/{id}/status/{status}', name: 'admin_user_change_status', requirements: ['status' => 'active|suspended|deactivated',], methods: ['POST'])]
    public function changeStatus(string $id, string $status, Request $request, UserAdministrationService $administrationService,): RedirectResponse {

        $administrator = $this->getUser();

        if (!$administrator instanceof User) {
            throw $this->createAccessDeniedException('An authenticated administrator is required.');
        }

        if (!$this->isCsrfTokenValid('change_user_status_' . $id, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Invalid security token.');
        }

        $newStatus = UserStatus::tryFrom($status);

        if ($newStatus === null) {
            throw $this->createNotFoundException('Unknown account status.');
        }

        try {
            $administrationService->changeStatus($id, $administrator->getId(), $newStatus);

            $this->addFlash('success', 'The user account status has been updated.');
        }
        catch (UserStatusChangeException $exception) {
            $this->addFlash('danger', $exception->getMessage());
        }

        return $this->redirectToRoute('admin_dashboard');
    }
}
