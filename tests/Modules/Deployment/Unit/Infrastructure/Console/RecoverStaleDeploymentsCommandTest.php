<?php

declare(strict_types=1);

namespace App\Tests\Modules\Deployment\Unit\Infrastructure\Console;

use App\Modules\Deployment\Application\Contract\DeploymentRecoveryServiceInterface;
use App\Modules\Deployment\Application\Service\DeploymentRecoveryService;
use App\Modules\Deployment\Infrastructure\Console\RecoverStaleDeploymentsCommand;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Throwable;

final class RecoverStaleDeploymentsCommandTest extends TestCase
{
    public function testSuccessfullyReportsWhenNoStaleDeploymentsExist(): void
    {
        $service = $this->createMock(DeploymentRecoveryServiceInterface::class);

        $service
            ->expects(self::once())
            ->method('recoverStaleDeployments')
            ->with(50)
            ->willReturn([]);

        $command = new RecoverStaleDeploymentsCommand($service);
        $tester = new CommandTester($command);

        $exitCode = $tester->execute([]);

        self::assertSame(0, $exitCode);
        self::assertStringContainsString(
            'No stale deployment jobs were found.',
            $tester->getDisplay(),
        );
    }

    public function testReportsRecoveredDeploymentIds(): void
    {
        $deploymentIds = [
            '018f47b2-7c3a-7abc-8def-123456789001',
            '018f47b2-7c3a-7abc-8def-123456789002',
        ];

        $service = $this->createMock(DeploymentRecoveryServiceInterface::class);

        $service
            ->expects(self::once())
            ->method('recoverStaleDeployments')
            ->with(50)
            ->willReturn($deploymentIds);

        $command = new RecoverStaleDeploymentsCommand($service);
        $tester = new CommandTester($command);

        $exitCode = $tester->execute([]);

        self::assertSame(0, $exitCode);
        self::assertStringContainsString(
            '2 stale deployment(s) recovered.',
            $tester->getDisplay(),
        );

        foreach ($deploymentIds as $deploymentId) {
            self::assertStringContainsString(
                $deploymentId,
                $tester->getDisplay(),
            );
        }
    }

    public function testAcceptsCustomLimit(): void
    {
        $service = $this->createMock(DeploymentRecoveryServiceInterface::class);

        $service
            ->expects(self::once())
            ->method('recoverStaleDeployments')
            ->with(100)
            ->willReturn([]);

        $command = new RecoverStaleDeploymentsCommand($service);
        $tester = new CommandTester($command);

        $exitCode = $tester->execute([
            '--limit' => '100',
        ]);

        self::assertSame(0, $exitCode);
    }

    public function testRejectsNonNumericLimit(): void
    {
        $service = $this->createMock(DeploymentRecoveryServiceInterface::class);

        $service
            ->expects(self::never())
            ->method('recoverStaleDeployments');

        $command = new RecoverStaleDeploymentsCommand($service);
        $tester = new CommandTester($command);

        $exitCode = $tester->execute([
            '--limit' => 'invalid',
        ]);

        self::assertSame(2, $exitCode);
        self::assertStringContainsString(
            'The limit must be a positive integer.',
            $tester->getDisplay(),
        );
    }

    public function testRejectsLimitBelowMinimum(): void
    {
        $service = $this->createMock(DeploymentRecoveryServiceInterface::class);

        $service
            ->expects(self::never())
            ->method('recoverStaleDeployments');

        $command = new RecoverStaleDeploymentsCommand($service);
        $tester = new CommandTester($command);

        $exitCode = $tester->execute([
            '--limit' => '0',
        ]);

        self::assertSame(2, $exitCode);
    }

    public function testRejectsLimitAboveMaximum(): void
    {
        $service = $this->createMock(DeploymentRecoveryServiceInterface::class);

        $service
            ->expects(self::never())
            ->method('recoverStaleDeployments');

        $command = new RecoverStaleDeploymentsCommand($service);
        $tester = new CommandTester($command);

        $exitCode = $tester->execute([
            '--limit' => '501',
        ]);

        self::assertSame(2, $exitCode);
    }

    public function testReturnsFailureWhenRecoveryThrowsAnException(): void
    {
        $service = $this->createMock(DeploymentRecoveryServiceInterface::class);

        $service
            ->expects(self::once())
            ->method('recoverStaleDeployments')
            ->with(50)
            ->willThrowException(
                new \RuntimeException('Database unavailable.'),
            );

        $command = new RecoverStaleDeploymentsCommand($service);
        $tester = new CommandTester($command);

        $exitCode = $tester->execute([]);

        self::assertSame(1, $exitCode);
        self::assertStringContainsString(
            'Deployment recovery failed:',
            $tester->getDisplay(),
        );
    }
}
