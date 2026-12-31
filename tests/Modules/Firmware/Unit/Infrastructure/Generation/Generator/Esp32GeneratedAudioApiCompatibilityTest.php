<?php

declare(strict_types=1);

namespace App\Tests\Modules\Firmware\Unit\Infrastructure\Generation\Generator;

use App\Modules\Firmware\Domain\Enum\FirmwareTargetType;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationConfiguration;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationSnapshot;
use App\Modules\Firmware\Domain\ValueObject\FirmwarePartitionTableConfiguration;
use App\Modules\Firmware\Domain\ValueObject\FirmwareSourceFile;
use App\Modules\Firmware\Infrastructure\Generation\Generator\Esp32AudioFeatureControllerSourceGenerator;
use App\Modules\Firmware\Infrastructure\Generation\Generator\Esp32AudioFeatureRuntimeSourceGenerator;
use App\Modules\Firmware\Infrastructure\Generation\Generator\Esp32AudioOutputSourceGenerator;
use App\Modules\Firmware\Infrastructure\Generation\Generator\Esp32ArduinoSourceGenerator;
use App\Modules\Firmware\Infrastructure\Generation\Generator\Esp32FeatureRuntimeSourceGenerator;
use PHPUnit\Framework\TestCase;

final class Esp32GeneratedAudioApiCompatibilityTest extends TestCase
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

    private function configuration(): FirmwareGenerationConfiguration
    {
        return new FirmwareGenerationConfiguration(
            FirmwareTargetType::MCU,
            'esp32',
            'esp32',
            'platformio',
            'arduino',
            [
                'project_name' => 'omni_esp',
                'platform_version' => '7.1.2',
                'flash_capacity_mb' => 16,
                'maximum_application_partition_bytes' => 6291456,
                'flash_mode' => 'dio',
                'flash_frequency' => '40000000L',
                'monitor_speed' => 115200,
            ],
            FirmwarePartitionTableConfiguration::customCsv(
                self::PARTITION_CSV,
            ),
        );
    }

    /**
     * @param list<string> $featureCodes
     */
    private function snapshot(array $featureCodes): FirmwareGenerationSnapshot
    {
        $features = [];

        foreach ($featureCodes as $featureCode) {
            $features[] = [
                'feature_code' => $featureCode,
                'parameters' => [],
            ];
        }

        return new FirmwareGenerationSnapshot([
            'project_id' => '11111111-1111-4111-8111-111111111111',
            'device_id' => '22222222-2222-4222-8222-222222222222',
            'features' => $features,
            'communications' => [[
                'connection_id' => '33333333-3333-4333-8333-333333333333',
                'remote_device_id' => '44444444-4444-4444-8444-444444444444',
                'role' => 'source',
                'protocol' => 'UART',
                'communication_mode' => 'full_duplex',
                'tx_pin' => 'GPIO14',
                'rx_pin' => 'GPIO13',
                'baud_rate' => 2_000_000,
                'data_bits' => 8,
                'parity' => 'none',
                'stop_bits' => 1,
            ]],
            'libraries' => [
                $this->selectedAudioLibrary(),
            ],
        ]);
    }

    /**
     * @param iterable<FirmwareSourceFile> $files
     * @return array<string, string>
     */
    private function indexFiles(iterable $files): array
    {
        $indexed = [];

        foreach ($files as $file) {
            $indexed[$file->getPath()] = $file->getContent();
        }

        return $indexed;
    }

    private function normalizeLineEndings(string $content): string
    {
        return str_replace(["\r\n", "\r"], "\n", $content);
    }

    public function testAudioTransportMatchesTheMediaBoxUartAndAudioCallbackApi(): void
    {
        $files = $this->indexFiles(
            (new Esp32AudioOutputSourceGenerator())->generate(
                $this->snapshot(['INTERNET_RADIO']),
            ),
        );

        $source = $this->normalizeLineEndings(
            $files['lib/OmniAudioTransport/src/audio_transport.cpp'],
        );

        self::assertStringContainsString(
            <<<'CPP'
            void audio_process_extern(
                int16_t* buff,
                uint16_t len,
                bool* continueI2S
            CPP,
            $source,
        );

        self::assertStringContainsString('audioTransport.setUseType(', $source);
        self::assertStringContainsString('audioTransport.begin(', $source);
        self::assertStringContainsString(
            'audioTransport.sendAudio(',
            $source,
        );

        self::assertStringContainsString('transportBuffer,', $source);
        self::assertStringContainsString('chunkSamples', $source);

        self::assertStringNotContainsString(
            'audioTransport.sendAudio(buff, sampleCount)',
            $source,
        );

        self::assertStringNotContainsString('buff[i] =', $source);
        self::assertStringContainsString('*continueI2S = true;', $source);
        self::assertStringContainsString(
            'static_cast<std::uint32_t>(len) * 2U',
            $source,
        );
    }

    public function testAudioRuntimesUseTheEsp32AudioI2sMethods(): void
    {
        $files = $this->indexFiles(
            (new Esp32AudioFeatureRuntimeSourceGenerator())->generate(
                $this->configuration(),
                $this->snapshot(['INTERNET_RADIO', 'MP3_PLAYER']),
            ),
        );

        $radioSource = $files['lib/OmniGeneratedAudio/src/omni/features/internet_radio.cpp'];
        $mp3Source = $files['lib/OmniGeneratedAudio/src/omni/features/mp3_player.cpp'];

        foreach (['connecttohost(', 'stopSong()', 'isRunning()'] as $method) {
            self::assertStringContainsString($method, $radioSource);
        }

        foreach (['connecttohost(', 'stopSong()', 'isRunning()', 'pauseResume()'] as $method) {
            self::assertStringContainsString($method, $mp3Source);
        }
    }

    public function testMp3RuntimeUsesTheSdServerMusicNetworkEndpointContract(): void
    {
        $files = $this->indexFiles(
            (new Esp32AudioFeatureRuntimeSourceGenerator())->generate(
                $this->configuration(),
                $this->snapshot(['MP3_PLAYER']),
            ),
        );

        $source = $files['lib/OmniGeneratedAudio/src/omni/features/mp3_player.cpp'];

        self::assertStringNotContainsString('isEmpty()', $source);
        self::assertStringContainsString('requested.length() == 0', $source);

        foreach ([
             'API_STATUS_ENDPOINT',
             'API_OPEN_ENDPOINT',
             'API_CLOSE_ENDPOINT',
             'API_LIST_ENDPOINT',
             'API_FILE_ENDPOINT',
             '"connected"',
             '"present"',
             '"?song="',
         ] as $contract) {
            self::assertStringContainsString($contract, $source);
        }

        // The quotes around "files" are escaped in the generated C++ source.
        $filesKeyExpression = <<<'CPP'
        json.indexOf("\"files\"")
        CPP;

        self::assertStringContainsString($filesKeyExpression, $source);
    }

    /**
     * @throws \JsonException
     */
    public function testGeneratedProjectServicesTheSharedAudioEngineOnlyThroughTheController(): void
    {
        $snapshot = $this->snapshot(['INTERNET_RADIO', 'MP3_PLAYER']);
        $configuration = $this->configuration();

        $baseFiles = $this->indexFiles(
            (new Esp32ArduinoSourceGenerator())->generate($configuration, $snapshot),
        );

        $runtimeFiles = $this->indexFiles(
            (new Esp32FeatureRuntimeSourceGenerator())->generate($configuration, $snapshot),
        );

        $controllerFiles = $this->indexFiles(
            (new Esp32AudioFeatureControllerSourceGenerator())->generate(
                $configuration,
                $snapshot,
            ),
        );

        $main = $baseFiles['src/main.cpp'];
        $engine = $runtimeFiles['lib/OmniGeneratedAudio/src/omni/audio/audio_engine.cpp'];
        $controller = $controllerFiles[
        'lib/OmniGeneratedAudio/src/omni/features/audio_feature_controller.cpp'
        ];

        self::assertStringContainsString(
            'OmniESP::Features::audioFeatureController().update();',
            $main,
        );

        self::assertStringNotContainsString('updateAudioEngine()', $main);

        self::assertSame(
            1,
            substr_count($controller, 'OmniESP::Audio::updateAudioEngine()'),
        );

        self::assertSame(
            1,
            substr_count($engine, 'static ::Audio instance;'),
        );

        self::assertStringContainsString('audioEngine().loop();', $engine);
    }

    /**
     * @return array<string, mixed>
     */
    private function selectedAudioLibrary(): array
    {
        $header = '#pragma once' . "\n";
        $implementation = '#include "Audio.h"' . "\n";

        return [
            'library_id' => '11111111-1111-4111-8111-111111111111',
            'library_name' => 'ESP32-audioI2S',
            'version_id' => '22222222-2222-4222-8222-222222222222',
            'version' => '2.3.0',
            'archive_storage_key' => '11111111-1111-4111-8111-111111111111/22222222-2222-4222-8222-222222222222/archive.zip',
            'archive_sha256' => hash('sha256', 'test-audio-library-archive'),
            'files' => [
                [
                    'path' => 'ESP32-audioI2S/src/Audio.h',
                    'size' => strlen($header),
                    'sha256' => hash('sha256', $header),
                ],
                [
                    'path' => 'ESP32-audioI2S/src/Audio.cpp',
                    'size' => strlen($implementation),
                    'sha256' => hash('sha256', $implementation),
                ],
            ],
        ];
    }
}
