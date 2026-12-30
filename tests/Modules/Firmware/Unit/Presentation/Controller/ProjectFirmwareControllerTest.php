<?php

declare(strict_types=1);

namespace App\Tests\Modules\Firmware\Unit\Presentation\Controller;

use App\Modules\Firmware\Presentation\Controller\ProjectFirmwareController;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Attribute\Route;

final class ProjectFirmwareControllerTest extends TestCase
{
    public function testFirmwareControllerHasExpectedRoutePrefix(): void
    {
        $reflection = new \ReflectionClass(ProjectFirmwareController::class);

        $attributes = $reflection->getAttributes(Route::class);

        self::assertNotEmpty($attributes);

        /** @var Route $route */
        $route = $attributes[0]->newInstance();

        self::assertSame(
            '/{_locale<%app.supported_locales%>}/projects/{projectId}/firmware',
            $route->getPath()
        );
    }

    /**
     * @throws \ReflectionException
     */
    public function testFirmwareActionsHaveRouteAttributes(): void
    {
        $expectedMethods = [
            'index',
            'show',
            'source',
            'create',
            'generationStatus',
            'build',
            'downloadBinary',
            'downloadBuildFiles',
            'delete',
            'platformVersions',
            'boards',
            'boardsProgress',
            'downloadAllBinaries',
            'downloadArchivedBinary',
            'downloadArchivedBinaries',
            'deleteBinaryArchive',
        ];

        $reflection = new \ReflectionClass(ProjectFirmwareController::class);

        foreach ($expectedMethods as $methodName) {
            self::assertTrue(
                $reflection->hasMethod($methodName),
                sprintf('Expected firmware action "%s" to exist.', $methodName)
            );

            self::assertNotEmpty(
                $reflection->getMethod($methodName)->getAttributes(Route::class),
                sprintf('Expected firmware action "%s" to have a Route attribute.', $methodName)
            );
        }
    }

    /**
     * @throws \ReflectionException
     */
    public function testBinaryArchiveRoutesUseExpectedMethods(): void
    {
        $reflection = new \ReflectionClass(ProjectFirmwareController::class);

        $expectedRoutes = [
            'downloadAllBinaries' => [
                'download_binaries',
                '/{firmwareId}/download/binaries',
                ['GET'],
            ],
            'downloadArchivedBinary' => [
                'download_archived_bin',
                '/{firmwareId}/archive/bin',
                ['GET'],
            ],
            'downloadArchivedBinaries' => [
                'download_archived_binaries',
                '/{firmwareId}/archive/binaries',
                ['GET'],
            ],
            'deleteBinaryArchive' => [
                'delete_binary_archive',
                '/{firmwareId}/archive/delete',
                ['POST'],
            ],
        ];

        foreach ($expectedRoutes as $methodName => [$name, $path, $methods]) {
            $attributes = $reflection
                ->getMethod($methodName)
                ->getAttributes(Route::class);

            self::assertNotEmpty($attributes);

            /** @var Route $route */
            $route = $attributes[0]->newInstance();

            self::assertSame($name, $route->getName());
            self::assertSame($path, $route->getPath());
            self::assertSame($methods, $route->getMethods());
        }
    }

    public function testGenerationStatusRouteIsGetOnly(): void
    {
        $reflection = new \ReflectionClass(ProjectFirmwareController::class);
        $route = $reflection->getMethod('generationStatus')->getAttributes(Route::class)[0]->newInstance();

        self::assertSame('generation_status', $route->getName());
        self::assertSame('/{firmwareId}/generation-status', $route->getPath());
        self::assertSame(['GET'], $route->getMethods());
    }
    public function testFirmwareCreationIsPostOnly(): void
    {
        $reflection = new \ReflectionClass(ProjectFirmwareController::class);

        $method = $reflection->getMethod('create');
        $attributes = $method->getAttributes(Route::class);

        self::assertNotEmpty($attributes);

        /** @var Route $route */
        $route = $attributes[0]->newInstance();

        self::assertSame('create', $route->getName());
        self::assertSame(['POST'], $route->getMethods());
    }

    public function testFirmwareDetailsRouteIsGetOnly(): void
    {
        $reflection = new \ReflectionClass(ProjectFirmwareController::class);

        $attributes = $reflection
            ->getMethod('show')
            ->getAttributes(Route::class);

        self::assertNotEmpty($attributes);

        /** @var Route $route */
        $route = $attributes[0]->newInstance();

        self::assertSame('show', $route->getName());
        self::assertSame('/{firmwareId}', $route->getPath());
        self::assertSame(['GET'], $route->getMethods());
    }

    public function testFirmwareSourcePreviewRouteIsGetOnly(): void
    {
        $reflection = new \ReflectionClass(ProjectFirmwareController::class);

        $attributes = $reflection
            ->getMethod('source')
            ->getAttributes(Route::class);

        self::assertNotEmpty($attributes);

        /** @var Route $route */
        $route = $attributes[0]->newInstance();

        self::assertSame('source', $route->getName());
        self::assertSame('/{firmwareId}/source', $route->getPath());
        self::assertSame(['GET'], $route->getMethods());
    }

    public function testFirmwareDetailsActionDoesNotRejectNonGeneratedFirmwareByStatus(): void
    {
        $reflection = new \ReflectionMethod(
            ProjectFirmwareController::class,
            'show',
        );

        $lines = file($reflection->getFileName());

        self::assertIsArray($lines);

        $showSource = implode(
            '',
            array_slice(
                $lines,
                $reflection->getStartLine() - 1,
                $reflection->getEndLine() - $reflection->getStartLine() + 1,
            ),
        );

        self::assertStringContainsString(
            '$firmware->getStatus() === FirmwareStatus::GENERATED',
            $showSource,
        );

        self::assertStringNotContainsString(
            'Generated firmware not found.',
            $showSource,
        );
    }

    public function testPlatformVersionsRouteIsGetOnly(): void
    {
        $reflection = new \ReflectionClass(ProjectFirmwareController::class);

        $route = $reflection->getMethod('platformVersions')->getAttributes(Route::class)[0]->newInstance();

        self::assertSame('platform_versions', $route->getName());
        self::assertSame('/platform-versions', $route->getPath());
        self::assertSame(['GET'], $route->getMethods());
    }

    public function testBoardCatalogRouteIsGetOnly(): void
    {
        $reflection = new \ReflectionClass(ProjectFirmwareController::class);

        $route = $reflection->getMethod('boards')->getAttributes(Route::class)[0]->newInstance();

        self::assertSame('boards', $route->getName());
        self::assertSame('/boards', $route->getPath());
        self::assertSame(['GET'], $route->getMethods());
    }

    public function testBoardCatalogProgressRouteIsGetOnly(): void
    {
        $reflection = new \ReflectionClass(ProjectFirmwareController::class);

        $route = $reflection
            ->getMethod('boardsProgress')
            ->getAttributes(Route::class)[0]
            ->newInstance();

        self::assertSame('boards_progress', $route->getName());
        self::assertSame(
            '/boards/progress/{progressId}',
            $route->getPath(),
        );
        self::assertSame(['GET'], $route->getMethods());
        self::assertSame(
            ['progressId' => '[a-f0-9]{32}'],
            $route->getRequirements(),
        );
    }
}
