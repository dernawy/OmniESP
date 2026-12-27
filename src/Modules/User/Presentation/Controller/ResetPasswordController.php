<?php

declare(strict_types=1);

namespace App\Modules\User\Presentation\Controller;

use App\Modules\User\Application\Service\PasswordResetService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

final class ResetPasswordController extends AbstractController
{
    /**
     * Displays the password-reset form and processes password changes.
     *
     * The reset token is checked before displaying the form and checked
     * again by the application service when the password is changed.
     * Responses are protected against caching and referrer disclosure.
     */
    #[Route('/{_locale<%app.supported_locales%>}/reset-password/{token}', name: 'app_reset_password', requirements: ['token' => '[a-f0-9]{64}'], methods: ['GET', 'POST'])]
    public function reset(string $token, Request $request, PasswordResetService $passwordResetService, CsrfTokenManagerInterface $csrfTokenManager): Response {
        // Reject invalid, expired, or already-used reset links.
        if (!$passwordResetService->isTokenValid($token)) {
            $this->addFlash('danger', 'This password-reset link is invalid, expired or has already been used.');

            return $this->protectResponse($this->redirectToRoute('app_forgot_password', ['_locale' => $request->getLocale(),]));
        }

        if ($request->isMethod('POST')) {
            // Validate the form's CSRF token.
            $submittedToken = (string) $request->request->get('_csrf_token', '');

            if (!$csrfTokenManager->isTokenValid(new CsrfToken('reset_password', $submittedToken))) {
                throw $this->createAccessDeniedException('Invalid security token.');
            }

            $password = (string) $request->request->get('password', '');
            $confirmation = (string) $request->request->get('password_confirmation', '');

            // Ensure that both password fields contain the same value.
            if (!hash_equals($password, $confirmation)) {
                $this->addFlash('danger', 'The password confirmation does not match.');

                return $this->protectResponse($this->redirectToRoute('app_reset_password', ['_locale' => $request->getLocale(), 'token' => $token,]));
            }

            // Apply the same password length limits as registration.
            if (mb_strlen($password) < 12 || strlen($password) > 4096) {
                $this->addFlash('danger', 'The password must contain at least 12 characters.');

                return $this->protectResponse($this->redirectToRoute('app_reset_password', ['_locale' => $request->getLocale(), 'token' => $token,]));
            }

            // The service checks token usability again before changing the password.
            $success = $passwordResetService->resetPassword($token, $password);

            if (!$success) {
                $this->addFlash('danger', 'This password-reset link is no longer valid. Please request a new one.');

                return $this->protectResponse($this->redirectToRoute('app_forgot_password', ['_locale' => $request->getLocale(),]));
            }

            $this->addFlash('success', 'Your password has been changed successfully. You can now sign in.');

            return $this->protectResponse($this->redirectToRoute('app_login', ['_locale' => $request->getLocale(),]));
        }

        // Render the reset form only after the token has been validated.
        $response = $this->render('password_recovery/reset_password.html.twig', ['token' => $token,]);

        return $this->protectResponse($response);
    }

    /**
     * Adds security headers to prevent caching and referrer disclosure.
     *
     * @param Response $response The response to protect.
     *
     * @return Response The response with the required security headers.
     */
    private function protectResponse(Response $response): Response
    {
        $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, private');

        $response->headers->set('Pragma', 'no-cache');

        $response->headers->set('Referrer-Policy', 'no-referrer');

        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }
}
