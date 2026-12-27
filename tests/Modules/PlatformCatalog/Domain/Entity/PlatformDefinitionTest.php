<?php

declare(strict_types=1);

namespace App\Tests\Modules\PlatformCatalog\Domain\Entity;

use App\Modules\PlatformCatalog\Domain\Entity\PlatformDefinition;
use App\Modules\PlatformCatalog\Domain\Enum\PlatformStatus;
use DomainException;
use PHPUnit\Framework\TestCase;

final class PlatformDefinitionTest extends TestCase
{
    public function testItCreatesANormalizedDraftPlatform(): void
    {
        $platform = PlatformDefinition::create(
            ' esp32 ',
            ' ESP32 ',
            ' Xtensa ',
            ' Development platform ',
        );

        self::assertNotEmpty($platform->getId());
        self::assertSame('ESP32', $platform->getCode());
        self::assertSame('ESP32', $platform->getName());
        self::assertSame('Xtensa', $platform->getArchitecture());
        self::assertSame('Development platform', $platform->getDescription());
        self::assertSame(PlatformStatus::DRAFT, $platform->getStatus());
        self::assertInstanceOf(\DateTimeImmutable::class, $platform->getCreatedAt());
        self::assertInstanceOf(\DateTimeImmutable::class, $platform->getUpdatedAt());
    }

    public function testItCreatesAPlatformWithoutDescription(): void
    {
        $platform = PlatformDefinition::create(
            'ESP32',
            'ESP32',
            'Xtensa',
        );

        self::assertNull($platform->getDescription());
    }

    public function testItRejectsInvalidPlatformCodes(): void
    {
        foreach (['', '1ESP32', 'ESP-32', 'ESP 32', 'A'] as $code) {
            try {
                PlatformDefinition::create($code, 'ESP32', 'Xtensa');
                self::fail(sprintf('Expected invalid platform code "%s" to be rejected.', $code));
            } catch (DomainException $exception) {
                self::assertSame('Invalid platform code.', $exception->getMessage());
            }
        }
    }

    public function testItRejectsInvalidRequiredDetails(): void
    {
        foreach (
            [
                ['', 'Xtensa'],
                ['ESP32', ''],
            ] as [$name, $architecture]
        ) {
            try {
                PlatformDefinition::create('ESP32', $name, $architecture);
                self::fail('Expected invalid required platform details to be rejected.');
            } catch (DomainException) {
                self::assertTrue(true);
            }
        }
    }

    public function testItRejectsAnInvalidDescription(): void
    {
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('Invalid platform description.');

        PlatformDefinition::create('ESP32', 'ESP32', 'Xtensa', " \t ");
    }

    public function testItUpdatesPlatformDetailsWithoutChangingItsCode(): void
    {
        $platform = PlatformDefinition::create(
            'ESP32',
            'Original name',
            'Xtensa',
            'Original description',
        );

        $platform->updateDetails(
            'Updated name',
            'Xtensa LX6',
            'Updated description',
        );

        self::assertSame('ESP32', $platform->getCode());
        self::assertSame('Updated name', $platform->getName());
        self::assertSame('Xtensa LX6', $platform->getArchitecture());
        self::assertSame('Updated description', $platform->getDescription());
    }

    public function testItActivatesADraftPlatform(): void
    {
        $platform = PlatformDefinition::create('ESP32', 'ESP32', 'Xtensa');

        $platform->activate();

        self::assertSame(PlatformStatus::ACTIVE, $platform->getStatus());
    }

    public function testItReactivatesADisabledPlatform(): void
    {
        $platform = PlatformDefinition::create('ESP32', 'ESP32', 'Xtensa');

        $platform->disable();
        $platform->activate();

        self::assertSame(PlatformStatus::ACTIVE, $platform->getStatus());
    }

    public function testItRejectsActivatingAnActivePlatform(): void
    {
        $platform = PlatformDefinition::create('ESP32', 'ESP32', 'Xtensa');
        $platform->activate();

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('Platform cannot be activated from status "active".');

        $platform->activate();
    }

    public function testItDeprecatesAnActivePlatform(): void
    {
        $platform = PlatformDefinition::create('ESP32', 'ESP32', 'Xtensa');
        $platform->activate();

        $platform->deprecate();

        self::assertSame(PlatformStatus::DEPRECATED, $platform->getStatus());
    }

    public function testItRejectsDeprecatingAPlatformThatIsNotActive(): void
    {
        $platform = PlatformDefinition::create('ESP32', 'ESP32', 'Xtensa');

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('Platform cannot be deprecated from status "draft".');

        $platform->deprecate();
    }

    public function testItDisablesADraftPlatform(): void
    {
        $platform = PlatformDefinition::create('ESP32', 'ESP32', 'Xtensa');

        $platform->disable();

        self::assertSame(PlatformStatus::DISABLED, $platform->getStatus());
    }

    public function testDisablingAnAlreadyDisabledPlatformIsAllowed(): void
    {
        $platform = PlatformDefinition::create('ESP32', 'ESP32', 'Xtensa');

        $platform->disable();
        $platform->disable();

        self::assertSame(PlatformStatus::DISABLED, $platform->getStatus());
    }

    public function testItRejectsDisablingADeprecatedPlatform(): void
    {
        $platform = PlatformDefinition::create('ESP32', 'ESP32', 'Xtensa');
        $platform->activate();
        $platform->deprecate();

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('A deprecated platform cannot be disabled.');

        $platform->disable();
    }
}
