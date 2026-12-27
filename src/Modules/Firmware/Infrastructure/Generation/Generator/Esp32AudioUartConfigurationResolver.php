<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Infrastructure\Generation\Generator;

use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationSnapshot;
use DomainException;

final readonly class Esp32AudioUartConfigurationResolver
{
    private const MAX_BAUD_RATE = 10_000_000;

    /**
     * Resolves the single active UART connection used by the audio transport.
     *
     * The snapshot contains only active project connections. Pin values are
     * the local device's role-specific identifiers, supplied by the context
     * provider.
     *
     * @return array{
     *     connection_id: string,
     *     remote_device_id: string,
     *     role: string,
     *     tx_pin: string,
     *     rx_pin: string,
     *     tx_gpio: int,
     *     rx_gpio: int,
     *     baud_rate: int,
     *     data_bits: int,
     *     parity: string,
     *     stop_bits: int,
     *     transport_mode: string
     * }
     */
    public function resolve(FirmwareGenerationSnapshot $snapshot): array
    {
        $data = $snapshot->toArray();
        $communications = $data['communications'] ?? null;

        if (!is_array($communications) || !array_is_list($communications)) {
            throw new DomainException('The audio UART configuration requires a valid communications list.',);
        }

        $uartConnections = [];

        foreach ($communications as $communication) {
            if (!is_array($communication)) {
                throw new DomainException('The audio UART configuration contains an invalid connection.',);
            }

            $protocol = $communication['protocol'] ?? null;

            if (!is_string($protocol)) {
                throw new DomainException('A communication connection has an invalid protocol.',);
            }

            if (strtoupper(trim($protocol)) !== 'UART') {
                continue;
            }

            $uartConnections[] = $communication;
        }

        if (count($uartConnections) !== 1) {
            throw new DomainException('Audio generation requires exactly one active UART connection for this device.',);
        }

        return $this->normalizeConnection($uartConnections[0]);
    }

    /**
     * @param array<string, mixed> $connection
     *
     * @return array{
     *     connection_id: string,
     *     remote_device_id: string,
     *     role: string,
     *     tx_pin: string,
     *     rx_pin: string,
     *     tx_gpio: int,
     *     rx_gpio: int,
     *     baud_rate: int,
     *     data_bits: int,
     *     parity: string,
     *     stop_bits: int,
     *     transport_mode: string
     * }
     */
    private function normalizeConnection(array $connection): array
    {
        foreach (['connection_id', 'remote_device_id', 'role', 'tx_pin', 'rx_pin', 'parity'] as $field) {
            if (!isset($connection[$field]) || !is_string($connection[$field]) || trim($connection[$field]) === '') {
                throw new DomainException(sprintf('The audio UART connection field "%s" is invalid.', $field),);
            }
        }

        $role = strtolower(trim($connection['role']));

        if (!in_array($role, ['source', 'target'], true)) {
            throw new DomainException('The audio UART connection has an unsupported device role.',);
        }

        $baudRate = $connection['baud_rate'] ?? null;
        $dataBits = $connection['data_bits'] ?? null;
        $parity = strtolower(trim($connection['parity']));
        $stopBits = $connection['stop_bits'] ?? null;

        if (!is_int($baudRate) || $baudRate < 1 || $baudRate > self::MAX_BAUD_RATE) {
            throw new DomainException('The audio UART baud rate is invalid.',);
        }

        /*
         * The inspected UARTAudioProtocol implementation initializes
         * HardwareSerial with SERIAL_8N1. Reject other framing settings
         * rather than silently generating incorrect serial configuration.
         */
        if ($dataBits !== 8 || $parity !== 'none' || $stopBits !== 1) {
            throw new DomainException('The audio UART transport currently requires 8 data bits, no parity and 1 stop bit.',);
        }

        $txPin = strtoupper(trim($connection['tx_pin']));
        $rxPin = strtoupper(trim($connection['rx_pin']));

        $txGpio = $this->resolveGpioNumber($txPin, 'TX');
        $rxGpio = $this->resolveGpioNumber($rxPin, 'RX');

        if ($txGpio === $rxGpio) {
            throw new DomainException('The audio UART TX and RX pins must be different.',);
        }

        return [
            'connection_id' => trim($connection['connection_id']),
            'remote_device_id' => trim($connection['remote_device_id']),
            'role' => $role,
            'tx_pin' => $txPin,
            'rx_pin' => $rxPin,
            'tx_gpio' => $txGpio,
            'rx_gpio' => $rxGpio,
            'baud_rate' => $baudRate,
            'data_bits' => $dataBits,
            'parity' => $parity,
            'stop_bits' => $stopBits,
            'transport_mode' => $role === 'source' ? 'UART_TX_COMMANDS' : 'UART_RX_COMMANDS',
        ];
    }

    private function resolveGpioNumber(string $identifier, string $direction): int
    {
        if (preg_match('/^GPIO([0-9]{1,2})$/D', $identifier, $matches) !== 1) {
            throw new DomainException(sprintf('The audio UART %s pin "%s" is not a supported ESP32 GPIO identifier.', $direction, $identifier,),);
        }

        $gpio = (int) $matches[1];

        if ($gpio > 48) {
            throw new DomainException(sprintf('The audio UART %s GPIO number is outside the supported ESP32 range.', $direction),);
        }

        return $gpio;
    }
}
