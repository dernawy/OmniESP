<?php

declare(strict_types=1);

namespace App\Tests\Modules\Project\Domain\ValueObject;

use App\Modules\Project\Domain\ValueObject\ProjectName;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * Tests the validation and behavior of the ProjectName value object.
 */
final class ProjectNameTest extends TestCase
{
    public function testItTrimsTheName(): void
    {
        $name = new ProjectName('  My ESP Project  ');

        self::assertSame('My ESP Project', $name->value());
    }

    public function testItConvertsTheNameToString(): void
    {
        $name = new ProjectName('My ESP Project');

        self::assertSame('My ESP Project', (string) $name);
    }

    public function testItConsidersEqualNamesAsEqual(): void
    {
        $first = new ProjectName('My ESP Project');
        $second = new ProjectName('My ESP Project');

        self::assertTrue($first->equals($second));
    }

    public function testItConsidersDifferentNamesAsDifferent(): void
    {
        $first = new ProjectName('My ESP Project');
        $second = new ProjectName('Another ESP Project');

        self::assertFalse($first->equals($second));
    }

    public function testItRejectsAnEmptyName(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new ProjectName('   ');
    }

    public function testItRejectsANameLongerThan120Characters(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new ProjectName(str_repeat('a', 121));
    }

    public function testItAcceptsANameWithExactly120Characters(): void
    {
        $value = str_repeat('a', 120);

        $name = new ProjectName($value);

        self::assertSame($value, $name->value());
    }

    public function testItSupportsMultibyteCharacters(): void
    {
        $value = str_repeat('é', 120);

        $name = new ProjectName($value);

        self::assertSame($value, $name->value());
    }
}
