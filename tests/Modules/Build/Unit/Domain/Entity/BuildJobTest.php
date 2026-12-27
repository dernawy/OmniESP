<?php

declare(strict_types=1);

namespace App\Tests\Modules\Build\Unit\Domain\Entity;

use App\Modules\Build\Domain\Entity\BuildJob;
use App\Modules\Build\Domain\Enum\BuildStatus;
use App\Modules\Build\Domain\ValueObject\BuildResult;
use App\Modules\Build\Domain\ValueObject\BuildTarget;
use DomainException;
use PHPUnit\Framework\TestCase;

final class BuildJobTest extends TestCase
{
    private function createJob(): BuildJob
    {
        return BuildJob::create(
            '11111111-1111-4111-8111-111111111111',
            '22222222-2222-4222-8222-222222222222',
            new BuildTarget('esp32', 'esp32dev'),
        );
    }

    public function testItCreatesAQueuedJob(): void
    {
        $job = $this->createJob();

        self::assertNotEmpty($job->getId());
        self::assertSame('11111111-1111-4111-8111-111111111111', $job->getFirmwareId());
        self::assertSame('22222222-2222-4222-8222-222222222222', $job->getProjectId());
        self::assertSame(BuildStatus::QUEUED, $job->getStatus());
        self::assertSame(0, $job->getAttemptCount());
        self::assertNull($job->getStartedAt());
        self::assertNull($job->getFinishedAt());
        self::assertNull($job->getResult());
    }

    public function testItStartsAQueuedJob(): void
    {
        $job = $this->createJob();

        $job->start();

        self::assertSame(BuildStatus::RUNNING, $job->getStatus());
        self::assertSame(1, $job->getAttemptCount());
        self::assertNotNull($job->getStartedAt());
    }

    public function testProgressNeverReachesOneHundredBeforeSuccessAndKeepsBoundedOutput(): void
    {
        $job = $this->createJob();
        $job->start();
        $job->reportProgress(98, 'Compiling source files', str_repeat('x', 26000));
        self::assertSame(98, $job->getProgress());
        self::assertLessThanOrEqual(24000, mb_strlen($job->getMonitorOutput(), 'UTF-8'));
        $job->succeed(BuildResult::success(100));
        self::assertSame(100, $job->getProgress());
    }

    public function testItCompletesSuccessfully(): void
    {
        $job = $this->createJob();
        $job->start();

        $result = BuildResult::success(1250, 'Build completed.');

        $job->succeed($result);

        self::assertSame(BuildStatus::SUCCEEDED, $job->getStatus());
        self::assertNotNull($job->getFinishedAt());
        self::assertNull($job->getFailureMessage());
        self::assertTrue($job->getResult()?->successful);
    }

    public function testItFailsWithFailureDetails(): void
    {
        $job = $this->createJob();
        $job->start();

        $job->fail(
            BuildResult::failure(1, 500, '', 'Compilation error'),
            '  Compilation error  ',
        );

        self::assertSame(BuildStatus::FAILED, $job->getStatus());
        self::assertSame('Compilation error', $job->getFailureMessage());
        self::assertNotNull($job->getFinishedAt());
        self::assertFalse($job->getResult()?->successful);
    }

    public function testItNormalizesAnEmptyFailureMessageToNull(): void
    {
        $job = $this->createJob();
        $job->start();

        $job->fail(BuildResult::failure(1, 10), '   ');

        self::assertNull($job->getFailureMessage());
    }

    public function testItCancelsAQueuedJob(): void
    {
        $job = $this->createJob();

        $job->cancel();

        self::assertSame(BuildStatus::CANCELLED, $job->getStatus());
        self::assertNotNull($job->getFinishedAt());
    }

    public function testItRetriesAFailedJobAndPreservesAttemptCount(): void
    {
        $job = $this->createJob();
        $job->start();
        $job->fail(BuildResult::failure(1, 10), 'Failed');

        $job->retry();

        self::assertSame(BuildStatus::QUEUED, $job->getStatus());
        self::assertSame(1, $job->getAttemptCount());
        self::assertNull($job->getStartedAt());
        self::assertNull($job->getFinishedAt());
        self::assertNull($job->getResult());
        self::assertNull($job->getFailureMessage());
    }

    public function testItRejectsStartingAJobThatIsNotQueued(): void
    {
        $job = $this->createJob();
        $job->start();

        $this->expectException(DomainException::class);

        $job->start();
    }

    public function testItRejectsCompletingAJobThatIsNotRunning(): void
    {
        $job = $this->createJob();

        $this->expectException(DomainException::class);

        $job->succeed(BuildResult::success(10));
    }

    public function testItRejectsAFailedResultAsSuccessful(): void
    {
        $job = $this->createJob();
        $job->start();

        $this->expectException(DomainException::class);

        $job->succeed(BuildResult::failure(1, 10));
    }

    public function testItRejectsASuccessfulResultAsFailed(): void
    {
        $job = $this->createJob();
        $job->start();

        $this->expectException(DomainException::class);

        $job->fail(BuildResult::success(10));
    }

    public function testItRejectsRetryingAQueuedJob(): void
    {
        $job = $this->createJob();

        $this->expectException(DomainException::class);

        $job->retry();
    }
}
