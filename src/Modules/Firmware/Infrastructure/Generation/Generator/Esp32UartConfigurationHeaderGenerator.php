<?php


declare(strict_types=1);

namespace App\Modules\Firmware\Infrastructure\Generation\Generator;

use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationSnapshot;
use App\Modules\Firmware\Domain\ValueObject\FirmwareSourceFile;
use DomainException;
use JsonException;

final readonly class Esp32UartConfigurationHeaderGenerator
{
    /**
     * Generates the ESP32 UART configuration header.
     *
     * @throws DomainException When communication configuration is invalid.
     * @throws JsonException When a C++ string cannot be encoded.
     */
    public function generate(FirmwareGenerationSnapshot $snapshot,): FirmwareSourceFile {
        $snapshotData = $snapshot->toArray();
        $communications = $snapshotData['communications'] ?? [];

        if (!is_array($communications) || !array_is_list($communications)) {
            throw new DomainException('The generation snapshot communications must be a list.',);
        }

        $entries = [];

        foreach ($communications as $communication) {
            if (!is_array($communication)) {
                throw new DomainException('The generation snapshot contains an invalid communication entry.',);
            }

            $entries[] = $this->buildEntry($communication);
        }

        $connectionCount = count($entries);

        if ($entries === []) {
            // C++ does not support zero-length arrays in standard C++11.
            $entries[] = '    {nullptr, nullptr, nullptr, nullptr, nullptr, nullptr, nullptr, nullptr, 0UL, 0, 0},';
        }

        $source = <<<'CPP'
            #pragma once

            #include <stddef.h>
            #include <stdint.h>

            namespace omni {
            namespace communication {

            /**
             * Describes one UART connection configured for this device.
             */
            struct UartConnectionConfig {
                const char* connectionId;
                const char* remoteDeviceId;
                const char* role;
                const char* protocol;
                const char* communicationMode;
                const char* parity;
                const char* txPin;
                const char* rxPin;
                uint32_t baudRate;
                uint8_t dataBits;
                uint8_t stopBits;
            };

            CPP;

        $source .= sprintf("static const size_t UART_CONNECTION_COUNT = %d;\n\n", $connectionCount,);

        $source .= "static const UartConnectionConfig UART_CONNECTIONS[] = {\n";
        $source .= implode("\n", $entries) . "\n";
        $source .= "};\n\n";
        $source .= "} // namespace communication\n";
        $source .= "} // namespace omni\n";

        return new FirmwareSourceFile('include/omni/communication/uart_config.hpp', $source,);
    }

    /**
     * Builds one validated C++ configuration entry.
     *
     * @param array<string, mixed> $communication
     *
     * @throws DomainException When a field is invalid.
     * @throws JsonException When string encoding fails.
     */
    private function buildEntry(array $communication): string
    {
        $stringFields = [
            'connection_id',
            'remote_device_id',
            'role',
            'protocol',
            'communication_mode',
            'parity',
            'tx_pin',
            'rx_pin',
        ];

        $values = [];

        foreach ($stringFields as $field) {
            $value = $communication[$field] ?? null;

            if (!is_string($value) || trim($value) === '' || preg_match('/[\x00-\x1F\x7F]/', $value) === 1) {
                throw new DomainException(sprintf('The communication snapshot field "%s" is invalid.', $field,));
            }

            $values[$field] = $this->encodeCppString($value);
        }

        if (!in_array($communication['role'], ['source', 'target'], true)) {
            throw new DomainException('The UART communication role is invalid.',);
        }

        if (strtolower($communication['protocol']) !== 'uart') {
            throw new DomainException('The ESP32 UART generator only supports UART connections.',);
        }

        $baudRate = $communication['baud_rate'] ?? null;
        $dataBits = $communication['data_bits'] ?? null;
        $stopBits = $communication['stop_bits'] ?? null;

        if (!is_int($baudRate) || $baudRate < 1 || $baudRate > 10_000_000) {
            throw new DomainException('The UART baud rate is invalid.',);
        }

        if (!is_int($dataBits) || $dataBits < 5 || $dataBits > 9) {
            throw new DomainException('The UART data bits value is invalid.',);
        }

        if (!is_int($stopBits) || !in_array($stopBits, [1, 2], true)) {
            throw new DomainException('The UART stop bits value is invalid.',);
        }

        return sprintf(
            '    {%s, %s, %s, %s, %s, %s, %s, %s, %dUL, %d, %d},',
            $values['connection_id'],
            $values['remote_device_id'],
            $values['role'],
            $values['protocol'],
            $values['communication_mode'],
            $values['parity'],
            $values['tx_pin'],
            $values['rx_pin'],
            $baudRate,
            $dataBits,
            $stopBits,
        );
    }

    /**
     * Encodes a PHP string as a valid C++ string literal.
     *
     * @throws JsonException When the value cannot be encoded.
     */
    private function encodeCppString(string $value): string
    {
        $encoded = json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,);

        return $encoded;
    }
}
