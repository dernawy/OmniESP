<?php

declare(strict_types=1);

namespace App\Tests\Modules\PlatformCatalog\Domain\Enum;

use App\Modules\PlatformCatalog\Domain\Enum\PlatformStatus;
use PHPUnit\Framework\TestCase;

final class PlatformStatusTest extends TestCase
{
    public function testOnlyActivePlatformsAreSelectable(): void
    {
        self::assertTrue(PlatformStatus::ACTIVE->isSelectable());

        self::assertFalse(PlatformStatus::DRAFT->isSelectable());
        self::assertFalse(PlatformStatus::DEPRECATED->isSelectable());
        self::assertFalse(PlatformStatus::DISABLED->isSelectable());
    }

    public function testDraftAndDisabledPlatformsCanBeActivated(): void
    {
        self::assertTrue(PlatformStatus::DRAFT->canBeActivated());
        self::assertTrue(PlatformStatus::DISABLED->canBeActivated());

        self::assertFalse(PlatformStatus::ACTIVE->canBeActivated());
        self::assertFalse(PlatformStatus::DEPRECATED->canBeActivated());
    }

    public function testOnlyActivePlatformsCanBeDeprecated(): void
    {
        self::assertTrue(PlatformStatus::ACTIVE->canBeDeprecated());

        self::assertFalse(PlatformStatus::DRAFT->canBeDeprecated());
        self::assertFalse(PlatformStatus::DEPRECATED->canBeDeprecated());
        self::assertFalse(PlatformStatus::DISABLED->canBeDeprecated());
    }
}
