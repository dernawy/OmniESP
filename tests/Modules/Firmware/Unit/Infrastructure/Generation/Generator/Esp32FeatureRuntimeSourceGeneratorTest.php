<?php

declare(strict_types=1);

namespace App\Tests\Modules\Firmware\Unit\Infrastructure\Generation\Generator;

use App\Modules\Firmware\Domain\Enum\FirmwareTargetType;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationConfiguration;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationSnapshot;
use App\Modules\Firmware\Infrastructure\Generation\Generator\Esp32FeatureRuntimeSourceGenerator;
use PHPUnit\Framework\TestCase;

final class Esp32FeatureRuntimeSourceGeneratorTest extends TestCase
{
    private function createConfiguration(
        array $options = [],
    ): FirmwareGenerationConfiguration {
        return new FirmwareGenerationConfiguration(
            FirmwareTargetType::MCU,
            'esp32',
            'esp32',
            'platformio',
            'arduino',
            $options,
        );
    }

    private function createSnapshot(
        string $featureCode = 'INTERNET_RADIO',
    ): FirmwareGenerationSnapshot {
        return new FirmwareGenerationSnapshot([
            'project_id' => '11111111-1111-4111-8111-111111111111',
            'features' => [
                [
                    'feature_code' => $featureCode,
                    'parameters' => [],
                ],
            ],
        ]);
    }

    public function testGeneratesSharedRuntimeFilesForInternetRadio(): void
    {
        $generator = new Esp32FeatureRuntimeSourceGenerator();

        $files = iterator_to_array(
            $generator->generate(
                $this->createConfiguration(),
                $this->createSnapshot('INTERNET_RADIO'),
            ),
        );

        self::assertCount(3, $files);

        self::assertSame(
            'include/omni/features/feature_runtime.hpp',
            $files[0]->getPath(),
        );

        self::assertSame(
            'lib/OmniGeneratedAudio/src/omni/audio/audio_engine.hpp',
            $files[1]->getPath(),
        );

        self::assertSame(
            'lib/OmniGeneratedAudio/src/omni/audio/audio_engine.cpp',
            $files[2]->getPath(),
        );
    }

    public function testGeneratesSharedRuntimeFilesForMp3Player(): void
    {
        $generator = new Esp32FeatureRuntimeSourceGenerator();

        $files = iterator_to_array(
            $generator->generate(
                $this->createConfiguration(),
                $this->createSnapshot('MP3_PLAYER'),
            ),
        );

        self::assertCount(3, $files);
    }

    public function testUsesConfiguredProjectNameInLibraryPath(): void
    {
        $generator = new Esp32FeatureRuntimeSourceGenerator();

        $files = iterator_to_array(
            $generator->generate(
                $this->createConfiguration([
                    'project_name' => 'MyMediaBox',
                ]),
                $this->createSnapshot(),
            ),
        );

        self::assertSame(
            'lib/OmniGeneratedAudio/src/omni/audio/audio_engine.cpp',
            $files[2]->getPath(),
        );
    }

    public function testDoesNotGenerateAudioRuntimeWithoutAudioFeatures(): void
    {
        $generator = new Esp32FeatureRuntimeSourceGenerator();

        $files = iterator_to_array(
            $generator->generate(
                $this->createConfiguration(),
                $this->createSnapshot('OTHER_FEATURE'),
            ),
        );

        self::assertSame([], $files);
    }

    public function testGeneratedEngineContainsOneSharedAudioInstance(): void
    {
        $generator = new Esp32FeatureRuntimeSourceGenerator();

        $files = iterator_to_array(
            $generator->generate(
                $this->createConfiguration(),
                $this->createSnapshot(),
            ),
        );

        $source = $files[2]->getContent();

        self::assertStringContainsString(
            'static ::Audio instance;',
            $source,
        );

        self::assertStringContainsString(
            'audioEngine().loop();',
            $source,
        );
    }

    public function testGeneratedRuntimeDefinesFeatureLifecycleContract(): void
    {
        $generator = new Esp32FeatureRuntimeSourceGenerator();

        $files = iterator_to_array(
            $generator->generate(
                $this->createConfiguration(),
                $this->createSnapshot(),
            ),
        );

        $header = $files[0]->getContent();

        self::assertStringContainsString(
            'class FeatureRuntime',
            $header,
        );

        self::assertStringContainsString('virtual bool begin()', $header);
        self::assertStringContainsString('virtual void update()', $header);
        self::assertStringContainsString('virtual void stop()', $header);
        self::assertStringContainsString('virtual bool isReady() const', $header);
    }

    public function testRejectsUnsafeProjectName(): void
    {
        $generator = new Esp32FeatureRuntimeSourceGenerator();

        $this->expectException(\DomainException::class);

        iterator_to_array(
            $generator->generate(
                $this->createConfiguration([
                    'project_name' => '../outside',
                ]),
                $this->createSnapshot(),
            ),
        );
    }
}
