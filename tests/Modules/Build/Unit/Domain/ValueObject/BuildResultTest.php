<?php

declare(strict_types=1);

namespace App\Tests\Modules\Build\Unit\Domain\ValueObject;

use App\Modules\Build\Domain\Enum\BuildArtifactType;
use App\Modules\Build\Domain\ValueObject\BuildArtifact;
use App\Modules\Build\Domain\ValueObject\BuildResult;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class BuildResultTest extends TestCase
{
    public function testItCreatesASuccessfulResult(): void
    {
        $result = BuildResult::success(1200, 'Success', '');

        self::assertTrue($result->successful);
        self::assertSame(0, $result->exitCode);
        self::assertSame(1200, $result->durationMilliseconds);
        self::assertSame('Success', $result->standardOutput);
    }

    public function testItCreatesAFailedResult(): void
    {
        $result = BuildResult::failure(1, 500, '', 'Compiler error');

        self::assertFalse($result->successful);
        self::assertSame(1, $result->exitCode);
        self::assertSame('Compiler error', $result->standardError);
    }

    public function testItRoundTripsArtifactsThroughSerialization(): void
    {
        $artifact = new BuildArtifact(
            BuildArtifactType::FIRMWARE_BINARY,
            'firmware.bin',
            'firmware.bin',
            'application/octet-stream',
            128,
            str_repeat('b', 64),
        );

        $result = BuildResult::success(100, artifacts: [$artifact]);

        $restored = BuildResult::fromArray($result->toArray());

        self::assertCount(1, $restored->getArtifacts());
        self::assertSame('firmware.bin', $restored->getArtifacts()[0]->fileName);
    }

    public function testItRejectsNegativeDuration(): void
    {
        $this->expectException(InvalidArgumentException::class);

        BuildResult::success(-1);
    }

    public function testItRejectsSuccessfulResultWithNonZeroExitCode(): void
    {
        $this->expectException(InvalidArgumentException::class);

        BuildResult::fromArray([
            'successful' => true,
            'exitCode' => 1,
            'durationMilliseconds' => 10,
        ]);
    }

    public function testItRejectsFailedResultWithZeroExitCode(): void
    {
        $this->expectException(InvalidArgumentException::class);

        BuildResult::fromArray([
            'successful' => false,
            'exitCode' => 0,
            'durationMilliseconds' => 10,
        ]);
    }
}
