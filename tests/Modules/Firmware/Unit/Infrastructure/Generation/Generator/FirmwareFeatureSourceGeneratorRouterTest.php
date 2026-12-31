<?php


declare(strict_types=1);

namespace App\Tests\Modules\Firmware\Unit\Infrastructure\Generation\Generator;

use App\Modules\Firmware\Application\Contract\FirmwareFeatureSourceGeneratorInterface;
use App\Modules\Firmware\Domain\Enum\FirmwareTargetType;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationConfiguration;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationSnapshot;
use App\Modules\Firmware\Domain\ValueObject\FirmwarePartitionTableConfiguration;
use App\Modules\Firmware\Domain\ValueObject\FirmwareSourceFile;
use App\Modules\Firmware\Infrastructure\Generation\Generator\FirmwareFeatureSourceGeneratorRouter;
use PHPUnit\Framework\TestCase;

final class FirmwareFeatureSourceGeneratorRouterTest extends TestCase
{

    private const PARTITION_CSV = <<<'CSV'
    # Name, Type, SubType, Offset, Size, Flags
    nvs,data,nvs,0x9000,0x5000,
    otadata,data,ota,0xE000,0x2000,
    app0,app,ota_0,0x10000,0x600000,
    app1,app,ota_1,0x610000,0x600000,
    spiffs,data,spiffs,0xC10000,0x280000,
    coredump,data,coredump,0xE90000,0x10000,
    CSV;

    private function createConfiguration(string $platformCode = 'esp32', string $targetCode = 'esp32',): FirmwareGenerationConfiguration {

        return new FirmwareGenerationConfiguration(
            FirmwareTargetType::MCU,
            $platformCode,
            $targetCode,
            'platformio',
            'arduino',
            [
                'platform_version' => '7.1.2',
                'flash_capacity_mb' => 16,
                'maximum_application_partition_bytes' => 6291456,
            ],
            FirmwarePartitionTableConfiguration::customCsv(
                self::PARTITION_CSV,
            ),
        );
    }

    private function createSnapshot(array $features = []): FirmwareGenerationSnapshot
    {
        return new FirmwareGenerationSnapshot([
            'project_id' => 'project-test',
            'device_id' => 'device-test',
            'features' => $features,
        ]);
    }

    public function testItDelegatesFeatureGenerationToTheMatchingGenerator(): void
    {
        $feature = [
            'feature_code' => 'internet-radio',
            'parameters' => [],
        ];

        $sourceFile = new FirmwareSourceFile(
            'src/features/internet_radio.cpp',
            'void initializeInternetRadio() {}',
        );

        $generator = $this->createMock(
            FirmwareFeatureSourceGeneratorInterface::class,
        );

        $generator
            ->expects(self::once())
            ->method('supports')
            ->with($feature)
            ->willReturn(true);

        $generator
            ->expects(self::once())
            ->method('generate')
            ->with(
                $feature,
                self::isInstanceOf(FirmwareGenerationConfiguration::class),
                self::isInstanceOf(FirmwareGenerationSnapshot::class),
            )
            ->willReturn([$sourceFile]);

        $router = new FirmwareFeatureSourceGeneratorRouter([$generator]);

        $files = iterator_to_array(
            $router->generate(
                $this->createConfiguration(),
                $this->createSnapshot([$feature]),
            ),
        );

        self::assertSame([$sourceFile], $files);
    }

    public function testItReturnsNoFilesWhenThereAreNoSelectedFeatures(): void
    {
        $router = new FirmwareFeatureSourceGeneratorRouter([]);

        self::assertSame(
            [],
            iterator_to_array(
                $router->generate(
                    $this->createConfiguration(),
                    $this->createSnapshot(),
                ),
            ),
        );
    }

    public function testItRejectsAnUnsupportedFeature(): void
    {
        $feature = ['feature_code' => 'unknown-feature'];

        $generator = $this->createMock(
            FirmwareFeatureSourceGeneratorInterface::class,
        );

        $generator
            ->expects(self::once())
            ->method('supports')
            ->with($feature)
            ->willReturn(false);

        $generator
            ->expects(self::never())
            ->method('generate');

        $router = new FirmwareFeatureSourceGeneratorRouter([$generator]);

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage(
            'No firmware source generator supports feature "unknown-feature".',
        );

        iterator_to_array(
            $router->generate(
                $this->createConfiguration(),
                $this->createSnapshot([$feature]),
            ),
        );
    }

    public function testItRejectsMultipleGeneratorsForTheSameFeature(): void
    {
        $feature = ['feature_code' => 'internet-radio'];

        $first = $this->createMock(
            FirmwareFeatureSourceGeneratorInterface::class,
        );

        $first
            ->method('supports')
            ->with($feature)
            ->willReturn(true);

        $first
            ->expects(self::never())
            ->method('generate');

        $second = $this->createMock(
            FirmwareFeatureSourceGeneratorInterface::class,
        );

        $second
            ->method('supports')
            ->with($feature)
            ->willReturn(true);

        $second
            ->expects(self::never())
            ->method('generate');

        $router = new FirmwareFeatureSourceGeneratorRouter([$first, $second]);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage(
            'Multiple feature generators support the same feature.',
        );

        iterator_to_array(
            $router->generate(
                $this->createConfiguration(),
                $this->createSnapshot([$feature]),
            ),
        );
    }

    public function testItRejectsDuplicateGeneratedPaths(): void
    {
        $firstFeature = ['feature_code' => 'internet-radio'];
        $secondFeature = ['feature_code' => 'mp3-player'];

        $duplicateFile = new FirmwareSourceFile(
            'src/features/audio.cpp',
            'void initializeAudio() {}',
        );

        $generator = $this->createMock(
            FirmwareFeatureSourceGeneratorInterface::class,
        );

        $generator
            ->method('supports')
            ->willReturnCallback(
                static fn (array $feature): bool => in_array(
                    $feature['feature_code'] ?? null,
                    ['internet-radio', 'mp3-player'],
                    true,
                ),
            );

        $generator
            ->method('generate')
            ->willReturn([$duplicateFile]);

        $router = new FirmwareFeatureSourceGeneratorRouter([$generator]);

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage(
            'Multiple feature generators produced the same source path "src/features/audio.cpp".',
        );

        iterator_to_array(
            $router->generate(
                $this->createConfiguration(),
                $this->createSnapshot([$firstFeature, $secondFeature]),
            ),
        );
    }

    public function testItRejectsAnInvalidFeatureSnapshotStructure(): void
    {
        $snapshot = $this->createSnapshot([
            'not-a-feature-array',
        ]);

        $router = new FirmwareFeatureSourceGeneratorRouter([]);

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage(
            'Each firmware feature snapshot entry must be an array.',
        );

        iterator_to_array(
            $router->generate($this->createConfiguration(), $snapshot),
        );
    }
}
