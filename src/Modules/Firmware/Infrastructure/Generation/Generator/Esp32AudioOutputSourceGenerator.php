<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Infrastructure\Generation\Generator;

use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationSnapshot;
use App\Modules\Firmware\Domain\ValueObject\FirmwareSourceFile;
use DomainException;

final readonly class Esp32AudioOutputSourceGenerator
{
    private const AUDIO_FEATURE_CODES = [
        'INTERNET_RADIO',
        'MP3_PLAYER',
    ];

    private const UART_PROTOCOL_RESOURCE_DIRECTORY = __DIR__ . '/Resources/audio';

    public function __construct(
        private Esp32AudioUartConfigurationResolver $resolver = new Esp32AudioUartConfigurationResolver(),
    ) {
    }

    /**
     * Determines whether the snapshot contains an audio feature.
     */
    public function supports(FirmwareGenerationSnapshot $snapshot): bool
    {
        $data = $snapshot->toArray();
        $features = $data['features'] ?? [];

        if (!is_array($features) || !array_is_list($features)) {
            throw new DomainException(
                'The generation snapshot features must be a list.',
            );
        }

        foreach ($features as $feature) {
            if (!is_array($feature)) {
                throw new DomainException(
                    'The generation snapshot contains an invalid feature.',
                );
            }

            if (
                in_array(
                    $feature['feature_code'] ?? null,
                    self::AUDIO_FEATURE_CODES,
                    true,
                )
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Returns true only for the master/source side of the active UART link.
     */
    public function isMasterSender(
        FirmwareGenerationSnapshot $snapshot,
    ): bool {
        if (!$this->supports($snapshot)) {
            return false;
        }

        $configuration = $this->resolver->resolve($snapshot);

        return ($configuration['role'] ?? null) === 'source'
            && ($configuration['transport_mode'] ?? null) === 'UART_TX_COMMANDS';
    }

    /**
     * Generates the shared audio transport and custom UART protocol files.
     *
     * The UARTAudioProtocol implementation is bundled from the original
     * MEDIA_BOX custom library. It is not downloaded from an external
     * package repository.
     *
     * @return iterable<FirmwareSourceFile>
     *
     * @throws DomainException When a required custom library resource is unavailable.
     */
    public function generate(
        FirmwareGenerationSnapshot $snapshot,
    ): iterable {
        if (!$this->isMasterSender($snapshot)) {
            return [];
        }

        yield new FirmwareSourceFile(
            'lib/OmniAudioTransport/src/omni/audio/audio_transport.hpp',
            $this->buildHeader(),
        );

        yield new FirmwareSourceFile(
            'lib/OmniAudioTransport/src/audio_transport.cpp',
            $this->buildSource(),
        );

        yield new FirmwareSourceFile(
            'lib/OmniAudioTransport/src/audio/comunications/UARTAudioProtocol.h',
            $this->readProtocolResource('UARTAudioProtocol.h'),
        );

        yield new FirmwareSourceFile(
            'lib/OmniAudioTransport/src/audio/comunications/UARTAudioProtocol.cpp',
            $this->readProtocolResource('UARTAudioProtocol.cpp'),
        );
    }

    /**
     * Reads an original custom UART protocol source file.
     *
     * @throws DomainException When the resource is missing, unreadable or empty.
     */
    private function readProtocolResource(string $filename): string
    {
        if (
            !in_array(
                $filename,
                [
                    'UARTAudioProtocol.h',
                    'UARTAudioProtocol.cpp',
                ],
                true,
            )
        ) {
            throw new DomainException(
                'The requested UART protocol resource is not allowed.',
            );
        }

        $path = self::UART_PROTOCOL_RESOURCE_DIRECTORY
            . DIRECTORY_SEPARATOR
            . $filename;

        if (!is_file($path) || !is_readable($path)) {
            throw new DomainException(
                sprintf(
                    'The custom UART protocol resource "%s" is missing or unreadable.',
                    $filename,
                ),
            );
        }

        $content = file_get_contents($path);

        if (!is_string($content) || trim($content) === '') {
            throw new DomainException(
                sprintf(
                    'The custom UART protocol resource "%s" is empty or could not be read.',
                    $filename,
                ),
            );
        }

        return $content;
    }

    private function buildHeader(): string
    {
        return <<<'CPP'
#pragma once

#include <cstdint>

namespace OmniESP {
namespace Audio {

bool beginAudioTransport();

void setAudioTransportVolume(std::uint8_t percent);

std::uint8_t getAudioTransportVolume();

std::uint32_t getAudioTransportDroppedSamples();

}
}

CPP;
    }

    private function buildSource(): string
    {
        return <<<'CPP'
#include <Arduino.h>
#include <Audio.h>
#include <audio/comunications/UARTAudioProtocol.h>

#include <omni/audio/audio_transport.hpp>
#include <omni/communication/audio_uart_config.hpp>

namespace {

UARTAudioProtocol audioTransport;

volatile bool audioTransportReady = false;

volatile std::uint8_t audioVolumePercent = 10;

volatile std::int32_t audioVolumeQ15 = 3276;

volatile std::uint32_t audioDroppedSamples = 0;

void updateAudioGain(std::uint8_t percent)
{
    if (percent > 100U) {
        percent = 100U;
    }

    audioVolumePercent = percent;

    audioVolumeQ15 =
        (static_cast<std::int32_t>(percent) * 32768) / 100;
}

} // namespace

namespace OmniESP {
namespace Audio {

bool beginAudioTransport()
{
    if (audioTransportReady) {
        return true;
    }

    audioTransport.setUseType(
        omni::communication::AUDIO_UART_TRANSPORT_MODE
    );

    const bool started = audioTransport.begin(
        omni::communication::AUDIO_UART_BAUD_RATE,
        static_cast<std::int8_t>(
            omni::communication::AUDIO_UART_TX_PIN
        ),
        static_cast<std::int8_t>(
            omni::communication::AUDIO_UART_RX_PIN
        )
    );

    audioTransportReady = started;

    return started;
}

void setAudioTransportVolume(std::uint8_t percent)
{
    updateAudioGain(percent);
}

std::uint8_t getAudioTransportVolume()
{
    return audioVolumePercent;
}

std::uint32_t getAudioTransportDroppedSamples()
{
    return audioDroppedSamples;
}

} // namespace Audio
} // namespace OmniESP

/**
 * Shared ESP32-audioI2S callback.
 *
 * len is the number of samples per channel.
 * The transport therefore receives len * 2 samples for stereo PCM.
 *
 * The original buffer is never modified, preserving local I2S playback.
 * UART transmission volume is applied to a separate temporary buffer.
 */
void audio_process_extern(
    int16_t* buff,
    uint16_t len,
    bool* continueI2S
)
{
    if (continueI2S == nullptr) {
        return;
    }

    // Always preserve local I2S playback.
    *continueI2S = true;

    if (buff == nullptr || len == 0U || !audioTransportReady) {
        return;
    }

    constexpr std::size_t TRANSPORT_CHUNK_SIZE = 256U;

    // Fixed-size stack buffer: no dynamic allocation in the audio callback.
    std::int16_t transportBuffer[TRANSPORT_CHUNK_SIZE];

    const std::int32_t gain = audioVolumeQ15;

    const std::uint32_t sampleCount =
        static_cast<std::uint32_t>(len) * 2U;

    std::uint32_t offset = 0U;

    while (offset < sampleCount) {
        const std::uint32_t remaining = sampleCount - offset;

        const std::size_t chunkSamples =
            remaining > TRANSPORT_CHUNK_SIZE
                ? TRANSPORT_CHUNK_SIZE
                : static_cast<std::size_t>(remaining);

        // Copy and apply transport gain without modifying the I2S buffer.
        for (std::size_t i = 0; i < chunkSamples; ++i) {
            std::int32_t sample =
                (
                    static_cast<std::int32_t>(buff[offset + i])
                    * gain
                ) >> 15;

            // Prevent signed 16-bit overflow.
            if (sample > 32767) {
                sample = 32767;
            } else if (sample < -32768) {
                sample = -32768;
            }

            transportBuffer[i] =
                static_cast<std::int16_t>(sample);
        }

        // Send only the copied samples to the Bluetooth receiver.
        const std::size_t acceptedSamples =
            audioTransport.sendAudio(
                transportBuffer,
                chunkSamples
            );

        if (acceptedSamples < chunkSamples) {
            audioDroppedSamples += static_cast<std::uint32_t>(
                chunkSamples - acceptedSamples
            );
        }

        offset += static_cast<std::uint32_t>(chunkSamples);
    }
}

CPP;
    }
}
