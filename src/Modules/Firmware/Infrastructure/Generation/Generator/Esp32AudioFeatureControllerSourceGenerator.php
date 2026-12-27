<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Infrastructure\Generation\Generator;

use DomainException;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationConfiguration;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationSnapshot;
use App\Modules\Firmware\Domain\ValueObject\FirmwareSourceFile;

final readonly class Esp32AudioFeatureControllerSourceGenerator
{
    private const INTERNET_RADIO = 'INTERNET_RADIO';
    private const MP3_PLAYER = 'MP3_PLAYER';

    /**
     * @return iterable<FirmwareSourceFile>
     */
    public function generate(
        FirmwareGenerationConfiguration $configuration,
        FirmwareGenerationSnapshot $snapshot,
    ): iterable {
        $features = $snapshot->toArray()['features'] ?? [];

        if (!is_array($features) || !array_is_list($features)) {
            throw new DomainException(
                'The generation snapshot features must be a list.',
            );
        }

        $hasRadio = false;
        $hasMp3 = false;

        foreach ($features as $feature) {
            if (!is_array($feature)) {
                throw new DomainException(
                    'The generation snapshot contains an invalid feature entry.',
                );
            }

            $code = $feature['feature_code'] ?? null;

            if (!is_string($code) || trim($code) === '') {
                throw new DomainException(
                    'The generation snapshot contains a feature without a valid code.',
                );
            }

            $hasRadio = $hasRadio || $code === self::INTERNET_RADIO;
            $hasMp3 = $hasMp3 || $code === self::MP3_PLAYER;
        }

        if (!$hasRadio && !$hasMp3) {
            return;
        }

        $projectName = $configuration->options['project_name'] ?? 'omni_esp';

        if (
            !is_string($projectName)
            || preg_match('/^[A-Za-z0-9_-]{1,48}$/D', $projectName) !== 1
        ) {
            throw new DomainException(
                'The generated project name is invalid.',
            );
        }

        $includes = [];

        if ($hasRadio) {
            $includes[] = '#include <omni/features/internet_radio.hpp>';
        }

        if ($hasMp3) {
            $includes[] = '#include <omni/features/mp3_player.hpp>';
        }

        yield new FirmwareSourceFile(
            'lib/OmniGeneratedAudio/src/omni/features/audio_feature_controller.hpp',
            $this->buildHeader($includes, $hasRadio, $hasMp3),
        );

        yield new FirmwareSourceFile(
            'lib/OmniGeneratedAudio/src/omni/features/audio_feature_controller.cpp',
            $this->buildSource($hasRadio, $hasMp3),
        );
    }

    /**
     * @param list<string> $includes
     */
    private function buildHeader(array $includes, bool $hasRadio, bool $hasMp3,): string {

        $content = <<<'CPP'
        #pragma once

        #include <stddef.h>

        CPP;

        $content .= implode("\n", $includes) . "\n\n";

        $content .= <<<'CPP'
        namespace OmniESP {
        namespace Features {

        class AudioFeatureController final {
        public:
            bool begin();
            void update();
            void stop();
            bool isReady() const;

        CPP;

        if ($hasRadio) {
            $content .= <<<'CPP'
            bool playRadio();

        CPP;
        }

        if ($hasMp3) {
            $content .= <<<'CPP'
            bool playMp3(const char* path);
            bool playMp3(size_t index);

            Mp3Player::Runtime& mp3Player();

        CPP;
        }

        $content .= <<<'CPP'
        private:
            enum class PlaybackOwner : unsigned char {
                NONE,
                RADIO,
                MP3
            };

            PlaybackOwner playbackOwner_ = PlaybackOwner::NONE;

        CPP;

        if ($hasRadio) {
            $content .= "    InternetRadio::Runtime internetRadio_;\n";
        }

        if ($hasMp3) {
            $content .= "    Mp3Player::Runtime mp3Player_;\n";
        }

        $content .= <<<'CPP'
        };

        AudioFeatureController& audioFeatureController();

        } // namespace Features
        } // namespace OmniESP

        CPP;

        return $content;
    }

    private function buildSource(
        bool $hasRadio,
        bool $hasMp3,
    ): string {
        $content = <<<'CPP'
#include <omni/audio/audio_engine.hpp>
#include <omni/features/audio_feature_controller.hpp>

namespace OmniESP {
namespace Features {

bool AudioFeatureController::begin()
{
    playbackOwner_ = PlaybackOwner::NONE;

CPP;

        if ($hasRadio) {
            $content .= <<<'CPP'
    if (internetRadio_.begin()) {
        playbackOwner_ = PlaybackOwner::RADIO;
        return true;
    }

    return false;

CPP;
        } else {
            $content .= <<<'CPP'
    return true;

CPP;
        }

        $content .= <<<'CPP'
}

void AudioFeatureController::update()
{
    switch (playbackOwner_) {
CPP;

        if ($hasRadio) {
            $content .= <<<'CPP'
        case PlaybackOwner::RADIO:
            internetRadio_.update();
            break;

CPP;
        }

        if ($hasMp3) {
            $content .= <<<'CPP'
        case PlaybackOwner::MP3:
            mp3Player_.update();
            break;

CPP;
        }

        $content .= <<<'CPP'
        case PlaybackOwner::NONE:
        default:
            break;
    }

    // The shared audio engine must be serviced exactly once per loop.
    OmniESP::Audio::updateAudioEngine();
}

void AudioFeatureController::stop()
{
CPP;

        if ($hasRadio) {
            $content .= "    internetRadio_.stop();\n";
        }

        if ($hasMp3) {
            $content .= "    mp3Player_.stop();\n";
        }

        $content .= <<<'CPP'
    playbackOwner_ = PlaybackOwner::NONE;
}

bool AudioFeatureController::isReady() const
{
    switch (playbackOwner_) {
CPP;

        if ($hasRadio) {
            $content .= <<<'CPP'
        case PlaybackOwner::RADIO:
            return internetRadio_.isReady();

CPP;
        }

        if ($hasMp3) {
            $content .= <<<'CPP'
        case PlaybackOwner::MP3:
            return mp3Player_.isReady();

CPP;
        }

        $content .= <<<'CPP'
        case PlaybackOwner::NONE:
        default:
            return false;
    }
}

CPP;

        if ($hasRadio) {
            $content .= <<<'CPP'
bool AudioFeatureController::playRadio()
{
CPP;

            if ($hasMp3) {
                $content .= "    mp3Player_.stop();\n";
            }

            $content .= <<<'CPP'
    playbackOwner_ = PlaybackOwner::NONE;

    if (!internetRadio_.begin()) {
        return false;
    }

    playbackOwner_ = PlaybackOwner::RADIO;
    return true;
}

CPP;
        }

        if ($hasMp3) {
            $content .= <<<'CPP'
bool AudioFeatureController::playMp3(const char* path)
{
CPP;

            if ($hasRadio) {
                $content .= "    internetRadio_.stop();\n";
            }

            $content .= <<<'CPP'
    mp3Player_.stop();
    playbackOwner_ = PlaybackOwner::NONE;

    if (!mp3Player_.play(path)) {
        return false;
    }

    playbackOwner_ = PlaybackOwner::MP3;
    return true;
}

bool AudioFeatureController::playMp3(size_t index)
{
CPP;

            if ($hasRadio) {
                $content .= "    internetRadio_.stop();\n";
            }

            $content .= <<<'CPP'
    mp3Player_.stop();
    playbackOwner_ = PlaybackOwner::NONE;

    if (!mp3Player_.play(index)) {
        return false;
    }

    playbackOwner_ = PlaybackOwner::MP3;
    return true;
}

Mp3Player::Runtime& AudioFeatureController::mp3Player()
{
    return mp3Player_;
}

CPP;
        }

        $content .= <<<'CPP'
AudioFeatureController& audioFeatureController()
{
    static AudioFeatureController instance;
    return instance;
}

} // namespace Features
} // namespace OmniESP

CPP;

        return $content;
    }
}
