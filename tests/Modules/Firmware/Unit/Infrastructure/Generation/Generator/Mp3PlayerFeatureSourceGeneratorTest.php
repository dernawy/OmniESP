<?php


declare(strict_types=1);

namespace App\Tests\Modules\Firmware\Unit\Infrastructure\Generation\Generator;

use App\Modules\Firmware\Domain\Enum\FirmwareTargetType;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationConfiguration;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationSnapshot;
use App\Modules\Firmware\Domain\ValueObject\FirmwareSourceFile;
use App\Modules\Firmware\Infrastructure\Generation\Generator\Mp3PlayerFeatureSourceGenerator;
use DomainException;
use PHPUnit\Framework\TestCase;

final class Mp3PlayerFeatureSourceGeneratorTest extends TestCase
{
    private Mp3PlayerFeatureSourceGenerator $generator;

    protected function setUp(): void
    {
        $this->generator = new Mp3PlayerFeatureSourceGenerator();
    }

    private function createConfiguration(
        FirmwareTargetType $targetType = FirmwareTargetType::MCU,
        string $platformCode = 'esp32',
        string $targetCode = 'esp32',
        string $frameworkCode = 'arduino',
    ): FirmwareGenerationConfiguration {
        return new FirmwareGenerationConfiguration(
            $targetType,
            $platformCode,
            $targetCode,
            'platformio',
            $frameworkCode,
            [],
        );
    }

    private function createFeature(
        array $overrides = [],
    ): array {
        $parameters = [
            'SD_SERVER_IP' => '192.168.1.100',
            'SD_SERVER_PORT' => 80,
            'MUSIC_DIRECTORY' => '/Music',
            'API_FILE_ENDPOINT' => '/mp3',
            'API_LIST_ENDPOINT' => '/music/list',
            'API_OPEN_ENDPOINT' => '/music/open',
            'API_CLOSE_ENDPOINT' => '/music/close',
            'API_STATUS_ENDPOINT' => '/music/status',
            'API_SERVER_STATUS_ENDPOINT' => '/status',
        ];

        $parameters = array_replace($parameters, $overrides);

        $items = [];

        foreach ($parameters as $code => $value) {
            $items[] = [
                'parameter_definition_id' => 'parameter-' . strtolower($code),
                'parameter_code' => $code,
                'value' => $value,
            ];
        }

        return [
            'feature_definition_id' => 'feature-mp3-player',
            'feature_code' => 'MP3_PLAYER',
            'configuration_schema_version' => 1,
            'status' => 'draft',
            'position' => 0,
            'parameters' => $items,
            'device_assignments' => [],
        ];
    }

    private function createSnapshot(): FirmwareGenerationSnapshot
    {
        return new FirmwareGenerationSnapshot([
            'project_id' => 'project-test',
            'device_id' => 'device-test',
            'features' => [],
        ]);
    }

    public function testItSupportsTheMp3PlayerFeature(): void
    {
        self::assertTrue(
            $this->generator->supports([
                'feature_code' => 'MP3_PLAYER',
            ]),
        );

        self::assertFalse(
            $this->generator->supports([
                'feature_code' => 'INTERNET_RADIO',
            ]),
        );
    }

    /**
     * @throws \JsonException
     */
    public function testItGeneratesTheMp3PlayerConfigurationHeader(): void
    {
        $files = $this->generator->generate(
            $this->createFeature(),
            $this->createConfiguration(),
            $this->createSnapshot(),
        );

        self::assertCount(1, $files);
        self::assertInstanceOf(FirmwareSourceFile::class, $files[0]);

        self::assertSame(
            'include/omni/features/mp3_player_config.hpp',
            $files[0]->getPath(),
        );

        $content = $files[0]->getContent();

        self::assertStringContainsString(
            'SD_SERVER_IP[] = "192.168.1.100"',
            $content,
        );
        self::assertStringContainsString(
            'SD_SERVER_PORT = 80',
            $content,
        );
        self::assertStringContainsString(
            'MUSIC_DIRECTORY[] = "/Music"',
            $content,
        );
        self::assertStringContainsString(
            'API_FILE_ENDPOINT[] = "/mp3"',
            $content,
        );
        self::assertStringContainsString(
            'API_LIST_ENDPOINT[] = "/music/list"',
            $content,
        );
        self::assertStringContainsString(
            'API_OPEN_ENDPOINT[] = "/music/open"',
            $content,
        );
        self::assertStringContainsString(
            'API_CLOSE_ENDPOINT[] = "/music/close"',
            $content,
        );
        self::assertStringContainsString(
            'API_STATUS_ENDPOINT[] = "/music/status"',
            $content,
        );
        self::assertStringContainsString(
            'API_SERVER_STATUS_ENDPOINT[] = "/status"',
            $content,
        );
    }

    /**
     * @throws \JsonException
     */
    public function testItRejectsAnInvalidServerIpAddress(): void
    {
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage(
            'The MP3 Player SD_SERVER_IP parameter must contain a valid IP address.',
        );

        $this->generator->generate(
            $this->createFeature([
                'SD_SERVER_IP' => 'invalid-server-address',
            ]),
            $this->createConfiguration(),
            $this->createSnapshot(),
        );
    }

    /**
     * @throws \JsonException
     */
    public function testItRejectsAnInvalidServerPort(): void
    {
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage(
            'The MP3 Player SD_SERVER_PORT parameter must be between 1 and 65535.',
        );

        $this->generator->generate(
            $this->createFeature([
                'SD_SERVER_PORT' => 70000,
            ]),
            $this->createConfiguration(),
            $this->createSnapshot(),
        );
    }

    /**
     * @throws \JsonException
     */
    public function testItRejectsAMissingRequiredParameter(): void
    {
        $feature = $this->createFeature();

        $feature['parameters'] = array_values(array_filter(
            $feature['parameters'],
            static fn (array $parameter): bool =>
                $parameter['parameter_code'] !== 'API_FILE_ENDPOINT',
        ));

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage(
            'The MP3 Player parameter "API_FILE_ENDPOINT" is required.',
        );

        $this->generator->generate(
            $feature,
            $this->createConfiguration(),
            $this->createSnapshot(),
        );
    }

    /**
     * @throws \JsonException
     */
    public function testItRejectsAnUnsafeEndpointPath(): void
    {
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage(
            'The MP3 Player parameter "API_FILE_ENDPOINT" contains an unsafe path segment.',
        );

        $this->generator->generate(
            $this->createFeature([
                'API_FILE_ENDPOINT' => '/../mp3',
            ]),
            $this->createConfiguration(),
            $this->createSnapshot(),
        );
    }

    /**
     * @throws \JsonException
     */
    public function testItRejectsAnUnsupportedTarget(): void
    {
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage(
            'The MP3 Player feature currently supports ESP32 Arduino targets only.',
        );

        $this->generator->generate(
            $this->createFeature(),
            $this->createConfiguration(
                platformCode: 'stm32',
                targetCode: 'stm32',
            ),
            $this->createSnapshot(),
        );
    }
}
