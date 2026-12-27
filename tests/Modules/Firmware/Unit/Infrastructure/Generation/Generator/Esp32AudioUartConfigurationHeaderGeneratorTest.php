<?php

declare(strict_types=1);

namespace App\Tests\Modules\Firmware\Unit\Infrastructure\Generation\Generator;

use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationSnapshot;
use App\Modules\Firmware\Infrastructure\Generation\Generator\Esp32AudioUartConfigurationHeaderGenerator;
use DomainException;
use PHPUnit\Framework\TestCase;

final class Esp32AudioUartConfigurationHeaderGeneratorTest extends TestCase
{
    private Esp32AudioUartConfigurationHeaderGenerator $generator;

    protected function setUp(): void
    {
        $this->generator = new Esp32AudioUartConfigurationHeaderGenerator();
    }

    /**
     * @throws \JsonException
     */
    public function testGeneratesSourceDeviceAudioUartHeader(): void
    {
        $file = $this->generator->generate($this->snapshot($this->validConnection()),);

        self::assertSame('include/omni/communication/audio_uart_config.hpp', $file->getPath(),);

        $content = $file->getContent();

        self::assertStringContainsString('AUDIO_UART_TX_PIN = 14', $content,);

        self::assertStringContainsString('AUDIO_UART_RX_PIN = 13', $content,);

        self::assertStringContainsString('AUDIO_UART_BAUD_RATE = 2000000UL', $content,);

        self::assertStringContainsString('"UART_TX_COMMANDS"', $content,);

        self::assertStringContainsString('"source"', $content,);
    }

    /**
     * @throws \JsonException
     */
    public function testGeneratesReceiverAudioUartHeader(): void
    {
        $connection = $this->validConnection();
        $connection['role'] = 'target';

        $file = $this->generator->generate($this->snapshot($connection),);

        self::assertStringContainsString('"UART_RX_COMMANDS"', $file->getContent(),);
    }

    /**
     * @throws \JsonException
     */
    public function testUsesSelectedConnectionBaudRate(): void
    {
        $connection = $this->validConnection();
        $connection['baud_rate'] = 921_600;

        $file = $this->generator->generate($this->snapshot($connection),);

        self::assertStringContainsString('AUDIO_UART_BAUD_RATE = 921600UL', $file->getContent(),);
    }

    /**
     * @throws \JsonException
     */
    public function testIncludesConnectionIdentifiers(): void
    {
        $file = $this->generator->generate($this->snapshot($this->validConnection()),);

        self::assertStringContainsString('connection-001', $file->getContent(),);

        self::assertStringContainsString('33333333-3333-4333-8333-333333333333', $file->getContent(),);
    }

    /**
     * @throws \JsonException
     */
    public function testRejectsMissingAudioUartConnection(): void
    {
        $this->expectException(DomainException::class);

        $this->generator->generate(new FirmwareGenerationSnapshot(['project_id' => '11111111-1111-4111-8111-111111111111', 'device_id' => '22222222-2222-4222-8222-222222222222', 'communications' => [],]),);
    }

    /**
     * @throws \JsonException
     */
    public function testRejectsMultipleUartConnections(): void
    {
        $second = $this->validConnection();
        $second['connection_id'] = 'connection-002';

        $this->expectException(DomainException::class);

        $this->generator->generate($this->snapshot([$this->validConnection(), $second,]),);
    }

    /**
     * @param array<string, mixed>|list<array<string, mixed>> $connections
     */
    private function snapshot(array $connections): FirmwareGenerationSnapshot
    {
        if (!array_is_list($connections)) {
            $connections = [$connections];
        }

        return new FirmwareGenerationSnapshot([
            'project_id' => '11111111-1111-4111-8111-111111111111',
            'device_id' => '22222222-2222-4222-8222-222222222222',
            'communications' => $connections,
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
