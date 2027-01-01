<?php

declare(strict_types=1);

namespace App\Tests\Modules\Firmware\Unit\Application\Service;

use App\Modules\Firmware\Application\Service\FirmwarePartitionTableParser;
use App\Modules\Firmware\Application\Service\FirmwarePartitionTableValidator;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class FirmwarePartitionTableValidatorTest extends TestCase
{
    private FirmwarePartitionTableValidator $validator;

    protected function setUp(): void
    {
        $this->validator = new FirmwarePartitionTableValidator(
            new FirmwarePartitionTableParser(),
        );
    }

    public function testItParsesAndCalculatesAutomaticOffsets(): void
    {
        $result = $this->validator->validate(
            implode("\n", [
                '# ESP32 partition table',
                'nvs,data,nvs,,20K,',
                'factory,app,factory,,1M,',
                'ota_0,app,ota_0,,1M,',
                '',
            ]),
            4,
        );

        self::assertCount(3, $result['partitions']);

        self::assertSame(0x9000, $result['partitions'][0]['offset']);
        self::assertSame(0x10000, $result['partitions'][1]['offset']);
        self::assertSame(0x110000, $result['partitions'][2]['offset']);

        self::assertSame(4 * 1024 * 1024, $result['flashCapacityBytes']);
        self::assertSame(1024 * 1024, $result['maximumApplicationPartitionBytes']);

        self::assertStringContainsString(
            'factory,app,factory,0x10000,0x100000,',
            $result['normalizedCsv'],
        );
    }

    public function testItAcceptsExplicitAlignedOffsetsAndHexadecimalSizes(): void
    {
        $result = $this->validator->validate(
            "nvs,data,nvs,0x9000,0x5000,\n"
            . "factory,app,factory,0x10000,0x100000,\n",
            4,
        );

        self::assertSame(0x9000, $result['partitions'][0]['offset']);
        self::assertSame(0x10000, $result['partitions'][1]['offset']);
        self::assertSame(0x100000, $result['partitions'][1]['size']);
    }

    public function testItRejectsDuplicatePartitionNames(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('is duplicated');

        $this->validator->validate(
            "nvs,data,nvs,,0x5000,\n"
            . "NVS,data,nvs,,0x5000,\n"
            . "factory,app,factory,,1M,\n",
            4,
        );
    }

    public function testItRejectsOverlappingPartitions(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('overlaps');

        $this->validator->validate(
            "nvs,data,nvs,0x9000,0x5000,\n"
            . "factory,app,factory,0x10000,1M,\n"
            . "ota_0,app,ota_0,0x100000,1M,\n",
            4,
        );
    }

    public function testItRejectsAnUnalignedApplicationOffset(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('aligned to 0x10000');

        $this->validator->validate(
            "nvs,data,nvs,,0x5000,\n"
            . "factory,app,factory,0x11000,1M,\n",
            4,
        );
    }

    public function testItRejectsAnUnalignedPartitionSize(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('not aligned to 0x1000');

        $this->validator->validate(
            "nvs,data,nvs,,0x5001,\n"
            . "factory,app,factory,,1M,\n",
            4,
        );
    }

    public function testItRejectsPartitionsOutsidePhysicalFlashCapacity(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('beyond the selected 2 MB');

        $this->validator->validate(
            "nvs,data,nvs,,0x5000,\n"
            . "factory,app,factory,,2M,\n"
            . "ota_0,app,ota_0,,1M,\n",
            2,
        );
    }

    public function testItRequiresAnApplicationPartition(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('at least one application partition');

        $this->validator->validate(
            "nvs,data,nvs,,0x5000,\n"
            . "spiffs,data,spiffs,,1M,\n",
            4,
        );
    }

    public function testItRejectsUnsupportedPartitionTypesAndSubtypes(): void
    {
        try {
            $this->validator->validate(
                "nvs,unknown,nvs,,0x5000,\n"
                . "factory,app,factory,,1M,\n",
                4,
            );

            self::fail('An unsupported partition type should be rejected.');
        } catch (InvalidArgumentException $exception) {
            self::assertStringContainsString('unsupported type', $exception->getMessage());
        }

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('unsupported app subtype');

        $this->validator->validate(
            "factory,app,not_a_subtype,,1M,\n",
            4,
        );
    }

    public function testItAcceptsTheEspIdfOtaDataSubtype(): void
    {
        $result = $this->validator->validate(
            "nvs,data,nvs,,20K,\n"
            . "otadata,data,ota,,8K,\n"
            . "ota_0,app,ota_0,,1M,\n"
            . "ota_1,app,ota_1,,1M,\n",
            4,
        );

        self::assertSame('otadata', $result['partitions'][1]['name']);
        self::assertSame('data', $result['partitions'][1]['type']);
        self::assertSame('ota', $result['partitions'][1]['subtype']);
        self::assertSame(0x2000, $result['partitions'][1]['size']);

        self::assertStringContainsString(
            'otadata,data,ota,',
            $result['normalizedCsv'],
        );
    }

    public function testItRejectsTheOtaDataPartitionNameUsedAsItsSubtype(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'Partition "otadata" on line 2 has an unsupported data subtype.',
        );

        $this->validator->validate(
            "nvs,data,nvs,,20K,\n"
            . "otadata,data,otadata,,8K,\n"
            . "ota_0,app,ota_0,,1M,\n",
            4,
        );
    }

    public function testItRejectsInvalidCsvColumnCounts(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('five or six CSV columns');

        $this->validator->validate(
            "factory,app,factory,1M\n",
            4,
        );
    }

    public function testItRejectsUnsupportedFlags(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('unsupported flag');

        $this->validator->validate(
            "factory,app,factory,,1M,unknown_flag\n",
            4,
        );
    }

    public function testItRejectsPartitionTablesWithNoDefinitions(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('does not contain any partition definitions');

        $this->validator->validate(
            "# Empty partition table\n",
            4,
        );
    }

    public function testItConvertsPhysicalFlashCapacitiesFromMegabytesToBytes(): void
    {
        $csv = "nvs,data,nvs,0x9000,0x5000,\n"
            . "factory,app,factory,0x10000,1M,\n";

        foreach ([4, 8, 16, 32] as $capacityMb) {
            $result = $this->validator->validate($csv, $capacityMb);

            self::assertSame(
                $capacityMb * 1_048_576,
                $result['flashCapacityBytes'],
                sprintf('Incorrect byte conversion for %d MB flash.', $capacityMb),
            );

            self::assertSame(
                1_048_576,
                $result['maximumApplicationPartitionBytes'],
            );

            self::assertLessThanOrEqual(
                $result['flashCapacityBytes'],
                $result['partitions'][1]['end'],
            );
        }
    }

    public function testUploadedCsvAndVisualEditorProduceEquivalentValidatedLayouts(): void
    {
        $csv = implode("\n", [
            '# Name, Type, SubType, Offset, Size, Flags',
            'nvs,data,nvs,0x9000,20K,',
            'factory,app,factory,,3M,',
            'spiffs,data,spiffs,,1M,',
            '',
        ]);

        $uploadedConfiguration = \App\Modules\Firmware\Domain\ValueObject\FirmwarePartitionTableConfiguration::customCsv(
            $csv,
            'uploaded-partitions.csv',
        );

        $visualConfiguration = \App\Modules\Firmware\Domain\ValueObject\FirmwarePartitionTableConfiguration::visualEditor(
            $csv,
        );

        $uploadedResult = $this->validator->validate(
            $uploadedConfiguration->content,
            8,
        );

        $visualResult = $this->validator->validate(
            $visualConfiguration->content,
            8,
        );

        self::assertSame(
            $uploadedResult['partitions'],
            $visualResult['partitions'],
        );

        self::assertSame(
            $uploadedResult['normalizedCsv'],
            $visualResult['normalizedCsv'],
        );

        self::assertSame(
            $uploadedResult['flashCapacityBytes'],
            $visualResult['flashCapacityBytes'],
        );

        self::assertSame(
            $uploadedResult['maximumApplicationPartitionBytes'],
            $visualResult['maximumApplicationPartitionBytes'],
        );

        self::assertNotSame(
            $uploadedConfiguration->mode,
            $visualConfiguration->mode,
        );
    }

    public function testItRejectsInvalidPhysicalFlashCapacity(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('at least 1 MB');

        $this->validator->validate(
            "factory,app,factory,,1M,\n",
            0,
        );
    }
}
