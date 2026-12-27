<?php

declare(strict_types=1);

namespace App\Modules\User\Presentation\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Handles the application's localized home entry point.
 */
final class HomeController extends AbstractController
{
    #[Route('/{_locale<%app.supported_locales%>}', name: 'app_home', methods: ['GET'])]
    public function index(string $_locale): Response
    {
        if (!$this->getUser()) {
            return $this->redirectToRoute('app_login', [
                '_locale' => $_locale,
            ]);
        }

        if ($this->isGranted('ROLE_ADMIN')) {
            return $this->redirectToRoute('admin_dashboard');
        }

        return $this->redirectToRoute('app_user_profile', [
            '_locale' => $_locale,
        ]);
    }
}
