<?php

declare(strict_types=1);

namespace App\Modules\Admin\Presentation\Controller;

use App\Modules\User\Domain\Entity\User;
use EasyCorp\Bundle\EasyAdminBundle\Config\Assets;
use App\Modules\User\Presentation\Controller\Admin\UserCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminDashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\Dashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\MenuItem;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractDashboardController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Main administration dashboard for OmniESP.
 *
 * All administrative operations are managed through EasyAdmin.
 * Access is restricted to users with ROLE_ADMIN.
 */
#[AdminDashboard(routePath: '/admin', routeName: 'admin_dashboard')]
#[IsGranted('ROLE_ADMIN')]
final class AdminDashboardController extends AbstractDashboardController
{
    /**
     * Displays the administration dashboard.
     */
    public function index(): Response
    {
        return $this->render('modules/admin/dashboard.html.twig');
    }

    public function configureAssets(): Assets
    {
        return parent::configureAssets()
            ->addAssetMapperEntry('app');
    }

    /**
     * Configures the administration dashboard appearance and navigation.
     */
    public function configureDashboard(): Dashboard
    {
        return Dashboard::new()->setTitle('<i class="fa fa-solid fa-microchip"></i> OmniESP Administration')->setFaviconPath('favicon.ico');
    }

    /**
     * Defines the administrative navigation menu.
     */
    public function configureMenuItems(): iterable
    {
        yield MenuItem::linkToDashboard('Dashboard', 'fa fa-solid fa-gauge');

        yield MenuItem::section('User Management');

        yield MenuItem::linkTo(UserCrudController::class, 'Users', 'fa fa-solid fa-users');

        yield MenuItem::section('Platform');

        yield MenuItem::linkToRoute('Return to OmniESP', 'fa fa-solid fa-house', 'app_home');

        yield MenuItem::section('Platform Modules');

        yield MenuItem::linkToRoute('Feature Catalog', 'fa fa-list', 'admin_dashboard_feature_catalog_dashboard');

        yield MenuItem::linkToRoute('Projects', 'fa fa-solid fa-folder-open', 'admin_dashboard_projects_index');

        yield MenuItem::linkToRoute('Devices', 'fa fa-solid fa-microchip', 'admin_dashboard_devices_index');

        yield MenuItem::linkToRoute('Communications', 'fa fa-solid fa-diagram-project', 'admin_dashboard_communications_index',);
    }
}
