<?php

declare(strict_types=1);

namespace App\Modules\User\Presentation\Controller;

use App\Modules\User\Application\Service\EmailChangeService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use App\Modules\User\Application\Service\AccountSecurityMailer;


/**
 * Handles confirmation of pending account email-address changes.
 *
 * GET requests only display the confirmation page.
 * The actual email change requires a CSRF-protected POST request.
 */
final class EmailChangeVerificationController extends AbstractController
{
    /**
     * Displays the email-change confirmation page.
     *
     * This action deliberately does not change the user's email address.
     * This makes the verification link safe against automatic link
     * previews and email security scanners.
     *
     * @param string $token The plaintext verification token from the URL.
     * @param EmailChangeService $emailChangeService Validates the token.
     */
    #[Route('/{_locale<%app.supported_locales%>}/verify-email-change/{token}', name: 'app_verify_email_change', requirements: ['token' => '[a-f0-9]{64}'], methods: ['GET'],)]
    public function confirmPage(string $token, EmailChangeService $emailChangeService,): Response {

        if (!$emailChangeService->isTokenValid($token)) {
            $this->addFlash('error', 'This email-change verification link is invalid or has expired.',);

            return $this->redirectToRoute('app_login');
        }

        $response = $this->render('email/email_change_confirmation.html.twig', [
                'token' => $token,
            ],
        );

        return $this->secureVerificationResponse($response);
    }

    /**
     * Completes the email-address change after explicit confirmation.
     *
     * The CSRF token prevents another website from submitting the
     * confirmation request on behalf of the account holder.
     *
     * @param Request $request The submitted HTTP request.
     * @param string $token The plaintext verification token.
     * @param EmailChangeService $emailChangeService Performs verification.
     */
    #[Route('/{_locale<%app.supported_locales%>}/verify-email-change/{token}', name: 'app_verify_email_change_submit', requirements: ['token' => '[a-f0-9]{64}'], methods: ['POST'],)]
    public function verify(Request $request, string $token, EmailChangeService $emailChangeService, AccountSecurityMailer $accountSecurityMailer,): Response {

        if (!$this->isCsrfTokenValid('verify_email_change', (string) $request->request->get('_token'),)) {

            $this->addFlash('error', 'The confirmation request could not be validated. Please try again.',);

            return $this->redirectToRoute('app_login');
        }

        $changeResult = $emailChangeService->verifyEmailChange($token);

        if ($changeResult !== null) {

            // Notify the previous email address about the successful change.
            $accountSecurityMailer->sendEmailChangedNotification($changeResult['previousEmail'], $changeResult['newEmail'], $changeResult['firstName'],);

            $this->addFlash('success', 'Your email address has been changed successfully. You can now sign in using your new email address.',);

        }
        else
        {

            $this->addFlash('error', 'This email-change verification link is invalid, has expired, or can no longer be used.',);
        }

        return $this->redirectToRoute('app_login');
    }

    /**
     * Applies security headers to responses containing a verification token.
     *
     * These headers prevent caching, search-engine indexing, and leaking
     * the verification URL through the HTTP Referer header.
     */
    private function secureVerificationResponse(Response $response): Response
    {
        $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, private',);

        $response->headers->set('Pragma', 'no-cache');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }
}
