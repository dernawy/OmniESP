<?php

declare(strict_types=1);

namespace App\Tests\Modules\Project\Unit\Presentation\Controller;

use App\Modules\Project\Presentation\Controller\ProjectFeatureParameterController;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Attribute\Route;

final class ProjectFeatureParameterControllerTest extends TestCase
{
    public function testParameterManagementRouteIsRegistered(): void
    {
        $reflection = new \ReflectionClass(ProjectFeatureParameterController::class);

        $attributes = $reflection->getAttributes(Route::class);

        self::assertNotEmpty($attributes);

        /** @var Route $classRoute */
        $classRoute = $attributes[0]->newInstance();

        self::assertSame(
            '/{_locale<%app.supported_locales%>}/projects/{projectId}/configurations/{configurationId}/parameters',
            $classRoute->getPath()
        );
    }

    /**
     * @throws \ReflectionException
     */
    public function testParameterManagementActionSupportsGetAndPost(): void
    {
        $reflection = new \ReflectionClass(ProjectFeatureParameterController::class);

        $method = $reflection->getMethod('manageParameters');
        $attributes = $method->getAttributes(Route::class);

        self::assertNotEmpty($attributes);

        /** @var Route $route */
        $route = $attributes[0]->newInstance();

        self::assertSame('app_project_feature_parameters', $route->getName());
        self::assertSame(['GET', 'POST'], $route->getMethods());
    }
}
