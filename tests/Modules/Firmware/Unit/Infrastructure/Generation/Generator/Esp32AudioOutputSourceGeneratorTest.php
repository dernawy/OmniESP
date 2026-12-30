<?php

declare(strict_types=1);

namespace App\Tests\Modules\Firmware\Unit\Infrastructure\Generation\Generator;

use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationSnapshot;
use App\Modules\Firmware\Infrastructure\Generation\Generator\Esp32AudioOutputSourceGenerator;
use PHPUnit\Framework\TestCase;

final class Esp32AudioOutputSourceGeneratorTest extends TestCase
{
    private function createSnapshot(
        string $role = 'source',
    ): FirmwareGenerationSnapshot {
        return new FirmwareGenerationSnapshot([
            'project_id' => '11111111-1111-4111-8111-111111111111',
            'device_id' => '22222222-2222-4222-8222-222222222222',
            'features' => [
                [
                    'feature_code' => 'INTERNET_RADIO',
                    'parameters' => [],
                ],
            ],
            'communications' => [
                [
                    'connection_id' =>
                        '33333333-3333-4333-8333-333333333333',
                    'remote_device_id' =>
                        '44444444-4444-4444-8444-444444444444',
                    'role' => $role,
                    'protocol' => 'UART',
                    'tx_pin' => 'GPIO14',
                    'rx_pin' => 'GPIO13',
                    'baud_rate' => 2000000,
                    'data_bits' => 8,
                    'parity' => 'NONE',
                    'stop_bits' => 1,
                ],
            ],
        ]);
    }

    public function testSupportsInternetRadioFeature(): void
    {
        $generator = new Esp32AudioOutputSourceGenerator();

        self::assertTrue(
            $generator->supports($this->createSnapshot()),
        );
    }

    public function testDoesNotSupportSnapshotWithoutAudioFeatures(): void
    {
        $generator = new Esp32AudioOutputSourceGenerator();

        $snapshot = new FirmwareGenerationSnapshot([
            'project_id' => '11111111-1111-4111-8111-111111111111',
            'features' => [
                [
                    'feature_code' => 'OTHER_FEATURE',
                    'parameters' => [],
                ],
            ],
            'communications' => [],
        ]);

        self::assertFalse($generator->supports($snapshot));
    }

    public function testGeneratesExactlyFourFilesForMasterSender(): void
    {
        $generator = new Esp32AudioOutputSourceGenerator();

        $files = iterator_to_array(
            $generator->generate($this->createSnapshot()),
        );

        self::assertCount(4, $files);

        self::assertSame(
            'lib/OmniAudioTransport/src/omni/audio/audio_transport.hpp',
            $files[0]->getPath(),
        );

        self::assertSame(
            'lib/OmniAudioTransport/src/audio_transport.cpp',
            $files[1]->getPath(),
        );

        self::assertSame(
            'lib/OmniAudioTransport/src/audio/comunications/UARTAudioProtocol.h',
            $files[2]->getPath(),
        );

        self::assertSame(
            'lib/OmniAudioTransport/src/audio/comunications/UARTAudioProtocol.cpp',
            $files[3]->getPath(),
        );

        self::assertNotSame('', $files[2]->getContent());
        self::assertNotSame('', $files[3]->getContent());
    }

    public function testGeneratedSourceUsesActiveUartConfiguration(): void
    {
        $generator = new Esp32AudioOutputSourceGenerator();

        $files = iterator_to_array(
            $generator->generate($this->createSnapshot()),
        );

        $source = $files[1]->getContent();

        self::assertStringContainsString(
            'AUDIO_UART_BAUD_RATE',
            $source,
        );

        self::assertStringContainsString(
            'AUDIO_UART_TX_PIN',
            $source,
        );

        self::assertStringContainsString(
            'AUDIO_UART_RX_PIN',
            $source,
        );

        self::assertStringNotContainsString(
            '2000000',
            $source,
        );

        self::assertStringNotContainsString(
            'GPIO14',
            $source,
        );
    }

    public function testGeneratedCallbackForwardsStereoSamples(): void
    {
        $generator = new Esp32AudioOutputSourceGenerator();

        $files = iterator_to_array(
            $generator->generate($this->createSnapshot()),
        );

        $source = $files[1]->getContent();

        self::assertStringContainsString(
            'static_cast<std::uint32_t>(len) * 2U',
            $source,
        );

        self::assertStringContainsString(
            'audioTransport.sendAudio(',
            $source,
        );

        self::assertStringContainsString(
            'transportBuffer,',
            $source,
        );

        self::assertStringContainsString(
            'chunkSamples',
            $source,
        );

        self::assertStringNotContainsString(
            'audioTransport.sendAudio(buff, sampleCount)',
            $source,
        );
    }

    public function testGeneratedCallbackPreservesLocalI2sPlayback(): void
    {
        $generator = new Esp32AudioOutputSourceGenerator();

        $files = iterator_to_array(
            $generator->generate($this->createSnapshot()),
        );

        $source = $files[1]->getContent();

        self::assertStringContainsString(
            '*continueI2S = true;',
            $source,
        );

        self::assertStringContainsString(
            'transportBuffer[i]',
            $source,
        );

        self::assertStringNotContainsString(
            'buff[i] =',
            $source,
        );

        self::assertStringNotContainsString(
            'buff[offset + i] =',
            $source,
        );
    }

    public function testDoesNotGenerateMasterSenderForTargetRole(): void
    {
        $generator = new Esp32AudioOutputSourceGenerator();

        self::assertFalse(
            $generator->isMasterSender(
                $this->createSnapshot('target'),
            ),
        );

        self::assertSame(
            [],
            iterator_to_array(
                $generator->generate(
                    $this->createSnapshot('target'),
                ),
            ),
        );
    }

    public function testGeneratedCallbackIncludesGainAndClipping(): void
    {
        $generator = new Esp32AudioOutputSourceGenerator();

        $files = iterator_to_array(
            $generator->generate($this->createSnapshot()),
        );

        $source = $files[1]->getContent();

        self::assertStringContainsString(
            'audioVolumeQ15',
            $source,
        );

        self::assertStringContainsString(
            'sample > 32767',
            $source,
        );

        self::assertStringContainsString(
            'sample < -32768',
            $source,
        );
    }

    public function testGeneratedSourceTracksDroppedSamplesPerChunk(): void
    {
        $generator = new Esp32AudioOutputSourceGenerator();

        $files = iterator_to_array(
            $generator->generate($this->createSnapshot()),
        );

        $source = $files[1]->getContent();

        self::assertStringContainsString(
            'getAudioTransportDroppedSamples',
            $source,
        );

        self::assertStringContainsString(
            'acceptedSamples < chunkSamples',
            $source,
        );

        self::assertStringContainsString(
            'chunkSamples - acceptedSamples',
            $source,
        );
    }
}
