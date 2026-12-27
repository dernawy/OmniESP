<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Infrastructure\Generation\Generator;

use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationSnapshot;
use App\Modules\Firmware\Domain\ValueObject\FirmwareSourceFile;
use DomainException;
use JsonException;

final readonly class Esp32AudioUartConfigurationHeaderGenerator
{
    public function __construct(private Esp32AudioUartConfigurationResolver $resolver = new Esp32AudioUartConfigurationResolver(),) {
    }

    /**
     * Generates the audio-specific UART configuration header.
     *
     * @throws DomainException When the active audio UART connection is invalid.
     * @throws JsonException When a C++ string cannot be encoded.
     */
    public function generate(FirmwareGenerationSnapshot $snapshot,): FirmwareSourceFile {

        $configuration = $this->resolver->resolve($snapshot);

        $connectionId = $this->encodeCppString($configuration['connection_id'],);

        $remoteDeviceId = $this->encodeCppString($configuration['remote_device_id'],);

        $transportMode = $this->encodeCppString($configuration['transport_mode'],);

        $role = $this->encodeCppString($configuration['role'],);

        $source = sprintf(
            <<<'CPP'
            #pragma once

            #include <stdint.h>

            namespace omni {
            namespace communication {

            static constexpr uint8_t AUDIO_UART_PORT = 2;

            static constexpr int AUDIO_UART_TX_PIN = %d;
            static constexpr int AUDIO_UART_RX_PIN = %d;

            static constexpr uint32_t AUDIO_UART_BAUD_RATE = %dUL;

            static constexpr uint8_t AUDIO_UART_DATA_BITS = 8;
            static constexpr uint8_t AUDIO_UART_STOP_BITS = 1;

            static constexpr const char* AUDIO_UART_PARITY = "none";

            static constexpr const char* AUDIO_UART_CONNECTION_ID = %s;
            static constexpr const char* AUDIO_UART_REMOTE_DEVICE_ID = %s;

            static constexpr const char* AUDIO_UART_ROLE = %s;
            static constexpr const char* AUDIO_UART_TRANSPORT_MODE = %s;

            } // namespace communication
            } // namespace omni

            CPP,
            $configuration['tx_gpio'], $configuration['rx_gpio'], $configuration['baud_rate'], $connectionId, $remoteDeviceId, $role, $transportMode,);

        return new FirmwareSourceFile('include/omni/communication/audio_uart_config.hpp', $source,);
    }

    /**
     * Encodes a PHP string as a valid C++ string literal.
     *
     * @throws JsonException When encoding fails.
     */
    private function encodeCppString(string $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,);
    }
}
