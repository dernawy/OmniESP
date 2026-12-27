<?php


namespace App\Tests\Modules\Deployment\Unit\Domain\Enum;

use App\Modules\Deployment\Domain\Enum\DeploymentStrategy;
use PHPUnit\Framework\TestCase;

final class DeploymentStrategyTest extends TestCase
{
    public function testOtaRequiresNetwork(): void
    {
        self::assertTrue(DeploymentStrategy::OTA->requiresNetwork());
        self::assertFalse(DeploymentStrategy::OTA->requiresPhysicalConnection());
    }

    public function testUsbSerialRequiresPhysicalConnection(): void
    {
        self::assertFalse(DeploymentStrategy::USB_SERIAL->requiresNetwork());
        self::assertTrue(DeploymentStrategy::USB_SERIAL->requiresPhysicalConnection());
    }
}
