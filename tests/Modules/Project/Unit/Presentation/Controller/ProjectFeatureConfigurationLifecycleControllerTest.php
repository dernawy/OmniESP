<?php

declare(strict_types=1);

namespace App\Tests\Modules\Project\Unit\Presentation\Controller;

use App\Modules\Project\Presentation\Controller\ProjectFeatureConfigurationLifecycleController;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Attribute\Route;

final class ProjectFeatureConfigurationLifecycleControllerTest extends TestCase
{
    public function testReadyActionIsPostOnly(): void
    {
        $reflection = new \ReflectionClass(
            ProjectFeatureConfigurationLifecycleController::class
        );

        $method = $reflection->getMethod('markReady');
        $attributes = $method->getAttributes(Route::class);

        self::assertNotEmpty($attributes);

        /** @var Route $route */
        $route = $attributes[0]->newInstance();

        self::assertSame('app_project_feature_configuration_ready', $route->getName());
        self::assertSame(['POST'], $route->getMethods());
    }

    public function testReopenActionIsPostOnly(): void
    {
        $reflection = new \ReflectionClass(
            ProjectFeatureConfigurationLifecycleController::class
        );

        $method = $reflection->getMethod('reopen');
        $attributes = $method->getAttributes(Route::class);

        self::assertNotEmpty($attributes);

        /** @var Route $route */
        $route = $attributes[0]->newInstance();

        self::assertSame('app_project_feature_configuration_reopen', $route->getName());
        self::assertSame(['POST'], $route->getMethods());
    }
}
