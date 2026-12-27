<?php

declare(strict_types=1);

namespace App\Tests\Modules\Device\Domain\ValueObject;

use App\Modules\Device\Domain\ValueObject\DeviceName;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class DeviceNameTest extends TestCase
{
    public function testItCreatesAValidName(): void
    {
        $name = new DeviceName('ESP32 Main Controller');

        self::assertSame('ESP32 Main Controller', $name->getValue());
    }

    public function testItTrimsWhitespace(): void
    {
        $name = new DeviceName('  ESP32 Receiver  ');

        self::assertSame('ESP32 Receiver', $name->getValue());
    }

    public function testItRejectsAnEmptyName(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new DeviceName('   ');
    }

    public function testItRejectsNamesLongerThan120Characters(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new DeviceName(str_repeat('A', 121));
    }

    public function testItAcceptsANameWith120Characters(): void
    {
        $name = new DeviceName(str_repeat('A', 120));

        self::assertSame(120, mb_strlen($name->getValue()));
    }

    public function testItSupportsUnicodeNames(): void
    {
        $name = new DeviceName('Contrôleur ESP32');

        self::assertSame('Contrôleur ESP32', $name->getValue());
    }

    public function testItComparesNamesByValue(): void
    {
        $first = new DeviceName('ESP32');
        $second = new DeviceName('ESP32');
        $different = new DeviceName('ESP8266');

        self::assertTrue($first->equals($second));
        self::assertFalse($first->equals($different));
    }

    public function testItConvertsToString(): void
    {
        $name = new DeviceName('ESP32');

        self::assertSame('ESP32', (string) $name);
    }
}
