<?php

declare(strict_types=1);

namespace App\Tests\Modules\Firmware\Unit\Domain\ValueObject;

use App\Modules\Firmware\Domain\ValueObject\FirmwarePartitionTableConfiguration;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class FirmwarePartitionTableConfigurationTest extends TestCase
{
    public function testItCreatesAndVerifiesCustomCsvConfiguration(): void
    {
        $content = "# Name, Type, SubType, Offset, Size, Flags\n"
            . "nvs, data, nvs, 0x9000, 0x5000,\n";

        $configuration = FirmwarePartitionTableConfiguration::customCsv(
            $content,
            'custom.csv',
        );

        self::assertSame('custom_csv', $configuration->mode);
        self::assertSame($content, $configuration->content);
        self::assertSame('custom.csv', $configuration->sourceFilename);
        self::assertSame(hash('sha256', $content), $configuration->sha256);

        $restored = FirmwarePartitionTableConfiguration::fromArray(
            $configuration->toArray(),
        );

        self::assertSame($configuration->toArray(), $restored->toArray());
    }

    public function testItAcceptsExactlyTheMaximumCsvSize(): void
    {
        $content = str_repeat('a', FirmwarePartitionTableConfiguration::MAX_CSV_BYTES);

        $configuration = FirmwarePartitionTableConfiguration::customCsv($content);

        self::assertSame(
            FirmwarePartitionTableConfiguration::MAX_CSV_BYTES,
            strlen($configuration->content),
        );
    }

    public function testItRejectsCsvLargerThan128KiB(): void
    {
        $this->expectException(InvalidArgumentException::class);

        FirmwarePartitionTableConfiguration::customCsv(
            str_repeat('a', FirmwarePartitionTableConfiguration::MAX_CSV_BYTES + 1),
        );
    }

    public function testItRejectsEmptyCsv(): void
    {
        $this->expectException(InvalidArgumentException::class);

        FirmwarePartitionTableConfiguration::customCsv('');
    }

    public function testItRejectsNullBytes(): void
    {
        $this->expectException(InvalidArgumentException::class);

        FirmwarePartitionTableConfiguration::customCsv("partition\0data");
    }

    public function testItRejectsAnUnsafeSourceFilename(): void
    {
        $this->expectException(InvalidArgumentException::class);

        FirmwarePartitionTableConfiguration::customCsv(
            'partition,data',
            '../outside.csv',
        );
    }

    public function testItRejectsTamperedPersistedContent(): void
    {
        $configuration = FirmwarePartitionTableConfiguration::customCsv(
            "nvs,data,nvs,0x9000,0x5000,\n",
        );

        $data = $configuration->toArray();
        $data['content'] = 'tampered';

        $this->expectException(InvalidArgumentException::class);
        FirmwarePartitionTableConfiguration::fromArray($data);
    }

    public function testItSupportsEachPartitionSelectionMode(): void
    {
        $content = "nvs,data,nvs,0x9000,0x5000,\n";

        self::assertSame(
            'board_default',
            FirmwarePartitionTableConfiguration::boardDefault(
                $content,
                'default.csv',
            )->mode,
        );

        self::assertSame(
            'huge_app',
            FirmwarePartitionTableConfiguration::hugeApplication(
                $content,
                'huge_app.csv',
            )->mode,
        );

        self::assertSame(
            'visual',
            FirmwarePartitionTableConfiguration::visualEditor($content)->mode,
        );
    }

    public function testItPreservesTheExactVisualEditorCsvAcrossSerialization(): void
    {
        $content = implode("\n", [
            '# Name, Type, SubType, Offset, Size, Flags',
            'nvs,data,nvs,0x9000,20K,',
            'app0,app,factory,,3M,',
            '',
        ]);

        $configuration = FirmwarePartitionTableConfiguration::visualEditor(
            $content,
        );

        self::assertSame('visual', $configuration->mode);
        self::assertSame($content, $configuration->content);
        self::assertSame('visual-editor.csv', $configuration->sourceFilename);
        self::assertSame(hash('sha256', $content), $configuration->sha256);

        $restored = FirmwarePartitionTableConfiguration::fromArray(
            $configuration->toArray(),
        );

        self::assertSame($configuration->toArray(), $restored->toArray());
    }
}
