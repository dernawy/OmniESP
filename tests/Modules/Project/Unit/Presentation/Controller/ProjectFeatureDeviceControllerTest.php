<?php

declare(strict_types=1);

namespace App\Tests\Modules\Project\Unit\Presentation\Controller;

use App\Modules\Project\Presentation\Controller\ProjectFeatureDeviceController;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Attribute\Route;

final class ProjectFeatureDeviceControllerTest extends TestCase
{
    public function testDeviceAssignmentRouteIsRegistered(): void
    {
        $reflection = new \ReflectionClass(ProjectFeatureDeviceController::class);

        $attributes = $reflection->getAttributes(Route::class);

        self::assertNotEmpty($attributes);

        /** @var Route $classRoute */
        $classRoute = $attributes[0]->newInstance();

        self::assertSame(
            '/{_locale<%app.supported_locales%>}/projects/{projectId}/configurations/{configurationId}/devices',
            $classRoute->getPath()
        );
    }

    /**
     * @throws \ReflectionException
     */
    public function testDeviceAssignmentActionSupportsGetAndPost(): void
    {
        $reflection = new \ReflectionClass(ProjectFeatureDeviceController::class);

        $method = $reflection->getMethod('assignDevices');
        $attributes = $method->getAttributes(Route::class);

        self::assertNotEmpty($attributes);

        /** @var Route $route */
        $route = $attributes[0]->newInstance();

        self::assertSame('app_project_feature_devices', $route->getName());
        self::assertSame(['GET', 'POST'], $route->getMethods());
    }
}
