<?php


declare(strict_types=1);

namespace App\Modules\Firmware\Infrastructure\Generation\Generator;

use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationConfiguration;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationSnapshot;
use App\Modules\Firmware\Domain\ValueObject\FirmwareSourceFile;
use DomainException;

final readonly class Esp32FeatureRuntimeSourceGenerator
{
    private const AUDIO_FEATURE_CODES = [
        'INTERNET_RADIO',
        'MP3_PLAYER',
    ];

    /**
     * @return iterable<FirmwareSourceFile>
     */
    public function generate(FirmwareGenerationConfiguration $configuration, FirmwareGenerationSnapshot      $snapshot,): iterable
    {
        if (!$this->hasAudioFeature($snapshot)) {
            return [];
        }

        $projectName = $this->resolveProjectName($configuration);

        yield new FirmwareSourceFile('include/omni/features/feature_runtime.hpp', $this->buildRuntimeHeader(),);

        yield new FirmwareSourceFile('lib/OmniGeneratedAudio/src/omni/audio/audio_engine.hpp', $this->buildAudioEngineHeader(),);

        yield new FirmwareSourceFile('lib/OmniGeneratedAudio/src/omni/audio/audio_engine.cpp', $this->buildAudioEngineSource(),);
    }

    private function hasAudioFeature(FirmwareGenerationSnapshot $snapshot,): bool
    {
        $data = $snapshot->toArray();
        $features = $data['features'] ?? [];

        if (!is_array($features) || !array_is_list($features)) {
            throw new DomainException('The generation snapshot features must be a list.',);
        }

        foreach ($features as $feature) {

            if (!is_array($feature)) {
                throw new DomainException('The generation snapshot contains an invalid feature.',);
            }

            $featureCode = $feature['feature_code'] ?? null;

            if (!is_string($featureCode)) {
                throw new DomainException('The generation snapshot contains a feature without a valid code.',);
            }

            if (in_array($featureCode, self::AUDIO_FEATURE_CODES, true)) {
                return true;
            }
        }

        return false;
    }

    private function resolveProjectName(FirmwareGenerationConfiguration $configuration,): string
    {
        $projectName = $configuration->options['project_name'] ?? 'omni_esp';

        if (!is_string($projectName) || preg_match('/^[a-zA-Z0-9_-]{1,48}$/D', $projectName) !== 1) {
            throw new DomainException('The firmware project name is invalid for the generated library path.',);
        }

        return strtolower($projectName);
    }

    private function buildRuntimeHeader(): string
    {
        return <<<'CPP'
        #pragma once

        namespace OmniESP {
        namespace Features {

        /**
         * Common lifecycle contract for generated firmware features.
         *
         * Feature implementations must not create their own audio engine.
         * Audio playback is provided by the shared OmniESP audio engine.
         */
        class FeatureRuntime
        {
        public:
            virtual ~FeatureRuntime() = default;

            virtual bool begin() = 0;

            virtual void update() = 0;

            virtual void stop() = 0;

            virtual bool isReady() const = 0;
        };

        } // namespace Features
        } // namespace OmniESP

        CPP;
    }

    private function buildAudioEngineHeader(): string
    {
        return <<<'CPP'
        #pragma once

        #include <Audio.h>

        namespace OmniESP {
        namespace Audio {

        /**
         * Returns the single shared ESP32-audioI2S instance.
         *
         * Internet Radio and MP3 must use this same instance.
         */
        ::Audio& audioEngine();

        /**
         * Services the shared audio decoder.
         *
         * Call exactly once per firmware loop iteration.
         */
        void updateAudioEngine();

        } // namespace Audio
        } // namespace OmniESP

        CPP;
    }

    private function buildAudioEngineSource(): string
    {
        return <<<'CPP'
        #include <omni/audio/audio_engine.hpp>

        namespace OmniESP {
        namespace Audio {

        ::Audio& audioEngine()
        {
            static ::Audio instance;

            return instance;
        }

        void updateAudioEngine()
        {
            audioEngine().loop();
        }

        } // namespace Audio
        } // namespace OmniESP

        CPP;
    }
}
