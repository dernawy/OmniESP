<?php

declare(strict_types=1);

namespace App\Tests\Modules\Firmware\Unit\Infrastructure\Generation\Generator;

use App\Modules\Firmware\Domain\Enum\FirmwareTargetType;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationConfiguration;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationSnapshot;
use App\Modules\Firmware\Infrastructure\Generation\Generator\InternetRadioFeatureSourceGenerator;
use DomainException;
use PHPUnit\Framework\TestCase;

final class InternetRadioFeatureSourceGeneratorTest extends TestCase
{
    private InternetRadioFeatureSourceGenerator $generator;

    protected function setUp(): void
    {
        $this->generator = new InternetRadioFeatureSourceGenerator();
    }

    public function testItSupportsInternetRadioFeature(): void
    {
        self::assertTrue(
            $this->generator->supports([
                'feature_code' => 'INTERNET_RADIO',
            ]),
        );
    }

    public function testItDoesNotSupportAnotherFeature(): void
    {
        self::assertFalse(
            $this->generator->supports([
                'feature_code' => 'MP3_PLAYER',
            ]),
        );
    }

    public function testItGeneratesTheStreamConfigurationHeader(): void
    {
        $files = iterator_to_array(
            $this->generator->generate(
                $this->createFeature(),
                $this->createConfiguration(),
                $this->createSnapshot(),
            ),
        );

        self::assertCount(1, $files);

        self::assertSame(
            'include/omni/features/internet_radio_config.hpp',
            $files[0]->getPath(),
        );

        self::assertStringContainsString(
            'inline constexpr char STREAM_URL[] = "https://example.com/radio-stream";',
            $files[0]->getContent(),
        );

        self::assertNotEmpty($files[0]->getChecksum());
    }

    public function testItRejectsAMissingStreamUrl(): void
    {
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage(
            'The Internet Radio STREAM_URL parameter is required.',
        );

        iterator_to_array(
            $this->generator->generate(
                [
                    'feature_code' => 'INTERNET_RADIO',
                    'parameters' => [],
                ],
                $this->createConfiguration(),
                $this->createSnapshot(),
            ),
        );
    }

    public function testItRejectsAnUnsupportedStreamUrlScheme(): void
    {
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage(
            'The Internet Radio stream URL must be a valid HTTP or HTTPS URL without embedded credentials.',
        );

        iterator_to_array(
            $this->generator->generate(
                $this->createFeature('ftp://example.com/stream'),
                $this->createConfiguration(),
                $this->createSnapshot(),
            ),
        );
    }

    public function testItRejectsEmbeddedUrlCredentials(): void
    {
        $this->expectException(DomainException::class);

        iterator_to_array(
            $this->generator->generate(
                $this->createFeature('https://user:password@example.com/stream'),
                $this->createConfiguration(),
                $this->createSnapshot(),
            ),
        );
    }

    public function testItRejectsAnUnsupportedTarget(): void
    {
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage(
            'Internet Radio generation currently supports only ESP32 Arduino targets.',
        );

        iterator_to_array(
            $this->generator->generate(
                $this->createFeature(),
                new FirmwareGenerationConfiguration(
                    FirmwareTargetType::LINUX_SBC,
                    'raspberry-pi',
                    'raspberry-pi',
                    'platformio',
                    'arduino',
                    [],
                ),
                $this->createSnapshot(),
            ),
        );
    }

    /**
     * Creates a valid Internet Radio feature snapshot entry.
     *
     * @return array<string, mixed>
     */
    private function createFeature(
        string $streamUrl = 'https://example.com/radio-stream',
    ): array {
        return [
            'feature_definition_id' => '22222222-2222-4222-8222-222222222222',
            'feature_code' => 'INTERNET_RADIO',
            'parameters' => [
                [
                    'parameter_definition_id' => '33333333-3333-4333-8333-333333333333',
                    'parameter_code' => 'STREAM_URL',
                    'value' => $streamUrl,
                ],
            ],
        ];
    }

    /**
     * Creates the supported ESP32 Arduino generation configuration.
     */
    private function createConfiguration(): FirmwareGenerationConfiguration
    {
        return new FirmwareGenerationConfiguration(
            FirmwareTargetType::MCU,
            'esp32',
            'esp32',
            'platformio',
            'arduino',
            [],
        );
    }

    /**
     * Creates a minimal immutable generation snapshot.
     */
    private function createSnapshot(): FirmwareGenerationSnapshot
    {
        return new FirmwareGenerationSnapshot([
            'project_id' => '11111111-1111-4111-8111-111111111111',
            'features' => [],
        ]);
    }
}
