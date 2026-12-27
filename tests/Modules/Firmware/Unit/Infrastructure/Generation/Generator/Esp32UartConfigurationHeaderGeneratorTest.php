<?php

declare(strict_types=1);

namespace App\Tests\Modules\Firmware\Unit\Infrastructure\Generation\Generator;

use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationSnapshot;
use App\Modules\Firmware\Infrastructure\Generation\Generator\Esp32UartConfigurationHeaderGenerator;
use DomainException;
use PHPUnit\Framework\TestCase;

final class Esp32UartConfigurationHeaderGeneratorTest extends TestCase
{
    private Esp32UartConfigurationHeaderGenerator $generator;

    protected function setUp(): void
    {
        $this->generator = new Esp32UartConfigurationHeaderGenerator();
    }

    /**
     * @throws \JsonException
     */
    public function testItGeneratesTheExpectedHeaderPath(): void
    {
        $file = $this->generator->generate(
            new FirmwareGenerationSnapshot([
                'communications' => [],
            ]),
        );

        self::assertSame(
            'include/omni/communication/uart_config.hpp',
            $file->getPath(),
        );
    }

    /**
     * @throws \JsonException
     */
    public function testItGeneratesAValidEmptyConfiguration(): void
    {
        $file = $this->generator->generate(
            new FirmwareGenerationSnapshot([
                'communications' => [],
            ]),
        );

        $content = $file->getContent();

        self::assertStringContainsString(
            'static const size_t UART_CONNECTION_COUNT = 0;',
            $content,
        );

        self::assertStringContainsString(
            '{nullptr, nullptr, nullptr, nullptr, nullptr, nullptr, nullptr, nullptr, 0UL, 0, 0}',
            $content,
        );

        self::assertStringContainsString(
            'struct UartConnectionConfig',
            $content,
        );
    }

    /**
     * @throws \JsonException
     */
    public function testItGeneratesAValidUartConnection(): void
    {
        $file = $this->generator->generate(
            new FirmwareGenerationSnapshot([
                'communications' => [
                    $this->validCommunication(),
                ],
            ]),
        );

        $content = $file->getContent();

        self::assertStringContainsString(
            'static const size_t UART_CONNECTION_COUNT = 1;',
            $content,
        );

        self::assertStringContainsString('"connection-001"', $content);
        self::assertStringContainsString('"device-receiver"', $content);
        self::assertStringContainsString('"source"', $content);
        self::assertStringContainsString('"UART"', $content);
        self::assertStringContainsString('"full_duplex"', $content);
        self::assertStringContainsString('"GPIO14"', $content);
        self::assertStringContainsString('"GPIO13"', $content);
        self::assertStringContainsString('2000000UL', $content);
    }

    /**
     * @throws \JsonException
     */
    public function testItRejectsAnInvalidCommunicationEntry(): void
    {
        $this->expectException(DomainException::class);

        $this->generator->generate(
            new FirmwareGenerationSnapshot([
                'communications' => [
                    'invalid-entry',
                ],
            ]),
        );
    }

    /**
     * @throws \JsonException
     */
    public function testItRejectsAnInvalidRole(): void
    {
        $communication = $this->validCommunication();
        $communication['role'] = 'unknown';

        $this->expectException(DomainException::class);

        $this->generateWith($communication);
    }

    /**
     * @throws \JsonException
     */
    public function testItRejectsAProtocolOtherThanUart(): void
    {
        $communication = $this->validCommunication();
        $communication['protocol'] = 'SPI';

        $this->expectException(DomainException::class);

        $this->generateWith($communication);
    }

    /**
     * @throws \JsonException
     */
    public function testItRejectsAnInvalidBaudRate(): void
    {
        $communication = $this->validCommunication();
        $communication['baud_rate'] = 0;

        $this->expectException(DomainException::class);

        $this->generateWith($communication);
    }

    /**
     * @throws \JsonException
     */
    public function testItRejectsAnInvalidDataBitsValue(): void
    {
        $communication = $this->validCommunication();
        $communication['data_bits'] = 4;

        $this->expectException(DomainException::class);

        $this->generateWith($communication);
    }

    /**
     * @throws \JsonException
     */
    public function testItRejectsAnInvalidStopBitsValue(): void
    {
        $communication = $this->validCommunication();
        $communication['stop_bits'] = 3;

        $this->expectException(DomainException::class);

        $this->generateWith($communication);
    }

    /**
     * @throws \JsonException
     */
    public function testItRejectsAnEmptyRequiredStringField(): void
    {
        $communication = $this->validCommunication();
        $communication['tx_pin'] = '';

        $this->expectException(DomainException::class);

        $this->generateWith($communication);
    }

    /**
     * @throws \JsonException
     */
    public function testItRejectsControlCharactersInStringFields(): void
    {
        $communication = $this->validCommunication();
        $communication['connection_id'] = "connection\n001";

        $this->expectException(DomainException::class);

        $this->generateWith($communication);
    }

    /**
     * @throws \JsonException
     */
    public function testItRejectsACommunicationsValueThatIsNotAList(): void
    {
        $this->expectException(DomainException::class);

        $this->generator->generate(
            new FirmwareGenerationSnapshot([
                'communications' => [
                    'connection' => $this->validCommunication(),
                ],
            ]),
        );
    }

    /**
     * @param array<string, mixed> $communication
     * @throws \JsonException
     */
    private function generateWith(array $communication): void
    {
        $this->generator->generate(
            new FirmwareGenerationSnapshot([
                'communications' => [$communication],
            ]),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function validCommunication(): array
    {
        return [
            'connection_id' => 'connection-001',
            'remote_device_id' => 'device-receiver',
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
