<?php

declare(strict_types=1);

namespace App\Tests\Modules\ProjectConfiguration\Unit\Domain\Entity;

use App\Modules\ProjectConfiguration\Domain\Entity\ProjectCommunicationConnection;
use App\Modules\ProjectConfiguration\Domain\Enum\UartParity;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class ProjectCommunicationConnectionTest extends TestCase
{
    public function testItCreatesAConnectionWithDefaultUartConfiguration(): void
    {
        $connection = $this->createConnection();

        self::assertSame(2_000_000, $connection->getBaudRate());
        self::assertSame(8, $connection->getDataBits());
        self::assertSame(UartParity::NONE, $connection->getParity());
        self::assertSame(1, $connection->getStopBits());
        self::assertTrue($connection->isActive());
    }

    public function testItRejectsIdenticalSourceAndTargetDevices(): void
    {
        $deviceId = $this->uuid();

        $this->expectException(\InvalidArgumentException::class);

        new ProjectCommunicationConnection(
            projectId: $this->uuid(),
            sourceDeviceId: $deviceId,
            targetDeviceId: $deviceId,
            sourceTxPin: 'GPIO14',
            sourceRxPin: 'GPIO13',
            targetTxPin: 'GPIO33',
            targetRxPin: 'GPIO32',
        );
    }

    public function testItRejectsInvalidProjectUuid(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new ProjectCommunicationConnection(
            projectId: 'invalid-project-id',
            sourceDeviceId: $this->uuid(),
            targetDeviceId: $this->uuid(),
            sourceTxPin: 'GPIO14',
            sourceRxPin: 'GPIO13',
            targetTxPin: 'GPIO33',
            targetRxPin: 'GPIO32',
        );
    }

    #[DataProvider('invalidConstructorConfigurations')]
    public function testItRejectsInvalidConstructorConfigurations(
        array $overrides,
    ): void {
        $this->expectException(\InvalidArgumentException::class);

        $this->createConnection($overrides);
    }

    public static function invalidConstructorConfigurations(): iterable
    {
        yield 'zero baud rate' => [
            ['baudRate' => 0],
        ];

        yield 'negative baud rate' => [
            ['baudRate' => -1],
        ];

        yield 'baud rate above maximum' => [
            ['baudRate' => 10_000_001],
        ];

        yield 'data bits below minimum' => [
            ['dataBits' => 4],
        ];

        yield 'data bits above maximum' => [
            ['dataBits' => 10],
        ];

        yield 'zero stop bits' => [
            ['stopBits' => 0],
        ];

        yield 'too many stop bits' => [
            ['stopBits' => 3],
        ];

        yield 'empty source TX pin' => [
            ['sourceTxPin' => '   '],
        ];

        yield 'empty source RX pin' => [
            ['sourceRxPin' => ''],
        ];

        yield 'empty target TX pin' => [
            ['targetTxPin' => ''],
        ];

        yield 'empty target RX pin' => [
            ['targetRxPin' => ''],
        ];

        yield 'source TX pin too long' => [
            ['sourceTxPin' => str_repeat('A', 65)],
        ];

        yield 'source RX pin too long' => [
            ['sourceRxPin' => str_repeat('A', 65)],
        ];

        yield 'target TX pin too long' => [
            ['targetTxPin' => str_repeat('A', 65)],
        ];

        yield 'target RX pin too long' => [
            ['targetRxPin' => str_repeat('A', 65)],
        ];
    }

    public function testItChangesUartConfiguration(): void
    {
        $connection = $this->createConnection();

        $connection->changeUartConfiguration(
            sourceTxPin: 'GPIO17',
            sourceRxPin: 'GPIO16',
            targetTxPin: 'GPIO25',
            targetRxPin: 'GPIO26',
            baudRate: 1_000_000,
            dataBits: 7,
            parity: UartParity::EVEN,
            stopBits: 2,
        );

        self::assertSame('GPIO17', $connection->getSourceTxPin());
        self::assertSame('GPIO16', $connection->getSourceRxPin());
        self::assertSame('GPIO25', $connection->getTargetTxPin());
        self::assertSame('GPIO26', $connection->getTargetRxPin());

        self::assertSame(1_000_000, $connection->getBaudRate());
        self::assertSame(7, $connection->getDataBits());
        self::assertSame(UartParity::EVEN, $connection->getParity());
        self::assertSame(2, $connection->getStopBits());
    }

    public function testUnchangedUartConfigurationDoesNotReplaceUpdatedAt(): void
    {
        $connection = $this->createConnection();

        $updatedAtBefore = $connection->getUpdatedAt();

        $connection->changeUartConfiguration(
            sourceTxPin: 'GPIO14',
            sourceRxPin: 'GPIO13',
            targetTxPin: 'GPIO33',
            targetRxPin: 'GPIO32',
            baudRate: 2_000_000,
            dataBits: 8,
            parity: UartParity::NONE,
            stopBits: 1,
        );

        self::assertSame($updatedAtBefore, $connection->getUpdatedAt());
    }

    #[DataProvider('invalidUpdateConfigurations')]
    public function testInvalidUartUpdateDoesNotPartiallyModifyConnection(
        array $overrides,
    ): void {
        $connection = $this->createConnection();

        $originalSourceTxPin = $connection->getSourceTxPin();
        $originalSourceRxPin = $connection->getSourceRxPin();
        $originalTargetTxPin = $connection->getTargetTxPin();
        $originalTargetRxPin = $connection->getTargetRxPin();
        $originalBaudRate = $connection->getBaudRate();
        $originalDataBits = $connection->getDataBits();
        $originalParity = $connection->getParity();
        $originalStopBits = $connection->getStopBits();
        $originalUpdatedAt = $connection->getUpdatedAt();

        try {
            $connection->changeUartConfiguration(
                sourceTxPin: $overrides['sourceTxPin'] ?? 'GPIO17',
                sourceRxPin: $overrides['sourceRxPin'] ?? 'GPIO16',
                targetTxPin: $overrides['targetTxPin'] ?? 'GPIO25',
                targetRxPin: $overrides['targetRxPin'] ?? 'GPIO26',
                baudRate: $overrides['baudRate'] ?? 1_000_000,
                dataBits: $overrides['dataBits'] ?? 8,
                parity: $overrides['parity'] ?? UartParity::NONE,
                stopBits: $overrides['stopBits'] ?? 1,
            );

            self::fail('An invalid UART configuration should have been rejected.');
        } catch (\InvalidArgumentException) {
            // Expected: the entity must reject the invalid update.
        }

        self::assertSame($originalSourceTxPin, $connection->getSourceTxPin());
        self::assertSame($originalSourceRxPin, $connection->getSourceRxPin());
        self::assertSame($originalTargetTxPin, $connection->getTargetTxPin());
        self::assertSame($originalTargetRxPin, $connection->getTargetRxPin());
        self::assertSame($originalBaudRate, $connection->getBaudRate());
        self::assertSame($originalDataBits, $connection->getDataBits());
        self::assertSame($originalParity, $connection->getParity());
        self::assertSame($originalStopBits, $connection->getStopBits());
        self::assertSame($originalUpdatedAt, $connection->getUpdatedAt());
    }

    public static function invalidUpdateConfigurations(): iterable
    {
        yield 'invalid baud rate' => [
            ['baudRate' => 0],
        ];

        yield 'baud rate above maximum' => [
            ['baudRate' => 10_000_001],
        ];

        yield 'data bits below minimum' => [
            ['dataBits' => 4],
        ];

        yield 'data bits above maximum' => [
            ['dataBits' => 10],
        ];

        yield 'invalid stop bits' => [
            ['stopBits' => 0],
        ];

        yield 'empty source TX pin' => [
            ['sourceTxPin' => ''],
        ];

        yield 'empty source RX pin' => [
            ['sourceRxPin' => '   '],
        ];

        yield 'empty target TX pin' => [
            ['targetTxPin' => ''],
        ];

        yield 'empty target RX pin' => [
            ['targetRxPin' => ''],
        ];

        yield 'oversized target RX pin' => [
            ['targetRxPin' => str_repeat('A', 65)],
        ];
    }

    public function testItCanDeactivateAndReactivateAConnection(): void
    {
        $connection = $this->createConnection();

        self::assertTrue($connection->isActive());

        $connection->deactivate();

        self::assertFalse($connection->isActive());

        $connection->activate();

        self::assertTrue($connection->isActive());
    }

    private function createConnection(
        array $overrides = [],
    ): ProjectCommunicationConnection {
        return new ProjectCommunicationConnection(
            projectId: $this->uuid(),
            sourceDeviceId: $this->uuid(),
            targetDeviceId: $this->uuid(),
            sourceTxPin: $overrides['sourceTxPin'] ?? 'GPIO14',
            sourceRxPin: $overrides['sourceRxPin'] ?? 'GPIO13',
            targetTxPin: $overrides['targetTxPin'] ?? 'GPIO33',
            targetRxPin: $overrides['targetRxPin'] ?? 'GPIO32',
            baudRate: $overrides['baudRate'] ?? 2_000_000,
            dataBits: $overrides['dataBits'] ?? 8,
            parity: $overrides['parity'] ?? UartParity::NONE,
            stopBits: $overrides['stopBits'] ?? 1,
        );
    }

    private function uuid(): string
    {
        return Uuid::v4()->toRfc4122();
    }
}
