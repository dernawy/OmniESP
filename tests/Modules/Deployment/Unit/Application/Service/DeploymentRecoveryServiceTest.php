<?php

declare(strict_types=1);

namespace App\Tests\Modules\Deployment\Unit\Application\Service;

use App\Modules\Deployment\Application\Service\DeploymentRecoveryService;
use App\Modules\Deployment\Domain\Repository\DeploymentJobRepositoryInterface;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class DeploymentRecoveryServiceTest extends TestCase
{
    public function testRecoversStaleDeploymentsUsingDefaultLimit(): void
    {
        $expectedIds = [
            '018f47b2-7c3a-7abc-8def-123456789001',
            '018f47b2-7c3a-7abc-8def-123456789002',
        ];

        $repository = $this->createMock(
            DeploymentJobRepositoryInterface::class,
        );

        $repository
            ->expects(self::once())
            ->method('recoverStaleRunning')
            ->with(
                self::callback(
                    static function (DateTimeImmutable $staleBefore): bool {
                        $expectedTimestamp = time() - 900;

                        return abs(
                                $staleBefore->getTimestamp() - $expectedTimestamp,
                            ) <= 2;
                    },
                ),
                50,
            )
            ->willReturn($expectedIds);

        $service = new DeploymentRecoveryService($repository);

        self::assertSame(
            $expectedIds,
            $service->recoverStaleDeployments(),
        );
    }

    public function testUsesTheRequestedRecoveryLimit(): void
    {
        $repository = $this->createMock(
            DeploymentJobRepositoryInterface::class,
        );

        $repository
            ->expects(self::once())
            ->method('recoverStaleRunning')
            ->with(
                self::isInstanceOf(DateTimeImmutable::class),
                100,
            )
            ->willReturn([]);

        $service = new DeploymentRecoveryService($repository);

        self::assertSame(
            [],
            $service->recoverStaleDeployments(100),
        );
    }

    public function testReturnsAnEmptyArrayWhenNothingIsRecovered(): void
    {
        $repository = $this->createMock(
            DeploymentJobRepositoryInterface::class,
        );

        $repository
            ->expects(self::once())
            ->method('recoverStaleRunning')
            ->willReturn([]);

        $service = new DeploymentRecoveryService($repository);

        self::assertSame(
            [],
            $service->recoverStaleDeployments(),
        );
    }
}
