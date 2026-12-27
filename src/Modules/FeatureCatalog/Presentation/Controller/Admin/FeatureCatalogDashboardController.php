<?php

declare(strict_types=1);

namespace App\Modules\FeatureCatalog\Presentation\Controller\Admin;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Provides the FeatureCatalog administration landing page.
 *
 * This controller remains inside the FeatureCatalog module. It uses
 * the existing EasyAdmin layout rather than creating a separate
 * administration system or dashboard.
 */
#[IsGranted('ROLE_ADMIN')]
#[AdminRoute(path: '/feature-catalog', name: 'feature_catalog')]
final class FeatureCatalogDashboardController extends AbstractController
{
    /**
     * Displays the FeatureCatalog administration landing page.
     *
     * @return Response The rendered administration page.
     */
    #[AdminRoute(path: '', name: 'dashboard', options: ['methods' => ['GET']])]
    public function index(): Response
    {
        return $this->render('modules/admin/feature_catalog/dashboard.html.twig');
    }
}
