<?php
declare(strict_types=1);

namespace App\Tests\Modules\Firmware\Unit\Infrastructure\Generation\Generator;

use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationSnapshot;
use App\Modules\Firmware\Infrastructure\Generation\Generator\Esp32AudioUartConfigurationResolver;
use DomainException;
use PHPUnit\Framework\TestCase;

final class Esp32AudioUartConfigurationResolverTest extends TestCase
{
    private Esp32AudioUartConfigurationResolver $resolver;

    protected function setUp(): void
    {
        $this->resolver = new Esp32AudioUartConfigurationResolver();
    }

    public function testItResolvesSourceDeviceUartConfiguration(): void
    {
        $result = $this->resolver->resolve($this->snapshot([
            $this->validConnection(),
        ]));

        self::assertSame('source', $result['role']);
        self::assertSame('GPIO14', $result['tx_pin']);
        self::assertSame('GPIO13', $result['rx_pin']);
        self::assertSame(14, $result['tx_gpio']);
        self::assertSame(13, $result['rx_gpio']);
        self::assertSame(2_000_000, $result['baud_rate']);
        self::assertSame('UART_TX_COMMANDS', $result['transport_mode']);
    }

    public function testItUsesTargetDevicePinsForReceiverRole(): void
    {
        $connection = $this->validConnection();
        $connection['role'] = 'target';
        $connection['tx_pin'] = 'GPIO17';
        $connection['rx_pin'] = 'GPIO16';

        $result = $this->resolver->resolve($this->snapshot([$connection]));

        self::assertSame('GPIO17', $result['tx_pin']);
        self::assertSame('GPIO16', $result['rx_pin']);
        self::assertSame(17, $result['tx_gpio']);
        self::assertSame(16, $result['rx_gpio']);
        self::assertSame('UART_RX_COMMANDS', $result['transport_mode']);
    }

    public function testItIgnoresNonUartConnections(): void
    {
        $connection = $this->validConnection();

        $spiConnection = $connection;
        $spiConnection['protocol'] = 'SPI';

        $result = $this->resolver->resolve(
            $this->snapshot([$spiConnection, $connection]),
        );

        self::assertSame('connection-001', $result['connection_id']);
    }

    public function testItRejectsMissingUartConnection(): void
    {
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage(
            'Audio generation requires exactly one active UART connection for this device.',
        );

        $this->resolver->resolve($this->snapshot([]));
    }

    public function testItRejectsMultipleUartConnections(): void
    {
        $second = $this->validConnection();
        $second['connection_id'] = 'connection-002';

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage(
            'Audio generation requires exactly one active UART connection for this device.',
        );

        $this->resolver->resolve(
            $this->snapshot([$this->validConnection(), $second]),
        );
    }

    public function testItRejectsUnsupportedPinIdentifiers(): void
    {
        $connection = $this->validConnection();
        $connection['tx_pin'] = 'D14';

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage(
            'The audio UART TX pin "D14" is not a supported ESP32 GPIO identifier.',
        );

        $this->resolver->resolve($this->snapshot([$connection]));
    }

    public function testItRejectsOutOfRangeGpioNumbers(): void
    {
        $connection = $this->validConnection();
        $connection['tx_pin'] = 'GPIO49';

        $this->expectException(DomainException::class);

        $this->resolver->resolve($this->snapshot([$connection]));
    }

    public function testItRejectsIdenticalTxAndRxPins(): void
    {
        $connection = $this->validConnection();
        $connection['rx_pin'] = 'GPIO14';

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage(
            'The audio UART TX and RX pins must be different.',
        );

        $this->resolver->resolve($this->snapshot([$connection]));
    }

    public function testItRejectsInvalidBaudRate(): void
    {
        $connection = $this->validConnection();
        $connection['baud_rate'] = 0;

        $this->expectException(DomainException::class);

        $this->resolver->resolve($this->snapshot([$connection]));
    }

    public function testItRejectsUnsupportedSerialFraming(): void
    {
        $connection = $this->validConnection();
        $connection['parity'] = 'even';

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage(
            'The audio UART transport currently requires 8 data bits, no parity and 1 stop bit.',
        );

        $this->resolver->resolve($this->snapshot([$connection]));
    }

    public function testItRejectsInvalidCommunicationList(): void
    {
        $this->expectException(DomainException::class);

        $this->resolver->resolve(
            new FirmwareGenerationSnapshot([
                'communications' => [
                    'invalid',
                ],
            ]),
        );
    }

    /**
     * @param list<array<string, mixed>> $communications
     */
    private function snapshot(array $communications): FirmwareGenerationSnapshot
    {
        return new FirmwareGenerationSnapshot([
            'project_id' => '11111111-1111-4111-8111-111111111111',
            'device_id' => '22222222-2222-4222-8222-222222222222',
            'communications' => $communications,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validConnection(): array
    {
        return [
            'connection_id' => 'connection-001',
            'remote_device_id' => '33333333-3333-4333-8333-333333333333',
            'role' => 'source',
            'protocol' => 'UART',
            'communication_mode' => 'full_duplex',
            'tx_pin' => 'GPIO14',
            'rx_pin' => 'GPIO13',
            'baud_rate' => 2_000_000,
            'data_bits' => 8,
            'parity' => 'none',
            'stop_bits' => 1,
        ];
    }
}
