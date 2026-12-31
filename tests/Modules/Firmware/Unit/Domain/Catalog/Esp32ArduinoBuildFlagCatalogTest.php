<?php

declare(strict_types=1);

namespace App\Tests\Modules\Firmware\Unit\Domain\Catalog;

use App\Modules\Firmware\Domain\Catalog\Esp32ArduinoBuildFlagCatalog;
use DomainException;
use PHPUnit\Framework\TestCase;

final class Esp32ArduinoBuildFlagCatalogTest extends TestCase
{
    public function testItProvidesTheApprovedCategories(): void
    {
        self::assertSame(
            [
                ['id' => 'networking', 'label' => 'Networking'],
                ['id' => 'memory_psram', 'label' => 'Memory and PSRAM'],
                ['id' => 'performance', 'label' => 'Performance'],
                ['id' => 'debugging', 'label' => 'Debugging and diagnostics'],
                ['id' => 'esp32_arduino', 'label' => 'ESP32 / Arduino configuration'],
            ],
            Esp32ArduinoBuildFlagCatalog::categories(),
        );
    }

    public function testItIncludesDebugLevelsAndBoardCompatibilityMetadata(): void
    {
        $flags = Esp32ArduinoBuildFlagCatalog::all();
        $byId = [];

        foreach ($flags as $flag) {
            $byId[$flag['id']] = $flag;
        }

        self::assertSame('-DCORE_DEBUG_LEVEL=0', $byId['core_debug_none']['argument']);
        self::assertSame('-DCORE_DEBUG_LEVEL=5', $byId['core_debug_verbose']['argument']);

        self::assertContains(
            'esp32s3',
            $byId['usb_mode_hardware_cdc']['chipFamilies'],
        );

        self::assertNotContains(
            'esp32c3',
            $byId['usb_mode_hardware_cdc']['chipFamilies'],
        );
    }

    public function testItAcceptsCompatibleSelectionsAndReturnsCanonicalIdentifiers(): void
    {
        $selected = Esp32ArduinoBuildFlagCatalog::validateSelection(
            [
                'usb_mode_hardware_cdc',
                'core_debug_verbose',
                'usb_cdc_enabled',
            ],
            [
                'build' => [
                    'mcu' => 'esp32s3',
                ],
            ],
        );

        self::assertSame(
            [
                'core_debug_verbose',
                'usb_cdc_enabled',
                'usb_mode_hardware_cdc',
            ],
            $selected,
        );
    }

    public function testItRejectsFlagsIncompatibleWithTheSelectedBoard(): void
    {
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('not compatible with the selected board');

        Esp32ArduinoBuildFlagCatalog::validateSelection(
            ['usb_mode_hardware_cdc'],
            [
                'build' => [
                    'mcu' => 'esp32c3',
                ],
            ],
        );
    }

    public function testItRejectsManagedFlags(): void
    {
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('not available for manual selection');

        Esp32ArduinoBuildFlagCatalog::validateSelection(
            ['managed_board_has_psram'],
            [
                'build' => [
                    'mcu' => 'esp32',
                ],
            ],
        );
    }

    public function testItRejectsConflictingSelectionsInTheSameGroup(): void
    {
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('Choose only one option');

        Esp32ArduinoBuildFlagCatalog::validateSelection(
            [
                'core_debug_none',
                'core_debug_verbose',
            ],
            [
                'build' => [
                    'mcu' => 'esp32',
                ],
            ],
        );
    }

    public function testItRejectsDuplicateAndUnknownIdentifiers(): void
    {
        try {
            Esp32ArduinoBuildFlagCatalog::validateSelection(
                ['core_debug_info', 'core_debug_info'],
                ['build' => ['mcu' => 'esp32']],
            );

            self::fail('Duplicate identifiers must be rejected.');
        } catch (DomainException $exception) {
            self::assertSame(
                'A build flag cannot be selected more than once.',
                $exception->getMessage(),
            );
        }

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('not available for manual selection');

        Esp32ArduinoBuildFlagCatalog::validateSelection(
            ['unknown_flag'],
            ['build' => ['mcu' => 'esp32']],
        );
    }

    public function testItRejectsSelectionsAboveTheLimit(): void
    {
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('no more than 20');

        Esp32ArduinoBuildFlagCatalog::validateSelection(
            array_fill(0, 21, 'core_debug_info'),
            ['build' => ['mcu' => 'esp32']],
        );
    }

    public function testItResolvesOnlyTheSelectedCompilerArguments(): void
    {
        self::assertSame(
            [
                '-DCORE_DEBUG_LEVEL=5',
                '-DARDUINO_USB_CDC_ON_BOOT=1',
            ],
            Esp32ArduinoBuildFlagCatalog::argumentsForSelection(
                [
                    'core_debug_verbose',
                    'usb_cdc_enabled',
                ],
                'esp32s3',
            ),
        );
    }

    public function testItPreservesCompilerDefinesWithAndWithoutExplicitValues(): void
    {
        self::assertSame(
            '-DCONFIG_LWIP_IP_FORWARD=1',
            Esp32ArduinoBuildFlagCatalog::compilerDefineArgument(
                'CONFIG_LWIP_IP_FORWARD',
                '1',
            ),
        );

        self::assertSame(
            '-DCONFIG_ESPTOOLPY_FLASHSIZE_16MB',
            Esp32ArduinoBuildFlagCatalog::compilerDefineArgument(
                'CONFIG_ESPTOOLPY_FLASHSIZE_16MB',
            ),
        );

        self::assertSame(
            '-DNAME=',
            Esp32ArduinoBuildFlagCatalog::compilerDefineArgument('NAME', ''),
        );
    }

    public function testItRejectsInvalidCompilerDefineNamesAndValues(): void
    {
        try {
            Esp32ArduinoBuildFlagCatalog::compilerDefineArgument(
                'INVALID-NAME',
                '1',
            );

            self::fail('Invalid compiler define names must be rejected.');
        } catch (DomainException $exception) {
            self::assertSame(
                'The compiler define name is invalid.',
                $exception->getMessage(),
            );
        }

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('The compiler define value is invalid.');

        Esp32ArduinoBuildFlagCatalog::compilerDefineArgument(
            'VALID_NAME',
            "1\n-DINJECTED=1",
        );
    }

    public function testItValidatesCustomFlagsWithNoValueAndExplicitEmptyValue(): void
    {
        $validated = Esp32ArduinoBuildFlagCatalog::validateCustomFlags(
            [
                [
                    'name' => 'FEATURE_ENABLED',
                    'has_value' => false,
                    'value' => null,
                ],
                [
                    'name' => 'EMPTY_VALUE',
                    'has_value' => true,
                    'value' => '',
                ],
                [
                    'name' => 'BUFFER_SIZE',
                    'has_value' => true,
                    'value' => '4096',
                ],
            ],
            [],
        );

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
                    'name' => 'FEATURE_ENABLED',
                    'has_value' => false,
                    'value' => null,
                ],
            ],
            $validated,
        );

        self::assertSame(
            [
                '-DBUFFER_SIZE=4096',
                '-DEMPTY_VALUE=',
                '-DFEATURE_ENABLED',
            ],
            Esp32ArduinoBuildFlagCatalog::argumentsForCustomFlags($validated, []),
        );
    }

    public function testItRejectsMalformedCustomFlagStructures(): void
    {
        $invalidFlags = [
            [
                'name' => 'VALID_NAME',
                'has_value' => 'false',
                'value' => null,
            ],
            [
                'name' => 'VALID_NAME',
                'has_value' => false,
                'value' => '1',
            ],
            [
                'name' => 'VALID_NAME',
                'has_value' => true,
                'value' => null,
            ],
            [
                'name' => 'INVALID-NAME',
                'has_value' => false,
                'value' => null,
            ],
            [
                'name' => 'VALID_NAME',
                'has_value' => true,
            ],
        ];

        foreach ($invalidFlags as $flag) {
            try {
                Esp32ArduinoBuildFlagCatalog::validateCustomFlags(
                    [$flag],
                    [],
                );

                self::fail('Malformed custom build flags must be rejected.');
            } catch (DomainException $exception) {
                self::assertNotSame('', $exception->getMessage());
            }
        }
    }

    public function testItAcceptsMaximumDefineValueLengthAndRejectsLongerValues(): void
    {
        $maximumValue = str_repeat('A', 128);

        self::assertSame(
            '-DVALUE=' . $maximumValue,
            Esp32ArduinoBuildFlagCatalog::compilerDefineArgument(
                'VALUE',
                $maximumValue,
            ),
        );

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('The compiler define value is invalid.');

        Esp32ArduinoBuildFlagCatalog::compilerDefineArgument(
            'VALUE',
            str_repeat('A', 129),
        );
    }

    public function testItRejectsCustomFlagsThatConflictWithSelectedCatalogueFlags(): void
    {
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('conflicts with a selected catalogue flag');

        Esp32ArduinoBuildFlagCatalog::validateCustomFlags(
            [
                [
                    'name' => 'CORE_DEBUG_LEVEL',
                    'has_value' => true,
                    'value' => '5',
                ],
            ],
            ['core_debug_verbose'],
        );
    }

    public function testItRejectsDuplicateCustomFlagNames(): void
    {
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('is duplicated');

        Esp32ArduinoBuildFlagCatalog::validateCustomFlags(
            [
                ['name' => 'MY_FLAG', 'has_value' => false, 'value' => null],
                ['name' => 'MY_FLAG', 'has_value' => true, 'value' => '1'],
            ],
            [],
        );
    }

    public function testItRejectsMoreThanTwentyCustomFlags(): void
    {
        $flags = [];

        for ($index = 0; $index < 21; $index++) {
            $flags[] = [
                'name' => 'CUSTOM_FLAG_' . $index,
                'has_value' => false,
                'value' => null,
            ];
        }

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('no more than 20');

        Esp32ArduinoBuildFlagCatalog::validateCustomFlags($flags, []);
    }

    public function testItRejectsCustomFlagValuesThatCouldInjectCompilerArguments(): void
    {
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('compiler define value is invalid');

        Esp32ArduinoBuildFlagCatalog::validateCustomFlags(
            [
                [
                    'name' => 'MY_FLAG',
                    'has_value' => true,
                    'value' => "1\n-DINJECTED=1",
                ],
            ],
            [],
        );
    }

    public function testItRejectsCustomFlagsThatConflictWithAutomaticallyManagedDefines(): void
    {
        foreach ([
                     'BOARD_HAS_PSRAM',
                     'CONFIG_ESPTOOLPY_FLASHSIZE_16MB',
                     'CONFIG_LWIP_IPV4_NAPT',
                     'CONFIG_LWIP_IP_FORWARD',
                 ] as $name) {
            try {
                Esp32ArduinoBuildFlagCatalog::validateCustomFlags(
                    [
                        [
                            'name' => $name,
                            'has_value' => true,
                            'value' => '1',
                        ],
                    ],
                    [],
                );

                self::fail(sprintf('The managed define "%s" must be rejected.', $name));
            } catch (DomainException $exception) {
                self::assertStringContainsString(
                    'managed automatically by OmniESP',
                    $exception->getMessage(),
                );
            }
        }
    }

    public function testItReservesTheCompleteFlashSizeDefineNamespace(): void
    {
        self::assertTrue(
            Esp32ArduinoBuildFlagCatalog::isManagedDefineName(
                'CONFIG_ESPTOOLPY_FLASHSIZE_16MB',
            ),
        );

        self::assertTrue(
            Esp32ArduinoBuildFlagCatalog::isManagedDefineName(
                'CONFIG_ESPTOOLPY_FLASHSIZE_128MB',
            ),
        );

        self::assertFalse(
            Esp32ArduinoBuildFlagCatalog::isManagedDefineName(
                'CONFIG_ESPTOOLPY_FLASHMODE_DIO',
            ),
        );
    }

    public function testItGeneratesAllManagedArgumentsFromTheEffectiveFlashCapacity(): void
    {
        self::assertSame(
            [
                '-DBOARD_HAS_PSRAM',
                '-mfix-esp32-psram-cache-issue',
                '-DCONFIG_ESPTOOLPY_FLASHSIZE_8MB',
                '-DCONFIG_LWIP_IPV4_NAPT=1',
                '-DCONFIG_LWIP_IP_FORWARD=1',
            ],
            Esp32ArduinoBuildFlagCatalog::managedArguments(8),
        );
    }
}
