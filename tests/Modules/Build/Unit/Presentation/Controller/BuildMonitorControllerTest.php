<?php

declare(strict_types=1);

namespace App\Tests\Modules\Build\Unit\Presentation\Controller;

use App\Modules\Build\Presentation\Controller\BuildMonitorController;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Attribute\Route;

final class BuildMonitorControllerTest extends TestCase
{
    public function testMonitorRoutesAreGetOnly(): void
    {
        $reflection = new \ReflectionClass(BuildMonitorController::class);

        $classRoutes = $reflection->getAttributes(Route::class);

        self::assertNotEmpty($classRoutes);

        /** @var Route $classRoute */
        $classRoute = $classRoutes[0]->newInstance();

        self::assertSame(
            '/{_locale<%app.supported_locales%>}/build-monitor',
            $classRoute->getPath(),
        );

        $expectedRoutes = [
            'index' => ['', ['GET']],
            'job' => ['/{jobId}', ['GET']],
        ];

        foreach ($expectedRoutes as $methodName => [$path, $methods]) {
            $attributes = $reflection
                ->getMethod($methodName)
                ->getAttributes(Route::class);

            self::assertNotEmpty($attributes);

            /** @var Route $route */
            $route = $attributes[0]->newInstance();

            self::assertSame($path, $route->getPath());
            self::assertSame($methods, $route->getMethods());
        }
    }

    public function testMonitorIndexRequiresAnAuthenticatedUserAndScopesJobsToThatUser(): void
    {
        $source = $this->getControllerMethodSource('index');

        self::assertStringContainsString('$user = $this->getUser();', $source);
        self::assertStringContainsString('if (!$user instanceof User)', $source);
        self::assertStringContainsString(
            '$this->buildJobs->findActiveBySubmitter($user->getId())',
            $source,
        );
        self::assertStringContainsString(
            '$this->buildJobs->findRecentBySubmitter($user->getId())',
            $source,
        );
        self::assertStringContainsString(
            "'Cache-Control' => 'private, no-store'",
            $source,
        );
    }

    public function testSingleJobEndpointHidesJobsOwnedByAnotherSubmitter(): void
    {
        $source = $this->getControllerMethodSource('job');

        self::assertStringContainsString('$user = $this->getUser();', $source);
        self::assertStringContainsString('if (!$user instanceof User)', $source);
        self::assertStringContainsString(
            '$this->buildJobs->findById($jobId)',
            $source,
        );
        self::assertStringContainsString(
            '$job->getSubmittedByUserId() !== $user->getId()',
            $source,
        );
        self::assertStringContainsString(
            '$this->createNotFoundException(\'Build job not found.\')',
            $source,
        );
        self::assertStringContainsString(
            "'Cache-Control' => 'private, no-store'",
            $source,
        );
    }

    public function testMonitorSerializationExposesBuildProgressAndTerminalInformation(): void
    {
        $source = $this->getControllerMethodSource('serialize');

        foreach ([
                     "'id' => \$job->getId()",
                     "'status' => \$job->getStatus()->value",
                     "'progress' => \$job->getProgress()",
                     "'stage' => \$job->getStage()",
                     "'output' => \$job->getMonitorOutput()",
                     "'failure' => \$job->getFailureMessage()",
                     "'environment' => \$job->getTarget()->environment",
                     "'finishedAt' => \$job->getFinishedAt()?->format(DATE_ATOM)",
                 ] as $expectedField) {
            self::assertStringContainsString(
                $expectedField,
                $source,
                sprintf('The Build Monitor serializer is missing %s.', $expectedField),
            );
        }
    }

    private function getControllerMethodSource(string $methodName): string
    {
        $reflection = new \ReflectionMethod(
            BuildMonitorController::class,
            $methodName,
        );

        $lines = file($reflection->getFileName());

        self::assertIsArray($lines);

        return implode(
            '',
            array_slice(
                $lines,
                $reflection->getStartLine() - 1,
                $reflection->getEndLine() - $reflection->getStartLine() + 1,
            ),
        );
    }
}
