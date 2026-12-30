<?php

declare(strict_types=1);

namespace App\Tests\Modules\Firmware\Unit\Infrastructure\Generation\Generator;

use App\Modules\Firmware\Domain\Enum\FirmwareTargetType;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationConfiguration;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationSnapshot;
use App\Modules\Firmware\Infrastructure\Generation\Generator\Esp32AudioFeatureControllerSourceGenerator;
use DomainException;
use PHPUnit\Framework\TestCase;

final class Esp32AudioFeatureControllerSourceGeneratorTest extends TestCase
{
    private Esp32AudioFeatureControllerSourceGenerator $generator;

    protected function setUp(): void
    {
        $this->generator = new Esp32AudioFeatureControllerSourceGenerator();
    }

    public function testGeneratesControllerForInternetRadio(): void
    {
        $contents = $this->generate([
            ['feature_code' => 'INTERNET_RADIO'],
        ]);

        self::assertArrayHasKey(
            'lib/OmniGeneratedAudio/src/omni/features/audio_feature_controller.hpp',
            $contents,
        );

        self::assertArrayHasKey(
            'lib/OmniGeneratedAudio/src/omni/features/audio_feature_controller.cpp',
            $contents,
        );

        self::assertStringContainsString(
            'InternetRadio::Runtime internetRadio_',
            $contents['lib/OmniGeneratedAudio/src/omni/features/audio_feature_controller.hpp'],
        );

        self::assertStringContainsString(
            'internetRadio_.begin()',
            $contents['lib/OmniGeneratedAudio/src/omni/features/audio_feature_controller.cpp'],
        );

        self::assertStringContainsString(
            'OmniESP::Audio::updateAudioEngine()',
            $contents['lib/OmniGeneratedAudio/src/omni/features/audio_feature_controller.cpp'],
        );
    }

    public function testGeneratesControllerForMp3Player(): void
    {
        $contents = $this->generate([
            ['feature_code' => 'MP3_PLAYER'],
        ]);

        self::assertStringContainsString(
            'Mp3Player::Runtime mp3Player_',
            $contents['lib/OmniGeneratedAudio/src/omni/features/audio_feature_controller.hpp'],
        );

        self::assertStringContainsString(
            'Mp3Player::Runtime& mp3Player()',
            $contents['lib/OmniGeneratedAudio/src/omni/features/audio_feature_controller.hpp'],
        );

        self::assertStringContainsString(
            'mp3Player_.update()',
            $contents['lib/OmniGeneratedAudio/src/omni/features/audio_feature_controller.cpp'],
        );

        self::assertStringNotContainsString(
            'internetRadio_.begin()',
            $contents['lib/OmniGeneratedAudio/src/omni/features/audio_feature_controller.cpp'],
        );
    }

    public function testGeneratesControllerForBothAudioFeatures(): void
    {
        $contents = $this->generate([
            ['feature_code' => 'INTERNET_RADIO'],
            ['feature_code' => 'MP3_PLAYER'],
        ]);

        $source = $contents[
        'lib/OmniGeneratedAudio/src/omni/features/audio_feature_controller.cpp'
        ];

        self::assertStringContainsString('internetRadio_.begin()', $source);
        self::assertStringContainsString('internetRadio_.update()', $source);
        self::assertStringContainsString('mp3Player_.update()', $source);
        self::assertStringContainsString('internetRadio_.stop()', $source);
        self::assertStringContainsString('mp3Player_.stop()', $source);

        self::assertSame(
            1,
            substr_count($source, 'OmniESP::Audio::updateAudioEngine()'),
        );
    }

    public function testDoesNotGenerateControllerWithoutAudioFeatures(): void
    {
        self::assertSame(
            [],
            $this->generate([
                ['feature_code' => 'OTHER_FEATURE'],
            ]),
        );
    }

    public function testUsesConfiguredProjectName(): void
    {
        $contents = $this->generate(
            [['feature_code' => 'MP3_PLAYER']],
            ['project_name' => 'media_box'],
        );

        self::assertArrayHasKey(
            'lib/OmniGeneratedAudio/src/omni/features/audio_feature_controller.cpp',
            $contents,
        );
    }

    public function testRejectsUnsafeProjectName(): void
    {
        $this->expectException(DomainException::class);

        $this->generate(
            [['feature_code' => 'MP3_PLAYER']],
            ['project_name' => '../outside'],
        );
    }

    /**
     * @param list<array<string, mixed>> $features
     * @param array<string, scalar|null> $options
     *
     * @return array<string, string>
     */
    private function generate(
        array $features,
        array $options = [],
    ): array {
        $snapshot = new FirmwareGenerationSnapshot([
            'features' => $features,
        ]);

        $configuration = new FirmwareGenerationConfiguration(
            FirmwareTargetType::MCU,
            'esp32',
            'esp32',
            'platformio',
            'arduino',
            $options,
        );

        $result = [];

        foreach (
            $this->generator->generate($configuration, $snapshot)
            as $file
        ) {
            $result[$file->getPath()] = $file->getContent();
        }

        return $result;
    }
}
