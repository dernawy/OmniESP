<?php

declare(strict_types=1);

namespace App\Tests\Modules\Firmware\Unit\Domain\ValueObject;

use App\Modules\Firmware\Domain\Entity\FirmwareConfigurationRevision;
use App\Modules\Firmware\Domain\Enum\FirmwareTargetType;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationConfiguration;
use InvalidArgumentException;
use Symfony\Component\Uid\Uuid;
use PHPUnit\Framework\TestCase;

final class FirmwareGenerationConfigurationBuildFlagsTest extends TestCase
{
    private function createConfiguration(array $flags = [], array $customFlags = [],): FirmwareGenerationConfiguration
    {
        return new FirmwareGenerationConfiguration(
            FirmwareTargetType::MCU,
            'esp32',
            'esp32',
            'platformio',
            'arduino',
            [
                'board' => 'esp32s3-devkitc-1',
                'board_mcu' => 'esp32s3',
                'platform_version' => '7.1.2',
            ],
            null,
            $flags,
            $customFlags,
        );
    }

    public function testItSerializesAndRestoresSelectedBuildFlags(): void
    {
        $configuration = $this->createConfiguration([
            'usb_cdc_enabled',
            'core_debug_verbose',
        ]);

        $serialized = $configuration->toArray();

        self::assertSame(
            [
                'core_debug_verbose',
                'usb_cdc_enabled',
            ],
            $serialized['build_flags'],
        );

        $restored = FirmwareGenerationConfiguration::fromArray($serialized);

        self::assertSame(
            $configuration->toArray(),
            $restored->toArray(),
        );
    }

    public function testItKeepsOldConfigurationsWithoutBuildFlagsCompatible(): void
    {
        $configuration = $this->createConfiguration();

        self::assertArrayNotHasKey('build_flags', $configuration->toArray());

        $restored = FirmwareGenerationConfiguration::fromArray(
            $configuration->toArray(),
        );

        self::assertSame([], $restored->buildFlags);
        self::assertSame($configuration->toArray(), $restored->toArray());
    }

    public function testItRejectsDuplicateBuildFlagIdentifiers(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('invalid or duplicate');

        $this->createConfiguration([
            'core_debug_info',
            'core_debug_info',
        ]);
    }

    public function testItRejectsMalformedBuildFlagIdentifiers(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->createConfiguration([
            '-DCORE_DEBUG_LEVEL=5',
        ]);
    }

    public function testBuildFlagsAreIncludedInImmutableRevisionIntegrity(): void
    {
        $firmwareId = Uuid::v4()->toRfc4122();

        $first = FirmwareConfigurationRevision::create(
            $firmwareId,
            1,
            $this->createConfiguration(['core_debug_info']),
        );

        $second = FirmwareConfigurationRevision::create(
            $firmwareId,
            2,
            $this->createConfiguration(['core_debug_verbose']),
        );

        self::assertTrue($first->verifyIntegrity());
        self::assertTrue($second->verifyIntegrity());

        self::assertSame(
            ['core_debug_info'],
            $first->getConfiguration()->buildFlags,
        );

        self::assertSame(
            ['core_debug_verbose'],
            $second->getConfiguration()->buildFlags,
        );

        self::assertNotSame(
            $first->getChecksum(),
            $second->getChecksum(),
        );
    }

    public function testItSerializesAndRestoresCustomBuildFlags(): void
    {
        $configuration = $this->createConfiguration(
            ['core_debug_verbose'],
            [
                [
                    'name' => 'MY_FEATURE',
                    'has_value' => false,
                    'value' => null,
                ],
                [
                    'name' => 'BUFFER_SIZE',
                    'has_value' => true,
                    'value' => '4096',
                ],
                [
                    'name' => 'EMPTY_VALUE',
                    'has_value' => true,
                    'value' => '',
                ],
            ],
        );

        $serialized = $configuration->toArray();

        self::assertSame(
            [
                [
                    'name' => 'BUFFER_SIZE',
                    'has_value' => true,
                    'value' => '4096',
                ],
                [
                    'name' => 'EMPTY_VALUE',
                    'has_value' => true,
                    'value' => '',
                ],
                [
                    'name' => 'MY_FEATURE',
                    'has_value' => false,
                    'value' => null,
                ],
            ],
            $serialized['custom_build_flags'],
        );

        $restored = FirmwareGenerationConfiguration::fromArray($serialized);

        self::assertSame($serialized, $restored->toArray());
    }

    public function testItOmitsEmptyCustomFlagsForBackwardCompatibility(): void
    {
        $configuration = $this->createConfiguration();

        self::assertArrayNotHasKey('custom_build_flags', $configuration->toArray());

        $restored = FirmwareGenerationConfiguration::fromArray(
            $configuration->toArray(),
        );

        self::assertSame([], $restored->customBuildFlags);
    }

    public function testItRejectsDuplicateCustomFlagNames(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('invalid or duplicate custom build flag');

        $this->createConfiguration([], [
            ['name' => 'DUPLICATE', 'has_value' => false, 'value' => null],
            ['name' => 'DUPLICATE', 'has_value' => true, 'value' => '1'],
        ]);
    }

    public function testCustomFlagsAreIncludedInImmutableRevisionIntegrity(): void
    {
        $firmwareId = Uuid::v4()->toRfc4122();

        $first = FirmwareConfigurationRevision::create(
            $firmwareId,
            1,
            $this->createConfiguration([], [
                ['name' => 'MY_FEATURE', 'has_value' => false, 'value' => null],
            ]),
        );

        $second = FirmwareConfigurationRevision::create(
            $firmwareId,
            2,
            $this->createConfiguration([], [
                ['name' => 'MY_FEATURE', 'has_value' => true, 'value' => '1'],
            ]),
        );

        self::assertTrue($first->verifyIntegrity());
        self::assertTrue($second->verifyIntegrity());
        self::assertNotSame($first->getChecksum(), $second->getChecksum());
    }
}
