<?php

declare(strict_types=1);

namespace App\Tests\Modules\User\Unit\Presentation\Controller;

use App\Modules\User\Presentation\Controller\HomeController;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Attribute\Route;

final class HomeControllerTest extends TestCase
{
    public function testHomeRouteIsRegisteredForSupportedLocales(): void
    {
        $reflection = new \ReflectionClass(HomeController::class);

        $method = $reflection->getMethod('index');
        $attributes = $method->getAttributes(Route::class);

        self::assertCount(1, $attributes);

        /** @var Route $route */
        $route = $attributes[0]->newInstance();

        self::assertSame(
            '/{_locale<%app.supported_locales%>}',
            $route->getPath()
        );

        self::assertSame('app_home', $route->getName());
        self::assertSame(['GET'], $route->getMethods());
    }
}
