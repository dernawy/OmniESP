<?php

declare(strict_types=1);

namespace App\Tests\Modules\Build\Unit\Application\Service;

use App\Modules\Build\Application\Contract\BuildJobDispatcherInterface;
use App\Modules\Build\Application\Service\BuildJobRecoveryService;
use App\Modules\Build\Domain\Entity\BuildJob;
use App\Modules\Build\Domain\Repository\BuildJobRepositoryInterface;
use App\Modules\Build\Domain\ValueObject\BuildTarget;
use DomainException;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

final class BuildJobRecoveryServiceTest extends TestCase
{
    public function testItRecoversAndDispatchesQueuedJobs(): void
    {
        $repository = $this->createMock(BuildJobRepositoryInterface::class);
        $dispatcher = $this->createMock(BuildJobDispatcherInterface::class);
        $logger = $this->createMock(LoggerInterface::class);

        $job = BuildJob::create(
            '11111111-1111-4111-8111-111111111111',
            '22222222-2222-4222-8222-222222222222',
            new BuildTarget('ESP32', 'esp32dev'),
        );

        $repository
            ->expects(self::once())
            ->method('recoverStaleRunning')
            ->with(
                self::isInstanceOf(\DateTimeImmutable::class),
                50,
            )
            ->willReturn([]);

        $repository
            ->expects(self::once())
            ->method('findQueued')
            ->with(50)
            ->willReturn([$job]);

        $dispatcher
            ->expects(self::once())
            ->method('dispatch')
            ->with($job->getId());

        $result = (new BuildJobRecoveryService(
            $repository,
            $dispatcher,
            $logger,
        ))->recoverAndDispatch();

        self::assertSame([
            'recovered' => 0,
            'dispatched' => 1,
            'dispatch_failed' => 0,
        ], $result);
    }

    public function testItCountsAndLogsDispatchFailures(): void
    {
        $repository = $this->createMock(BuildJobRepositoryInterface::class);
        $dispatcher = $this->createMock(BuildJobDispatcherInterface::class);
        $logger = $this->createMock(LoggerInterface::class);

        $job = BuildJob::create(
            '11111111-1111-4111-8111-111111111111',
            '22222222-2222-4222-8222-222222222222',
            new BuildTarget('ESP32', 'esp32dev'),
        );

        $repository
            ->method('recoverStaleRunning')
            ->willReturn([]);

        $repository
            ->method('findQueued')
            ->willReturn([$job]);

        $dispatcher
            ->expects(self::once())
            ->method('dispatch')
            ->willThrowException(new RuntimeException('Queue unavailable'));

        $logger
            ->expects(self::once())
            ->method('error');

        $result = (new BuildJobRecoveryService(
            $repository,
            $dispatcher,
            $logger,
        ))->recoverAndDispatch();

        self::assertSame(1, $result['dispatch_failed']);
        self::assertSame(0, $result['dispatched']);
    }

    public function testItDoesNotRedispatchJobsRecoveredFromStaleRunningState(): void
    {
        $repository = $this->createMock(BuildJobRepositoryInterface::class);
        $dispatcher = $this->createMock(BuildJobDispatcherInterface::class);
        $logger = $this->createMock(LoggerInterface::class);

        $staleJob = BuildJob::create(
            '11111111-1111-4111-8111-111111111111',
            '22222222-2222-4222-8222-222222222222',
            new BuildTarget('ESP32', 'esp32dev'),
        );

        $repository
            ->expects(self::once())
            ->method('recoverStaleRunning')
            ->willReturn([$staleJob]);

        // The recovered job must not be returned as queued.
        $repository
            ->expects(self::once())
            ->method('findQueued')
            ->with(50)
            ->willReturn([]);

        $dispatcher
            ->expects(self::never())
            ->method('dispatch');

        $result = (new BuildJobRecoveryService(
            $repository,
            $dispatcher,
            $logger,
        ))->recoverAndDispatch();

        self::assertSame([
            'recovered' => 1,
            'dispatched' => 0,
            'dispatch_failed' => 0,
        ], $result);
    }

    public function testItRejectsAnInvalidRecoveryTimeout(): void
    {
        $this->expectException(DomainException::class);

        new BuildJobRecoveryService(
            $this->createMock(BuildJobRepositoryInterface::class),
            $this->createMock(BuildJobDispatcherInterface::class),
            $this->createMock(LoggerInterface::class),
            0,
        );
    }

    public function testItRejectsAnInvalidBatchSize(): void
    {
        $this->expectException(DomainException::class);

        new BuildJobRecoveryService(
            $this->createMock(BuildJobRepositoryInterface::class),
            $this->createMock(BuildJobDispatcherInterface::class),
            $this->createMock(LoggerInterface::class),
            900,
            501,
        );
    }
}
