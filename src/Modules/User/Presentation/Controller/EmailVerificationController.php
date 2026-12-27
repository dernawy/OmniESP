<?php

declare(strict_types=1);

namespace App\Modules\User\Presentation\Controller;

use App\Modules\User\Application\Service\EmailVerificationService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Handles account email verification requests.
 *
 * Users arrive here by clicking the verification link sent
 * to their registered email address.
 */
final class EmailVerificationController extends AbstractController
{
    /**
     * Verifies the supplied token and activates the corresponding account.
     *
     * Invalid, expired, already-used or unknown tokens are rejected
     * by the application verification service.
     */
    #[Route('/{_locale<%app.supported_locales%>}/verify-email/{token}', name: 'app_verify_email', requirements: ['token' => '[a-f0-9]{64}'], methods: ['GET'])]
    public function verify(string $token, EmailVerificationService $verificationService): RedirectResponse {

        try {
            // Validate the token and activate the account.
            $verificationService->verifyToken($token);

            $this->addFlash('success', 'Your email address has been verified. You can now log in.');
        }
        catch (\Throwable) {
            // Do not expose internal errors or verification token details.
            $this->addFlash('danger', 'This verification link is invalid, expired or has already been used.');
        }

        return $this->redirectToRoute('app_login');
    }
}
