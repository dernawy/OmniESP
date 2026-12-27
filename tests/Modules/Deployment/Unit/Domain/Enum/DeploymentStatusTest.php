<?php

namespace App\Tests\Modules\Deployment\Unit\Domain\Enum;

use App\Modules\Deployment\Domain\Enum\DeploymentStatus;
use PHPUnit\Framework\TestCase;

final class DeploymentStatusTest extends TestCase
{
    public function testTerminalStatusesAreRecognized(): void
    {
        foreach ([
                     DeploymentStatus::SUCCEEDED,
                     DeploymentStatus::FAILED,
                     DeploymentStatus::CANCELLED,
                 ] as $status) {
            self::assertTrue($status->isTerminal());
        }
    }

    public function testNonTerminalStatusesAreRecognized(): void
    {
        self::assertFalse(DeploymentStatus::QUEUED->isTerminal());
        self::assertFalse(DeploymentStatus::RUNNING->isTerminal());
    }

    public function testOnlyQueuedStatusCanStart(): void
    {
        self::assertTrue(DeploymentStatus::QUEUED->canStart());
        self::assertFalse(DeploymentStatus::RUNNING->canStart());
        self::assertFalse(DeploymentStatus::SUCCEEDED->canStart());
    }

    public function testOnlyRunningStatusCanComplete(): void
    {
        self::assertTrue(DeploymentStatus::RUNNING->canComplete());
        self::assertFalse(DeploymentStatus::QUEUED->canComplete());
        self::assertFalse(DeploymentStatus::FAILED->canComplete());
    }

    public function testCancellationEligibility(): void
    {
        self::assertTrue(DeploymentStatus::QUEUED->canCancel());
        self::assertTrue(DeploymentStatus::RUNNING->canCancel());
        self::assertFalse(DeploymentStatus::SUCCEEDED->canCancel());
    }

    public function testRetryEligibility(): void
    {
        self::assertTrue(DeploymentStatus::FAILED->canRetry());
        self::assertTrue(DeploymentStatus::CANCELLED->canRetry());
        self::assertFalse(DeploymentStatus::QUEUED->canRetry());
        self::assertFalse(DeploymentStatus::RUNNING->canRetry());
        self::assertFalse(DeploymentStatus::SUCCEEDED->canRetry());
    }
}
