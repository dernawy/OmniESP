<?php

declare(strict_types=1);

namespace App\Tests\Modules\Build\Unit\Domain\ValueObject;

use App\Modules\Build\Domain\ValueObject\BuildTarget;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class BuildTargetTest extends TestCase
{
    public function testItNormalizesPlatformCodeAndEnvironment(): void
    {
        $target = new BuildTarget(' esp32 ', ' esp32dev ');

        self::assertSame('ESP32', $target->platformCode);
        self::assertSame('esp32dev', $target->environment);
    }

    public function testItComparesTargets(): void
    {
        $first = new BuildTarget('ESP32', 'esp32dev');
        $second = new BuildTarget('esp32', 'esp32dev');

        self::assertTrue($first->equals($second));
        self::assertFalse($first->equals(new BuildTarget('ESP32', 'esp32s3')));
    }

    public function testItRejectsAnInvalidPlatformCode(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new BuildTarget('1ESP32', 'esp32dev');
    }

    public function testItRejectsAnEmptyEnvironment(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new BuildTarget('ESP32', '  ');
    }

    public function testItRejectsUnsupportedEnvironmentCharacters(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new BuildTarget('ESP32', '../outside');
    }

    public function testItRejectsAnEnvironmentLongerThan100Characters(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new BuildTarget('ESP32', str_repeat('a', 101));
    }
}
