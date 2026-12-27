<?php

declare(strict_types=1);

namespace App\Modules\User\Presentation\Controller;

use App\Modules\User\Application\Service\PasswordResetMailer;
use App\Modules\User\Application\Service\PasswordResetService;
use App\Modules\User\Domain\Repository\UserRepositoryInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

final class ForgotPasswordController extends AbstractController
{
    /**
     * Displays the password recovery form and processes reset requests.
     *
     * Requests are rate-limited by client IP to reduce automated abuse.
     * The response remains generic so that the page does not reveal
     * whether an email address belongs to an existing account.
     * @throws TransportExceptionInterface
     * @throws \DateMalformedIntervalStringException
     */
    #[Route('/{_locale<%app.supported_locales%>}/forgot-password', name: 'app_forgot_password', methods: ['GET', 'POST'])]
    public function request(Request $request, PasswordResetService $passwordResetService, PasswordResetMailer $passwordResetMailer, UserRepositoryInterface $userRepository,CsrfTokenManagerInterface $csrfTokenManager, #[Autowire(service: 'limiter.password_reset')] RateLimiterFactory $passwordResetLimiter): Response {
        if ($request->isMethod('POST')) {
            // Validate the CSRF token before processing the submitted email.
            $submittedToken = (string) $request->request->get('_csrf_token', '');

            if (!$csrfTokenManager->isTokenValid(new CsrfToken('forgot_password', $submittedToken))) {
                throw $this->createAccessDeniedException('Invalid security token.');
            }

            // Normalize the client IP before using it as the limiter key.
            $clientIp = $request->getClientIp() ?? 'unknown';

            // Consume one request from this client's rate-limit allowance.
            $limit = $passwordResetLimiter->create($clientIp)->consume(1);

            $email = mb_strtolower(trim((string) $request->request->get('email', '')));

            // Only process the request when the rate limit allows it.
            if ($limit->isAccepted() && $email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $resetToken = $passwordResetService->requestPasswordReset($email);

                // Send an email only when an eligible account was found.
                if ($resetToken !== null) {
                    $user = $userRepository->findByEmail($email);

                    if ($user !== null) {
                        $passwordResetMailer->sendPasswordResetEmail($user->getEmail(), $user->getFirstName(), $resetToken, $request->getLocale());
                    }
                }
            }

            // Keep the same message for valid, unknown, and rate-limited requests.
            $this->addFlash('success', 'If an eligible account exists for that email address, a password-reset link will be sent.');

            return $this->redirectToRoute('app_forgot_password', ['_locale' => $request->getLocale(),]);
        }

        return $this->render('password_recovery/forgot_password.html.twig');
    }
}
