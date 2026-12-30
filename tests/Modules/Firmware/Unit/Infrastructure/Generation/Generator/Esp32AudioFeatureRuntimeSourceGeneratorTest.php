<?php

declare(strict_types=1);

namespace App\Tests\Modules\Firmware\Unit\Infrastructure\Generation\Generator;

use App\Modules\Firmware\Domain\Enum\FirmwareTargetType;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationConfiguration;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationSnapshot;
use App\Modules\Firmware\Domain\ValueObject\FirmwareSourceFile;
use App\Modules\Firmware\Infrastructure\Generation\Generator\Esp32AudioFeatureRuntimeSourceGenerator;
use DomainException;
use PHPUnit\Framework\TestCase;

final class Esp32AudioFeatureRuntimeSourceGeneratorTest extends TestCase
{
    private Esp32AudioFeatureRuntimeSourceGenerator $generator;

    protected function setUp(): void
    {
        $this->generator = new Esp32AudioFeatureRuntimeSourceGenerator();
    }

    private function configuration(
        array $options = [],
        FirmwareTargetType $targetType = FirmwareTargetType::MCU,
        string $platform = 'esp32',
        string $target = 'esp32',
        string $toolchain = 'platformio',
        string $framework = 'arduino',
    ): FirmwareGenerationConfiguration {
        return new FirmwareGenerationConfiguration(
            $targetType,
            $platform,
            $target,
            $toolchain,
            $framework,
            $options,
        );
    }

    private function snapshot(array $features): FirmwareGenerationSnapshot
    {
        return new FirmwareGenerationSnapshot([
            'project_id' => 'project-test',
            'device_id' => 'device-test',
            'features' => $features,
        ]);
    }

    private function generateFiles(
        array $features,
        array $options = [],
    ): array {
        return iterator_to_array(
            $this->generator->generate(
                $this->configuration($options),
                $this->snapshot($features),
            ),
            false,
        );
    }

    private function findFile(array $files, string $path): FirmwareSourceFile
    {
        foreach ($files as $file) {
            if ($file instanceof FirmwareSourceFile && $file->getPath() === $path) {
                return $file;
            }
        }

        self::fail(sprintf('Generated file "%s" was not found.', $path));
    }

    public function testItGeneratesNoFilesWhenNoAudioFeatureIsSelected(): void
    {
        self::assertSame([], $this->generateFiles([
            ['feature_code' => 'DISPLAY'],
        ]));
    }

    public function testItGeneratesInternetRadioRuntime(): void
    {
        $files = $this->generateFiles([
            ['feature_code' => 'INTERNET_RADIO'],
        ]);

        self::assertCount(2, $files);

        $source = $this->findFile(
            $files,
            'lib/OmniGeneratedAudio/src/omni/features/internet_radio.cpp',
        )->getContent();

        self::assertStringContainsString(
            'OmniESP::Features::InternetRadio::STREAM_URL',
            $source,
        );

        self::assertStringContainsString(
            'started_ && OmniESP::Audio::audioEngine().isRunning()',
            $source,
        );
    }

    public function testItGeneratesMp3RuntimeWithFileBrowsingAndPlayback(): void
    {
        $files = $this->generateFiles([
            ['feature_code' => 'MP3_PLAYER'],
        ]);

        self::assertCount(2, $files);

        $header = $this->findFile(
            $files,
            'lib/OmniGeneratedAudio/src/omni/features/mp3_player.hpp',
        )->getContent();

        $source = $this->findFile(
            $files,
            'lib/OmniGeneratedAudio/src/omni/features/mp3_player.cpp',
        )->getContent();

        foreach ([
                     'refreshFileList()',
                     'fileCount() const',
                     'filePath(std::size_t index) const',
                     'fileName(std::size_t index) const',
                     'play(std::size_t index)',
                     'next()',
                     'previous()',
                     'currentIndex() const',
                     'pauseResume()',
                 ] as $method) {
            self::assertStringContainsString($method, $header);
        }

        self::assertStringContainsString(
            'Mp3Config::API_LIST_ENDPOINT',
            $source,
        );

        self::assertStringContainsString(
            'Mp3Config::API_OPEN_ENDPOINT',
            $source,
        );

        self::assertStringContainsString(
            'Mp3Config::API_CLOSE_ENDPOINT',
            $source,
        );

        self::assertStringContainsString(
            'parseFilesArray(response, refreshedFiles)',
            $source,
        );

        self::assertStringContainsString(
            'encodeQueryValue(normalizedPath)',
            $source,
        );

        self::assertStringContainsString(
            'normalized.length() <= root.length()',
            $source,
        );
    }

    public function testItGeneratesMp3RuntimeWithSafePathValidation(): void
    {
        $files = $this->generateFiles([
            ['feature_code' => 'MP3_PLAYER'],
        ]);

        $source = $this->findFile(
            $files,
            'lib/OmniGeneratedAudio/src/omni/features/mp3_player.cpp',
        )->getContent();

        self::assertStringContainsString(
            'requested.indexOf(\'\\\\\') >= 0',
            $source,
        );

        self::assertStringContainsString(
            'segment == ".."',
            $source,
        );

        self::assertStringContainsString(
            'normalized.startsWith(root)',
            $source,
        );
    }

    public function testItGeneratesMp3RuntimeWithBoundedFileList(): void
    {
        $files = $this->generateFiles([
            ['feature_code' => 'MP3_PLAYER'],
        ]);

        $source = $this->findFile(
            $files,
            'lib/OmniGeneratedAudio/src/omni/features/mp3_player.cpp',
        )->getContent();

        self::assertStringContainsString(
            'result.size() > 1000',
            $source,
        );

        self::assertStringContainsString(
            'files_.swap(refreshedFiles)',
            $source,
        );
    }

    public function testItGeneratesBothAudioRuntimes(): void
    {
        $files = $this->generateFiles([
            ['feature_code' => 'INTERNET_RADIO'],
            ['feature_code' => 'MP3_PLAYER'],
        ]);

        self::assertCount(4, $files);

        $paths = array_map(
            static fn (FirmwareSourceFile $file): string => $file->getPath(),
            $files,
        );

        self::assertContains(
            'lib/OmniGeneratedAudio/src/omni/features/internet_radio.hpp',
            $paths,
        );

        self::assertContains(
            'lib/OmniGeneratedAudio/src/omni/features/mp3_player.hpp',
            $paths,
        );
    }


    public function testItGeneratesInternetRadioRecoveryWithConnectionBackoff(): void
    {
        $files = $this->generateFiles([
            ['feature_code' => 'INTERNET_RADIO'],
        ]);

        $source = $this->findFile(
            $files,
            'lib/OmniGeneratedAudio/src/omni/features/internet_radio.cpp',
        )->getContent();

        self::assertStringContainsString('WiFi.status() != WL_CONNECTED', $source);
        self::assertStringContainsString('lastConnectAttemptMs_ = millis()', $source);
        self::assertStringContainsString('now - lastConnectAttemptMs_ < 5000UL', $source);
        self::assertStringContainsString('audioEngine().connecttohost(', $source);
        self::assertStringContainsString('audioEngine().stopSong()', $source);
    }

    public function testItGeneratesMp3ServerAndWifiRecovery(): void
    {
        $files = $this->generateFiles([
            ['feature_code' => 'MP3_PLAYER'],
        ]);

        $header = $this->findFile(
            $files,
            'lib/OmniGeneratedAudio/src/omni/features/mp3_player.hpp',
        )->getContent();

        $source = $this->findFile(
            $files,
            'lib/OmniGeneratedAudio/src/omni/features/mp3_player.cpp',
        )->getContent();

        self::assertStringContainsString('bool serverAvailable_ = false;', $header);
        self::assertStringContainsString('bool recoveryPending_ = false;', $header);
        self::assertStringContainsString('unsigned long lastRecoveryAttemptMs_ = 0;', $header);
        self::assertStringContainsString('serverStatusReady(const String& response) const', $header);
        self::assertStringContainsString('handleConnectionLoss()', $header);
        self::assertStringContainsString('Mp3Config::API_STATUS_ENDPOINT', $source);
        self::assertStringContainsString('readJsonBoolean(response, "connected", connected)', $source);
        self::assertStringContainsString('readJsonBoolean(response, "present", cardPresent)', $source);
        self::assertStringContainsString('void Runtime::handleConnectionLoss()', $source);
        self::assertStringContainsString('sessionOpen_ = false;', $source);
        self::assertStringContainsString('serverAvailable_ = false;', $source);
        self::assertStringContainsString('if (WiFi.status() != WL_CONNECTED)', $source);
        self::assertStringContainsString('playing_ && !OmniESP::Audio::audioEngine().isRunning()', $source);
        self::assertStringContainsString('Retry server discovery only while playback is stopped', $source);
        self::assertStringContainsString('now - lastRecoveryAttemptMs_ >= 5000UL', $source);
        self::assertStringContainsString('if (refreshFileList())', $source);
        self::assertStringContainsString('recoveryPending_ = false;', $source);
    }

    public function testItUsesTheConfiguredProjectName(): void
    {
        $files = $this->generateFiles(
            [['feature_code' => 'MP3_PLAYER']],
            ['project_name' => 'media_box'],
        );

        self::assertContains(
            'lib/OmniGeneratedAudio/src/omni/features/mp3_player.cpp',
            array_map(
                static fn (FirmwareSourceFile $file): string => $file->getPath(),
                $files,
            ),
        );
    }

    public function testItRejectsAnUnsafeProjectName(): void
    {
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage(
            'The generated project name is invalid.',
        );

        $this->generateFiles(
            [['feature_code' => 'MP3_PLAYER']],
            ['project_name' => '../outside'],
        );
    }

    public function testItRejectsAnUnsupportedTarget(): void
    {
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage(
            'Audio feature runtime generation currently supports ESP32 Arduino with PlatformIO only.',
        );

        iterator_to_array(
            $this->generator->generate(
                new FirmwareGenerationConfiguration(
                    FirmwareTargetType::MCU,
                    'stm32',     // platformCode
                    'stm32',     // targetCode
                    'platformio',
                    'arduino',
                    [],
                ),
                $this->snapshot([
                    ['feature_code' => 'MP3_PLAYER'],
                ]),
            ),
            false,
        );
    }

    public function testItRejectsInvalidFeatureList(): void
    {
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage(
            'The generation snapshot features must be a list.',
        );

        iterator_to_array(
            $this->generator->generate(
                $this->configuration(),
                $this->snapshot([
                    'invalid-key' => ['feature_code' => 'MP3_PLAYER'],
                ]),
            ),
            false,
        );
    }
}
