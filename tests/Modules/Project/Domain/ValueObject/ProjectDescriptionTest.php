<?php

declare(strict_types=1);

namespace App\Tests\Modules\Project\Domain\ValueObject;

use App\Modules\Project\Domain\ValueObject\ProjectDescription;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * Tests the validation and behavior of the ProjectDescription value object.
 */
final class ProjectDescriptionTest extends TestCase
{
    public function testItTrimsTheDescription(): void
    {
        $description = new ProjectDescription('  ESP32 Internet Radio  ');

        self::assertSame('ESP32 Internet Radio', $description->value());
    }

    public function testItAcceptsANullDescription(): void
    {
        $description = new ProjectDescription(null);

        self::assertNull($description->value());
        self::assertTrue($description->isEmpty());
    }

    public function testItConvertsAnEmptyDescriptionToNull(): void
    {
        $description = new ProjectDescription('   ');

        self::assertNull($description->value());
        self::assertTrue($description->isEmpty());
    }

    public function testItIdentifiesANonEmptyDescription(): void
    {
        $description = new ProjectDescription('ESP32 Internet Radio');

        self::assertFalse($description->isEmpty());
    }

    public function testItConvertsTheDescriptionToString(): void
    {
        $description = new ProjectDescription('ESP32 Internet Radio');

        self::assertSame('ESP32 Internet Radio', (string) $description);
    }

    public function testItRejectsADescriptionLongerThan2000Characters(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new ProjectDescription(str_repeat('a', 2001));
    }

    public function testItAcceptsADescriptionWithExactly2000Characters(): void
    {
        $value = str_repeat('a', 2000);

        $description = new ProjectDescription($value);

        self::assertSame($value, $description->value());
    }

    public function testItSupportsMultibyteCharacters(): void
    {
        $value = str_repeat('é', 2000);

        $description = new ProjectDescription($value);

        self::assertSame($value, $description->value());
    }
}
