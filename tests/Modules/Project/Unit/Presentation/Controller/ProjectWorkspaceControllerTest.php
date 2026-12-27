<?php


declare(strict_types=1);

namespace App\Tests\Modules\Project\Unit\Presentation\Controller;

use App\Modules\Project\Presentation\Controller\ProjectWorkspaceController;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Attribute\Route;

final class ProjectWorkspaceControllerTest extends TestCase
{
    public function testProjectWorkspaceControllerHasExpectedRoutePrefix(): void
    {
        $reflection = new \ReflectionClass(ProjectWorkspaceController::class);

        $attributes = $reflection->getAttributes(Route::class);

        self::assertNotEmpty($attributes);

        /** @var Route $route */
        $route = $attributes[0]->newInstance();

        self::assertSame(
            '/{_locale<%app.supported_locales%>}/projects',
            $route->getPath()
        );
    }

    /**
     * @throws \ReflectionException
     */
    public function testProjectWorkspaceActionsHaveRouteAttributes(): void
    {
        $expectedMethods = [
            'index',
            'new',
            'show',
            'addFeature',
            'removeFeature',
            'validateConfiguration',
        ];

        $reflection = new \ReflectionClass(ProjectWorkspaceController::class);

        foreach ($expectedMethods as $methodName) {
            self::assertTrue(
                $reflection->hasMethod($methodName),
                sprintf('Expected controller method "%s" to exist.', $methodName)
            );

            $method = $reflection->getMethod($methodName);

            self::assertNotEmpty(
                $method->getAttributes(Route::class),
                sprintf('Expected "%s" to have a Route attribute.', $methodName)
            );
        }
    }

    public function testProjectFeatureAdditionUsesPost(): void
    {
        $reflection = new \ReflectionClass(ProjectWorkspaceController::class);

        $method = $reflection->getMethod('addFeature');
        $attributes = $method->getAttributes(Route::class);

        self::assertNotEmpty($attributes);

        /** @var Route $route */
        $route = $attributes[0]->newInstance();

        self::assertSame(['POST'], $route->getMethods());
        self::assertSame('app_project_feature_add', $route->getName());
    }
}
