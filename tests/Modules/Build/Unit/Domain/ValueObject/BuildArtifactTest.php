<?php

declare(strict_types=1);

namespace App\Tests\Modules\Build\Unit\Domain\ValueObject;

use App\Modules\Build\Domain\Enum\BuildArtifactType;
use App\Modules\Build\Domain\ValueObject\BuildArtifact;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class BuildArtifactTest extends TestCase
{
    private const HASH = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    public function testItSerializesAndRestoresAnArtifact(): void
    {
        $artifact = new BuildArtifact(
            BuildArtifactType::FIRMWARE_BINARY,
            'firmware.bin',
            'build/firmware.bin',
            'application/octet-stream',
            1024,
            strtoupper(self::HASH),
        );

        $restored = BuildArtifact::fromArray($artifact->toArray());

        self::assertSame(BuildArtifactType::FIRMWARE_BINARY, $restored->type);
        self::assertSame('firmware.bin', $restored->fileName);
        self::assertSame('build/firmware.bin', $restored->relativePath);
        self::assertSame(1024, $restored->sizeBytes);
        self::assertSame(self::HASH, $restored->sha256);
    }

    public function testItRejectsAFileNameContainingAPath(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new BuildArtifact(
            BuildArtifactType::FIRMWARE_BINARY,
            '../firmware.bin',
            'firmware.bin',
            'application/octet-stream',
            10,
            self::HASH,
        );
    }

    public function testItRejectsAnAbsoluteArtifactPath(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new BuildArtifact(
            BuildArtifactType::FIRMWARE_BINARY,
            'firmware.bin',
            '/tmp/firmware.bin',
            'application/octet-stream',
            10,
            self::HASH,
        );
    }

    public function testItRejectsPathTraversal(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new BuildArtifact(
            BuildArtifactType::FIRMWARE_BINARY,
            'firmware.bin',
            'build/../firmware.bin',
            'application/octet-stream',
            10,
            self::HASH,
        );
    }

    public function testItRejectsNegativeSize(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new BuildArtifact(
            BuildArtifactType::FIRMWARE_BINARY,
            'firmware.bin',
            'firmware.bin',
            'application/octet-stream',
            -1,
            self::HASH,
        );
    }

    public function testItRejectsAnInvalidChecksum(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new BuildArtifact(
            BuildArtifactType::FIRMWARE_BINARY,
            'firmware.bin',
            'firmware.bin',
            'application/octet-stream',
            10,
            'invalid',
        );
    }
}

