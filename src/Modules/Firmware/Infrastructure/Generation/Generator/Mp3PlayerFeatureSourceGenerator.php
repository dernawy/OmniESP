<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Infrastructure\Generation\Generator;

use App\Modules\Firmware\Application\Contract\FirmwareFeatureSourceGeneratorInterface;
use App\Modules\Firmware\Domain\Enum\FirmwareTargetType;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationConfiguration;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationSnapshot;
use App\Modules\Firmware\Domain\ValueObject\FirmwareSourceFile;
use DomainException;
use JsonException;

final class Mp3PlayerFeatureSourceGenerator implements FirmwareFeatureSourceGeneratorInterface
{
    private const FEATURE_CODE = 'MP3_PLAYER';

    private const REQUIRED_PARAMETERS = [
        'SD_SERVER_IP',
        'SD_SERVER_PORT',
        'MUSIC_DIRECTORY',
        'API_FILE_ENDPOINT',
        'API_LIST_ENDPOINT',
        'API_OPEN_ENDPOINT',
        'API_CLOSE_ENDPOINT',
        'API_STATUS_ENDPOINT',
        'API_SERVER_STATUS_ENDPOINT',
    ];

    /**
     * Determines whether this generator handles the supplied feature.
     *
     * @param array<string, mixed> $feature
     */
    public function supports(array $feature): bool
    {
        return ($feature['feature_code'] ?? null) === self::FEATURE_CODE;
    }

    /**
     * Generates the MP3 Player configuration header for an ESP32 Arduino target.
     *
     * The generated configuration describes the Master-to-SD-Server HTTP
     * connection. Audio decoding and UART PCM transmission remain responsibilities
     * of their respective firmware components.
     *
     * @param array<string, mixed> $feature
     * @return iterable<FirmwareSourceFile>
     *
     * @throws DomainException When the feature configuration is invalid.
     * @throws JsonException When a C++ string literal cannot be encoded.
     */
    public function generate(array $feature, FirmwareGenerationConfiguration $configuration, FirmwareGenerationSnapshot $snapshot,): iterable {
        if (!$this->supports($feature)) {
            throw new DomainException('The MP3 Player generator received an unsupported feature.',);
        }

        $this->assertSupportedTarget($configuration);

        $parameters = $this->extractParameters($feature);

        foreach (self::REQUIRED_PARAMETERS as $parameterCode) {
            if (!array_key_exists($parameterCode, $parameters)) {
                throw new DomainException(sprintf('The MP3 Player parameter "%s" is required.', $parameterCode,));
            }
        }

        $serverIp = $this->requiredString($parameters, 'SD_SERVER_IP');
        $this->assertValidServerIp($serverIp);

        $serverPort = $this->requiredPort($parameters['SD_SERVER_PORT']);

        $musicDirectory = $this->requiredString($parameters, 'MUSIC_DIRECTORY',);
        $this->assertValidPath($musicDirectory, 'MUSIC_DIRECTORY');

        $endpoints = [];

        foreach (['API_FILE_ENDPOINT', 'API_LIST_ENDPOINT', 'API_OPEN_ENDPOINT', 'API_CLOSE_ENDPOINT', 'API_STATUS_ENDPOINT', 'API_SERVER_STATUS_ENDPOINT',] as $parameterCode) {
            $endpoint = $this->requiredString($parameters, $parameterCode);
            $this->assertValidPath($endpoint, $parameterCode);
            $endpoints[$parameterCode] = $endpoint;
        }

        $content = $this->buildHeader($serverIp, $serverPort, $musicDirectory, $endpoints,);

        return [
            new FirmwareSourceFile('include/omni/features/mp3_player_config.hpp', $content,),
        ];
    }

    /**
     * Ensures the feature is generated for a supported ESP32 Arduino target.
     */
    private function assertSupportedTarget(FirmwareGenerationConfiguration $configuration,): void {
        if ($configuration->targetType !== FirmwareTargetType::MCU || $configuration->platformCode !== 'esp32' || $configuration->targetCode !== 'esp32' || $configuration->frameworkCode !== 'arduino') {
            throw new DomainException('The MP3 Player feature currently supports ESP32 Arduino targets only.',);
        }
    }

    /**
     * Extracts parameter values indexed by their stable parameter codes.
     *
     * @param array<string, mixed> $feature
     * @return array<string, mixed>
     */
    private function extractParameters(array $feature): array
    {
        $items = $feature['parameters'] ?? null;

        if (!is_array($items) || !array_is_list($items)) {
            throw new DomainException('The MP3 Player feature parameters must be a list.',);
        }

        $parameters = [];

        foreach ($items as $item) {
            if (!is_array($item) || !is_string($item['parameter_code'] ?? null) || !array_key_exists('value', $item)) {
                throw new DomainException('The MP3 Player feature contains an invalid parameter entry.',);
            }

            $code = $item['parameter_code'];

            if (array_key_exists($code, $parameters)) {
                throw new DomainException(sprintf('The MP3 Player parameter "%s" is duplicated.', $code,));
            }

            $parameters[$code] = $item['value'];
        }

        return $parameters;
    }

    /**
     * Retrieves a required non-empty string parameter.
     *
     * @param array<string, mixed> $parameters
     */
    private function requiredString(array $parameters, string $code,): string {
        $value = $parameters[$code] ?? null;

        if (!is_string($value) || trim($value) === '') {
            throw new DomainException(sprintf('The MP3 Player parameter "%s" must be a non-empty string.', $code,));
        }

        return trim($value);
    }

    /**
     * Validates the configured SD Server IP address.
     */
    private function assertValidServerIp(string $serverIp): void
    {
        if (filter_var($serverIp, FILTER_VALIDATE_IP) === false) {
            throw new DomainException('The MP3 Player SD_SERVER_IP parameter must contain a valid IP address.',);
        }
    }

    /**
     * Validates and normalizes the HTTP server port.
     */
    private function requiredPort(mixed $value): int
    {
        if (!is_int($value) && !(is_string($value) && preg_match('/^[0-9]+$/D', $value) === 1)) {
            throw new DomainException('The MP3 Player SD_SERVER_PORT parameter must be an integer.',);
        }

        $port = filter_var(
            $value,
            FILTER_VALIDATE_INT,
            [
                'options' => [
                    'min_range' => 1,
                    'max_range' => 65535,
                ],
            ],
        );

        if ($port === false) {
            throw new DomainException('The MP3 Player SD_SERVER_PORT parameter must be between 1 and 65535.',);
        }

        return $port;
    }

    /**
     * Validates an absolute HTTP path or music directory.
     */
    private function assertValidPath(string $path, string $parameterCode,): void {

        if (preg_match('~^/[A-Za-z0-9_./-]+$~D', $path) !== 1) {
            throw new DomainException(sprintf('The MP3 Player parameter "%s" contains an invalid path.', $parameterCode,));
        }

        foreach (explode('/', ltrim($path, '/')) as $segment) {
            if ($segment === '.' || $segment === '..') {
                throw new DomainException(sprintf('The MP3 Player parameter "%s" contains an unsafe path segment.', $parameterCode,));
            }
        }
    }

    /**
     * Builds the generated C++ configuration header.
     *
     * @param array<string, string> $endpoints
     *
     * @throws JsonException
     */
    private function buildHeader(string $serverIp, int $serverPort, string $musicDirectory, array $endpoints,): string {

        $lines = [
            '#pragma once',
            '',
            '#include <cstdint>',
            '',
            'namespace OmniESP {',
            'namespace Features {',
            'namespace Mp3Player {',
            '',
            sprintf('inline constexpr char SD_SERVER_IP[] = %s;', $this->toCppString($serverIp),),
            sprintf('inline constexpr std::uint16_t SD_SERVER_PORT = %d;', $serverPort,),
            sprintf('inline constexpr char MUSIC_DIRECTORY[] = %s;', $this->toCppString($musicDirectory),), '',
        ];

        foreach ($endpoints as $code => $value) {
            $lines[] = sprintf('inline constexpr char %s[] = %s;', $code, $this->toCppString($value),);
        }

        $lines[] = '';
        $lines[] = '}';
        $lines[] = '}';
        $lines[] = '}';
        $lines[] = '';

        return implode("\n", $lines);
    }

    /**
     * Encodes a PHP string as a safe C++ string literal.
     *
     * @throws JsonException
     */
    private function toCppString(string $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,);
    }
}
