<?php

namespace App\Tests\Modules\Deployment\Unit\Application\Service;

use App\Modules\Deployment\Application\Contract\DeploymentExecutorInterface;
use App\Modules\Deployment\Application\Service\DeploymentExecutorResolver;
use App\Modules\Deployment\Domain\Enum\DeploymentStrategy;
use PHPUnit\Framework\TestCase;

final class DeploymentExecutorResolverTest extends TestCase
{
    public function testItResolvesTheMatchingExecutor(): void
    {
        $executor = $this->createMock(DeploymentExecutorInterface::class);

        $executor
            ->method('supports')
            ->with(DeploymentStrategy::OTA)
            ->willReturn(true);

        $resolver = new DeploymentExecutorResolver([$executor]);

        self::assertSame(
            $executor,
            $resolver->resolve(DeploymentStrategy::OTA),
        );
    }

    public function testItRejectsAnUnsupportedStrategy(): void
    {
        $executor = $this->createMock(DeploymentExecutorInterface::class);

        $executor
            ->method('supports')
            ->willReturn(false);

        $resolver = new DeploymentExecutorResolver([$executor]);

        $this->expectException(\DomainException::class);

        $resolver->resolve(DeploymentStrategy::OTA);
    }
}
