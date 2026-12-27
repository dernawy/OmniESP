<?php

namespace App\Tests\Modules\Deployment\Unit\Application\DTO;

use App\Modules\Deployment\Application\DTO\DeploymentExecutionResult;
use PHPUnit\Framework\TestCase;

final class DeploymentExecutionResultTest extends TestCase
{
    public function testItCreatesASuccessResult(): void
    {
        $result = DeploymentExecutionResult::success();

        self::assertTrue($result->isSuccessful());
        self::assertNull($result->getMessage());
    }

    public function testItCreatesAFailureResult(): void
    {
        $result = DeploymentExecutionResult::failure('Upload failed.');

        self::assertFalse($result->isSuccessful());
        self::assertSame('Upload failed.', $result->getMessage());
    }

    public function testItTrimsFailureMessage(): void
    {
        $result = DeploymentExecutionResult::failure('  Upload failed.  ');

        self::assertSame('Upload failed.', $result->getMessage());
    }

    public function testItRejectsAnEmptyFailureMessage(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        DeploymentExecutionResult::failure('  ');
    }

    public function testItRejectsAnOversizedFailureMessage(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        DeploymentExecutionResult::failure(str_repeat('x', 5001));
    }
}
