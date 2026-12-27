<?php

declare(strict_types=1);

namespace App\Tests\Modules\PlatformCatalog\Application\Service;

use App\Modules\PlatformCatalog\Application\Service\PlatformLookup;
use App\Modules\PlatformCatalog\Domain\Entity\PlatformDefinition;
use App\Modules\PlatformCatalog\Domain\Enum\PlatformStatus;
use App\Modules\PlatformCatalog\Domain\Repository\PlatformDefinitionRepositoryInterface;
use PHPUnit\Framework\TestCase;

final class PlatformLookupTest extends TestCase
{
    public function testItFindsAnExistingPlatformUsingNormalizedCode(): void
    {
        $platform = PlatformDefinition::create('ESP32', 'ESP32', 'Xtensa');

        $repository = $this->createMock(PlatformDefinitionRepositoryInterface::class);
        $repository->expects(self::once())
            ->method('findByCode')
            ->with('ESP32')
            ->willReturn($platform);

        $lookup = new PlatformLookup($repository);

        self::assertTrue($lookup->exists(' esp32 '));
    }

    public function testItReturnsFalseWhenThePlatformDoesNotExist(): void
    {
        $repository = $this->createMock(PlatformDefinitionRepositoryInterface::class);
        $repository->expects(self::once())
            ->method('findByCode')
            ->with('UNKNOWN')
            ->willReturn(null);

        $lookup = new PlatformLookup($repository);

        self::assertFalse($lookup->exists('unknown'));
    }

    public function testItReturnsFalseForAnInvalidPlatformCode(): void
    {
        $repository = $this->createMock(PlatformDefinitionRepositoryInterface::class);
        $repository->expects(self::never())->method('findByCode');

        $lookup = new PlatformLookup($repository);

        self::assertFalse($lookup->exists('invalid-code'));
    }

    public function testItReturnsTrueWhenThePlatformIsActive(): void
    {
        $platform = PlatformDefinition::create('ESP32', 'ESP32', 'Xtensa');
        $platform->activate();

        $repository = $this->createMock(PlatformDefinitionRepositoryInterface::class);
        $repository->expects(self::once())
            ->method('findByCode')
            ->with('ESP32')
            ->willReturn($platform);

        $lookup = new PlatformLookup($repository);

        self::assertTrue($lookup->isSelectable('esp32'));
    }

    public function testItReturnsFalseWhenThePlatformIsNotActive(): void
    {
        $platform = PlatformDefinition::create('ESP32', 'ESP32', 'Xtensa');

        $repository = $this->createMock(PlatformDefinitionRepositoryInterface::class);
        $repository->expects(self::once())
            ->method('findByCode')
            ->with('ESP32')
            ->willReturn($platform);

        $lookup = new PlatformLookup($repository);

        self::assertFalse($lookup->isSelectable('ESP32'));
        self::assertSame(PlatformStatus::DRAFT, $platform->getStatus());
    }

    public function testItReturnsFalseWhenThePlatformDoesNotExistForSelectableLookup(): void
    {
        $repository = $this->createMock(PlatformDefinitionRepositoryInterface::class);
        $repository->expects(self::once())
            ->method('findByCode')
            ->with('ESP32')
            ->willReturn(null);

        $lookup = new PlatformLookup($repository);

        self::assertFalse($lookup->isSelectable('ESP32'));
    }
}
