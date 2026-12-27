<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Presentation\Controller\Admin;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Provides the central administration dashboard for the Hardware module.
 *
 * This dashboard is deliberately independent from the platform-wide
 * AdminDashboardController. It centralizes navigation to the different
 * hardware administration areas without taking ownership of their
 * business logic.
 *
 * All hardware administration operations remain delegated to their
 * dedicated controllers and application services.
 */
#[Route('/admin/hardware', name: 'admin_hardware_')]
#[IsGranted('ROLE_ADMIN')]
final class HardwareDashboardController extends AbstractController
{
    /**
     * Displays the Hardware Administration Dashboard.
     *
     * The dashboard provides links to existing hardware administration
     * listing pages and creation workflows.
     *
     * Only routes that currently exist are referenced by the template.
     * Administration areas without a general listing route are displayed
     * as unavailable entry points until their controllers are implemented.
     *
     * @return Response The rendered Hardware Administration Dashboard.
     */
    #[Route('', name: 'dashboard', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render(
            'modules/admin/hardware/dashboard/index.html.twig'
        );
    }
}
