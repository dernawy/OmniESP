<?php

declare(strict_types=1);

namespace App\Tests\Modules\Deployment\Unit\Presentation\Controller;

use App\Modules\Deployment\Presentation\Controller\ProjectDeploymentController;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Attribute\Route;

final class ProjectDeploymentControllerTest extends TestCase
{
    public function testDeploymentControllerHasExpectedRoutePrefix(): void
    {
        $reflection = new \ReflectionClass(ProjectDeploymentController::class);

        $attributes = $reflection->getAttributes(Route::class);

        self::assertNotEmpty($attributes);

        /** @var Route $route */
        $route = $attributes[0]->newInstance();

        self::assertSame(
            '/{_locale<%app.supported_locales%>}/projects/{projectId}/firmware/{firmwareId}/deployments',
            $route->getPath()
        );
    }

    /**
     * @throws \ReflectionException
     */
    public function testDeploymentActionsHaveRouteAttributes(): void
    {
        $expectedMethods = [
            'index',
            'submit',
        ];

        $reflection = new \ReflectionClass(ProjectDeploymentController::class);

        foreach ($expectedMethods as $methodName) {
            self::assertTrue(
                $reflection->hasMethod($methodName),
                sprintf('Expected deployment action "%s" to exist.', $methodName)
            );

            self::assertNotEmpty(
                $reflection->getMethod($methodName)->getAttributes(Route::class),
                sprintf('Expected deployment action "%s" to have a Route attribute.', $methodName)
            );
        }
    }

    public function testDeploymentSubmissionIsPostOnly(): void
    {
        $reflection = new \ReflectionClass(ProjectDeploymentController::class);

        $method = $reflection->getMethod('submit');
        $attributes = $method->getAttributes(Route::class);

        self::assertNotEmpty($attributes);

        /** @var Route $route */
        $route = $attributes[0]->newInstance();

        self::assertSame(['POST'], $route->getMethods());
    }
}
