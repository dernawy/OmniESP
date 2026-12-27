<?php

declare(strict_types=1);

namespace App\Tests\Modules\Monitoring\Unit\Domain\Enum;

use App\Modules\Monitoring\Domain\Enum\DeviceConnectionStatus;
use PHPUnit\Framework\TestCase;

final class DeviceConnectionStatusTest extends TestCase
{
    public function testUnknownStatusHasNotReported(): void
    {
        self::assertFalse(DeviceConnectionStatus::UNKNOWN->hasReported());
        self::assertFalse(DeviceConnectionStatus::UNKNOWN->isOnline());
        self::assertFalse(DeviceConnectionStatus::UNKNOWN->isOffline());
    }

    public function testOnlineStatusIsReported(): void
    {
        self::assertTrue(DeviceConnectionStatus::ONLINE->hasReported());
        self::assertTrue(DeviceConnectionStatus::ONLINE->isOnline());
        self::assertFalse(DeviceConnectionStatus::ONLINE->isOffline());
    }

    public function testOfflineStatusIsReported(): void
    {
        self::assertTrue(DeviceConnectionStatus::OFFLINE->hasReported());
        self::assertFalse(DeviceConnectionStatus::OFFLINE->isOnline());
        self::assertTrue(DeviceConnectionStatus::OFFLINE->isOffline());
    }
}
