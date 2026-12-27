<?php

declare(strict_types=1);

namespace App\Modules\Security\Presentation\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

/**
 * Handles the presentation of the platform login page.
 *
 * Authentication itself is delegated to Symfony Security's native
 * form_login mechanism. This controller only renders the login form
 * and retrieves the last authentication error and submitted identifier.
 */
final class LoginController extends AbstractController
{
    /**
     * Displays the login form and retrieves authentication feedback.
     *
     * Symfony's firewall intercepts POST requests to this route when
     * form_login is configured. Consequently, this action normally
     * renders the page for GET requests rather than validating passwords.
     *
     * @param AuthenticationUtils $authenticationUtils
     *        Provides the last authentication error and submitted identifier.
     *
     * @return Response The rendered login page.
     */
    #[Route('/{_locale<%app.supported_locales%>}/login', name: 'app_login', methods: ['GET', 'POST'])]
    public function login(AuthenticationUtils $authenticationUtils): Response {
        return $this->render('security/login.html.twig', [
            'last_username' => $authenticationUtils->getLastUsername(),
            'error' => $authenticationUtils->getLastAuthenticationError(),
        ]);
    }
}
