<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Infrastructure\Generation\Generator;

use App\Modules\Firmware\Application\Contract\FirmwareTargetSourceGeneratorInterface;
use App\Modules\Firmware\Domain\Enum\FirmwareTargetType;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationConfiguration;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationSnapshot;
use App\Modules\Firmware\Domain\ValueObject\FirmwareSourceFile;
use App\Modules\Firmware\Infrastructure\Generation\Generator\Esp32AudioUartConfigurationHeaderGenerator;
use App\Modules\Firmware\Domain\Catalog\Esp32ArduinoBuildFlagCatalog;
use DomainException;
use JsonException;

final readonly class Esp32ArduinoSourceGenerator implements FirmwareTargetSourceGeneratorInterface
{
    private const INTERNET_RADIO_FEATURE_CODE = 'INTERNET_RADIO';

    private const MP3_PLAYER_FEATURE_CODE = 'MP3_PLAYER';

    public function __construct(
        private Esp32UartConfigurationHeaderGenerator $uartConfigurationHeaderGenerator = new Esp32UartConfigurationHeaderGenerator(),
        private Esp32AudioUartConfigurationHeaderGenerator $audioUartConfigurationHeaderGenerator = new Esp32AudioUartConfigurationHeaderGenerator(),
        private Esp32AudioOutputSourceGenerator $audioOutputSourceGenerator = new Esp32AudioOutputSourceGenerator(),
        private Esp32FeatureRuntimeSourceGenerator $featureRuntimeSourceGenerator = new Esp32FeatureRuntimeSourceGenerator(),
        private Esp32AudioFeatureRuntimeSourceGenerator $audioFeatureRuntimeSourceGenerator = new Esp32AudioFeatureRuntimeSourceGenerator(),
        private Esp32AudioFeatureControllerSourceGenerator $audioFeatureControllerSourceGenerator = new Esp32AudioFeatureControllerSourceGenerator(),
    ) {
    }

    public function supports(FirmwareGenerationConfiguration $configuration): bool
    {
        return $configuration->targetType === FirmwareTargetType::MCU
            && strtolower($configuration->platformCode) === 'esp32'
            && strtolower($configuration->targetCode) === 'esp32'
            && strtolower($configuration->toolchainCode) === 'platformio'
            && strtolower($configuration->frameworkCode) === 'arduino';
    }

    /**
     * Generates the base ESP32 Arduino project and feature header includes.
     *
     * @return iterable<FirmwareSourceFile>
     *
     * @throws DomainException When the snapshot or board configuration is invalid.
     * @throws JsonException When the manifest cannot be encoded.
     */
    public function generate(FirmwareGenerationConfiguration $configuration, FirmwareGenerationSnapshot $snapshot,): iterable {

        $audioFeatureEnabled = $this->hasAudioFeature($snapshot);

        if ($audioFeatureEnabled) {
            $this->assertAudioLibrarySelected($snapshot);
        }

        $platformVersion = $this->resolvePlatformVersion($configuration);
        $flashCapacityMb = $this->resolveFlashCapacityMb($configuration);
        $flashMode = $this->resolveFlashMode($configuration);
        $flashFrequency = $this->resolveFlashFrequency($configuration);
        $monitorSpeed = $this->resolveMonitorSpeed($configuration);

        $partitionTable = $configuration->partitionTable;

        if ($partitionTable === null) {
            throw new DomainException('The immutable firmware configuration does not contain a partition table.',);
        }

        $maximumApplicationPartitionBytes =
            $configuration->options['maximum_application_partition_bytes'] ?? null;

        if (!is_int($maximumApplicationPartitionBytes) || $maximumApplicationPartitionBytes < 1 || $maximumApplicationPartitionBytes > $flashCapacityMb * 1024 * 1024) {
            throw new DomainException('The immutable firmware configuration does not contain a valid maximum application partition size.',);
        }


        $projectConfiguration = [
            'platform' => 'espressif32@' . $platformVersion,
            'board' => $this->resolveBoard($configuration),
            'board_build.flash_mode' => $flashMode,
            'board_build.f_flash' => $flashFrequency,
            'board_build.flash_size' => $flashCapacityMb . 'MB',
            'board_build.partitions' => 'omni-partitions.csv',
            'board_upload.maximum_size' => $maximumApplicationPartitionBytes,
            'framework' => 'arduino',
            'monitor_speed' => $monitorSpeed,
        ];

        $platformIo = "[platformio]\n";
        $platformIo .= "lib_dir = lib\n\n";
        $platformIo .= sprintf("[env:%s]\n", $this->resolveBuildEnvironment($configuration),);

        foreach ($projectConfiguration as $key => $value) {
            $platformIo .= sprintf("%s = %s\n", $key, is_int($value) ? (string) $value : $value,);
        }

        $platformIo .= "build_flags =\n";

        foreach (Esp32ArduinoBuildFlagCatalog::managedArguments($flashCapacityMb) as $argument) {
            $platformIo .= '    ' . $argument . "\n";
        }

        $boardMcu = $configuration->options['board_mcu'] ?? null;
        $boardMcu = is_string($boardMcu) ? $boardMcu : null;

        $selectedBuildFlagArguments = Esp32ArduinoBuildFlagCatalog::argumentsForSelection($configuration->buildFlags, $boardMcu,);

        foreach ($selectedBuildFlagArguments as $argument) {
            $platformIo .= '    ' . $argument . "\n";
        }

        $customBuildFlagArguments = Esp32ArduinoBuildFlagCatalog::argumentsForCustomFlags(
            $configuration->customBuildFlags,
            $configuration->buildFlags,
        );

        foreach ($customBuildFlagArguments as $argument) {
            $platformIo .= '    ' . $argument . "\n";
        }

        $platformIo .= "    -Iinclude\n";

        $audioTransportEnabled = $this->audioOutputSourceGenerator->isMasterSender($snapshot);

        $featureIncludes = $this->buildFeatureIncludes($snapshot, $audioTransportEnabled,);

        $audioTransportInclude = $audioTransportEnabled ? "#include <omni/audio/audio_transport.hpp>\n" : '';

        $audioTransportSetup = $audioTransportEnabled ? "    if (!OmniESP::Audio::beginAudioTransport()) {\n" . "        Serial.println(\"Audio UART initialization failed.\");\n" . "    }\n" : '';

        $audioFeatureControllerInclude = $audioFeatureEnabled ? "#include <omni/features/audio_feature_controller.hpp>\n" : '';

        $audioFeatureControllerSetup = $audioFeatureEnabled ? "    if (!OmniESP::Features::audioFeatureController().begin()) {\n" . "        Serial.println(\"Audio feature initialization failed.\");\n" . "    }\n" : '';

        $audioFeatureControllerUpdate = $audioFeatureEnabled ? "    OmniESP::Features::audioFeatureController().update();\n" : '';


        $mainSource = str_replace(
            [
                '{{FEATURE_INCLUDES}}',
                '{{AUDIO_TRANSPORT_INCLUDE}}',
                '{{AUDIO_TRANSPORT_SETUP}}',
                '{{AUDIO_FEATURE_CONTROLLER_INCLUDE}}',
                '{{AUDIO_FEATURE_CONTROLLER_SETUP}}',
                '{{AUDIO_FEATURE_CONTROLLER_UPDATE}}',
                '{{MONITOR_SPEED}}',
            ],
            [
                $featureIncludes,
                $audioTransportInclude,
                $audioTransportSetup,
                $audioFeatureControllerInclude,
                $audioFeatureControllerSetup,
                $audioFeatureControllerUpdate,
                (string) $monitorSpeed,
            ],
            <<<'CPP'
            #include <Arduino.h>
            #include <omni/communication/uart_config.hpp>
            {{FEATURE_INCLUDES}}
            {{AUDIO_TRANSPORT_INCLUDE}}
            {{AUDIO_FEATURE_CONTROLLER_INCLUDE}}

            /**
             * Initializes the ESP32 firmware.
             */
            void setup()
            {
                Serial.begin({{MONITOR_SPEED}});
            {{AUDIO_TRANSPORT_SETUP}}
            {{AUDIO_FEATURE_CONTROLLER_SETUP}}
            }

            /**
             * Main firmware execution loop.
             */
            void loop()
            {
            {{AUDIO_FEATURE_CONTROLLER_UPDATE}}
                delay(10);
            }
            CPP,
        );

        $snapshotData = $snapshot->toArray();

        $manifest = [
            'generator' => 'omni-esp-esp32-arduino',
            'generator_version' => '1.0.0',
            'target_type' => $configuration->targetType->value,
            'platform_code' => $configuration->platformCode,
            'target_code' => $configuration->targetCode,
            'toolchain_code' => $configuration->toolchainCode,
            'framework_code' => $configuration->frameworkCode,
            'project_id' => $snapshotData['project_id'] ?? null,
            'device_id' => $snapshotData['device_id'] ?? null,
            'snapshot_checksum' => $snapshot->getChecksum(),
            'communications' => $this->buildCommunicationManifest($snapshot),
            'libraries' => $this->buildLibraryManifest($snapshot),
            'partition_table' => [
                'mode' => $partitionTable->mode,
                'filename' => 'omni-partitions.csv',
                'sha256' => $partitionTable->sha256,
                'maximum_application_partition_bytes' => $maximumApplicationPartitionBytes,
            ],
        ];

        yield new FirmwareSourceFile('platformio.ini', $platformIo);

        // TEMPORARY test fixture until partition configuration is implemented in the UI.
        yield new FirmwareSourceFile('omni-partitions.csv', $partitionTable->content,);

        yield new FirmwareSourceFile('src/main.cpp', $mainSource . "\n",);

        yield new FirmwareSourceFile('omni-firmware-manifest.json', json_encode($manifest, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,) . "\n",);

        yield $this->uartConfigurationHeaderGenerator->generate($snapshot);

        if ($audioFeatureEnabled) {
            yield $this->audioUartConfigurationHeaderGenerator->generate($snapshot,);
        }

        if ($audioTransportEnabled) {
            foreach ($this->audioOutputSourceGenerator->generate($snapshot) as $audioSourceFile) {
                yield $audioSourceFile;
            }
        }

        foreach ($this->featureRuntimeSourceGenerator->generate($configuration, $snapshot,) as $runtimeSourceFile) {
            yield $runtimeSourceFile;
        }

        foreach ($this->audioFeatureRuntimeSourceGenerator->generate($configuration, $snapshot,) as $featureRuntimeSourceFile) {
            yield $featureRuntimeSourceFile;
        }

        if ($audioFeatureEnabled) {
            foreach ($this->audioFeatureControllerSourceGenerator->generate($configuration, $snapshot,) as $controllerSourceFile) {
                yield $controllerSourceFile;
            }
        }
    }

    /**
     * Ensures audio-enabled firmware has exactly one selected custom
     * ESP32-audioI2S library containing its public header and implementation.
     *
     * Only libraries already present in the immutable generation snapshot
     * are considered. No latest-version lookup or external dependency
     * resolution is performed here.
     *
     * @throws DomainException When the required custom library is missing,
     *                         ambiguous, or has an invalid file structure.
     */
    private function assertAudioLibrarySelected(FirmwareGenerationSnapshot $snapshot,): void {

        $data = $snapshot->toArray();
        $libraries = $data['libraries'] ?? [];

        if (!is_array($libraries) || !array_is_list($libraries)) {
            throw new DomainException('The firmware snapshot selected libraries must be a list.',);
        }

        $matchingLibraries = [];

        foreach ($libraries as $library) {

            if (!is_array($library)) {
                throw new DomainException('The firmware snapshot contains an invalid selected-library entry.',);
            }

            $files = $library['files'] ?? null;

            if (!is_array($files) || !array_is_list($files)) {
                throw new DomainException('The selected custom library contains an invalid file list.',);
            }

            $audioHeaderDirectory = null;
            $audioImplementationDirectory = null;

            foreach ($files as $file) {

                if (!is_array($file)) {
                    throw new DomainException('The selected custom library contains invalid file metadata.',);
                }

                $path = $file['path'] ?? null;

                if (!is_string($path) || trim($path) === '' || str_contains($path, "\0")) {
                    throw new DomainException('The selected custom library contains an invalid file path.',);
                }

                $normalizedPath = str_replace('\\', '/', $path);
                $basename = strtolower(basename($normalizedPath));
                $directory = strtolower(dirname($normalizedPath));

                if ($basename === 'audio.h') {
                    $audioHeaderDirectory = $directory;
                }

                if ($basename === 'audio.cpp') {
                    $audioImplementationDirectory = $directory;
                }
            }

            // Audio.h and Audio.cpp must belong to the same directory.
            if ($audioHeaderDirectory !== null && $audioImplementationDirectory !== null && $audioHeaderDirectory === $audioImplementationDirectory) {
                $libraryId = $library['library_id'] ?? null;
                $versionId = $library['version_id'] ?? null;

                if (!is_string($libraryId) || trim($libraryId) === '' || !is_string($versionId) || trim($versionId) === '') {
                    throw new DomainException('The selected ESP32-audioI2S library has invalid version identity.',);
                }

                $matchingLibraries[] = ['library_id' => $libraryId, 'version_id' => $versionId,];
            }
        }

        if ($matchingLibraries === []) {
            throw new DomainException(
                'Audio-enabled firmware requires a project-selected custom '
                . 'ESP32-audioI2S library version containing Audio.h and Audio.cpp '
                . 'in the same directory. Upload the modified library and select '
                . 'its version for this project before generating firmware.',
            );
        }

        if (count($matchingLibraries) > 1) {
            throw new DomainException(
                'Multiple selected custom libraries contain ESP32-audioI2S. '
                . 'Select only one ESP32-audioI2S library version.',
            );
        }
    }

    /**
     * Builds the public manifest for project-selected uploaded libraries.
     *
     * Internal storage paths are deliberately excluded.
     *
     * @return list<array{
     *     library_id: string,
     *     library_name: string,
     *     version_id: string,
     *     version: string,
     *     archive_sha256: string,
     *     target_directory: string,
     *     files: list<array{path: string, size: int, sha256: string}>
     * }>
     */
    private function buildLibraryManifest(FirmwareGenerationSnapshot $snapshot): array
    {
        $data = $snapshot->toArray();
        $libraries = $data['libraries'] ?? [];

        if (!is_array($libraries) || !array_is_list($libraries)) {
            throw new DomainException('The generation snapshot libraries must be a list.');
        }

        $manifest = [];

        foreach ($libraries as $library) {
            if (!is_array($library)) {
                throw new DomainException('The generation snapshot contains an invalid library entry.');
            }

            $libraryId = $library['library_id'] ?? null;
            $libraryName = $library['library_name'] ?? null;
            $versionId = $library['version_id'] ?? null;
            $version = $library['version'] ?? null;
            $archiveChecksum = $library['archive_sha256'] ?? null;
            $files = $library['files'] ?? null;

            if (
                !is_string($libraryId)
                || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/iD', $libraryId) !== 1
                || !is_string($libraryName)
                || trim($libraryName) === ''
                || !is_string($versionId)
                || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/iD', $versionId) !== 1
                || !is_string($version)
                || trim($version) === ''
                || !is_string($archiveChecksum)
                || preg_match('/^[a-f0-9]{64}$/D', $archiveChecksum) !== 1
                || !is_array($files)
                || !array_is_list($files)
            ) {
                throw new DomainException('The generation snapshot contains invalid library metadata.');
            }

            $validatedFiles = [];

            foreach ($files as $file) {
                if (!is_array($file)) {
                    throw new DomainException('The generation snapshot contains invalid library file metadata.');
                }

                $path = $file['path'] ?? null;
                $size = $file['size'] ?? null;
                $checksum = $file['sha256'] ?? null;

                if (
                    !is_string($path)
                    || !is_int($size)
                    || $size < 0
                    || $size > 25 * 1024 * 1024
                    || !is_string($checksum)
                    || preg_match('/^[a-f0-9]{64}$/D', $checksum) !== 1
                ) {
                    throw new DomainException('The generation snapshot contains invalid library file metadata.');
                }

                $validatedFiles[] = [
                    'path' => $path,
                    'size' => $size,
                    'sha256' => $checksum,
                ];
            }

            $manifest[] = [
                'library_id' => strtolower($libraryId),
                'library_name' => $libraryName,
                'version_id' => strtolower($versionId),
                'version' => $version,
                'archive_sha256' => $archiveChecksum,
                'target_directory' => 'lib/omni-user-' . strtolower($libraryId),
                'files' => $validatedFiles,
            ];
        }

        return $manifest;
    }

    /**
     * Builds the includes for all supported selected features.
     *
     * @throws DomainException When the feature list has an invalid structure.
     */
    private function buildFeatureIncludes(
        FirmwareGenerationSnapshot $snapshot,
        bool $audioTransportEnabled = false,
    ): string {
        $snapshotData = $snapshot->toArray();
        $features = $snapshotData['features'] ?? [];

        if (!is_array($features) || !array_is_list($features)) {
            throw new DomainException('The generation snapshot features must be a list.');
        }

        $includes = [];

        foreach ($features as $feature) {
            if (!is_array($feature)) {
                throw new DomainException('The generation snapshot contains an invalid feature entry.');
            }

            $featureCode = $feature['feature_code'] ?? null;

            if (!is_string($featureCode)) {
                throw new DomainException('The generation snapshot contains a feature without a valid feature code.');
            }

            switch ($featureCode) {
                case self::INTERNET_RADIO_FEATURE_CODE:
                    $includes['internet_radio'] =
                        '#include <omni/features/internet_radio_config.hpp>';
                    break;

                case self::MP3_PLAYER_FEATURE_CODE:
                    $includes['mp3_player'] =
                        '#include <omni/features/mp3_player_config.hpp>';
                    break;
            }
        }

        if ($audioTransportEnabled) {
            $includes['audio_transport'] = '#include <omni/audio/audio_transport.hpp>';
            $includes['audio_engine'] = '#include <omni/audio/audio_engine.hpp>';
        }

        if ($includes === []) {
            return '';
        }

        return implode("\n", array_values($includes)) . "\n";
    }

    /**
     * Extracts validated communication configuration for the firmware manifest.
     *
     * @return list<array{
     *     connection_id: string,
     *     remote_device_id: string,
     *     role: string,
     *     protocol: string,
     *     communication_mode: string,
     *     tx_pin: string,
     *     rx_pin: string,
     *     baud_rate: int,
     *     data_bits: int,
     *     parity: string,
     *     stop_bits: int
     * }>
     *
     * @throws DomainException When communication snapshot data is invalid.
     */
    private function buildCommunicationManifest(FirmwareGenerationSnapshot $snapshot): array
    {
        $snapshotData = $snapshot->toArray();
        $communications = $snapshotData['communications'] ?? [];

        if (!is_array($communications) || !array_is_list($communications)) {
            throw new DomainException('The generation snapshot communications must be a list.');
        }

        $manifest = [];

        foreach ($communications as $communication) {
            if (!is_array($communication)) {
                throw new DomainException('The generation snapshot contains an invalid communication entry.');
            }

            $stringFields = [
                'connection_id',
                'remote_device_id',
                'role',
                'protocol',
                'communication_mode',
                'tx_pin',
                'rx_pin',
                'parity',
            ];

            foreach ($stringFields as $field) {
                if (
                    !isset($communication[$field])
                    || !is_string($communication[$field])
                    || trim($communication[$field]) === ''
                ) {
                    throw new DomainException(
                        sprintf('The communication snapshot field "%s" is invalid.', $field),
                    );
                }
            }

            if (
                !in_array($communication['role'], ['source', 'target'], true)
                || !isset($communication['baud_rate'])
                || !is_int($communication['baud_rate'])
                || $communication['baud_rate'] < 1
                || !isset($communication['data_bits'])
                || !is_int($communication['data_bits'])
                || $communication['data_bits'] < 5
                || $communication['data_bits'] > 9
                || !isset($communication['stop_bits'])
                || !is_int($communication['stop_bits'])
                || !in_array($communication['stop_bits'], [1, 2], true)
            ) {
                throw new DomainException(
                    'The generation snapshot contains invalid UART communication settings.',
                );
            }

            $manifest[] = [
                'connection_id' => $communication['connection_id'],
                'remote_device_id' => $communication['remote_device_id'],
                'role' => $communication['role'],
                'protocol' => $communication['protocol'],
                'communication_mode' => $communication['communication_mode'],
                'tx_pin' => $communication['tx_pin'],
                'rx_pin' => $communication['rx_pin'],
                'baud_rate' => $communication['baud_rate'],
                'data_bits' => $communication['data_bits'],
                'parity' => $communication['parity'],
                'stop_bits' => $communication['stop_bits'],
            ];
        }

        return $manifest;
    }

    /**
     * Resolves the exact platform version captured in the immutable
     * generation configuration.
     */
    private function resolvePlatformVersion(FirmwareGenerationConfiguration $configuration,): string {

        $version = $configuration->options['platform_version'] ?? null;

        if (!is_string($version) || preg_match('/^(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9]*)(?:-[0-9A-Za-z.-]+)?(?:\+[0-9A-Za-z.-]+)?$/D', $version,) !== 1) {
            throw new DomainException('The immutable firmware configuration does not contain a valid PlatformIO platform version.',);
        }

        return $version;
    }

    /**
     * Resolves the physical flash capacity captured in the immutable
     * generation configuration.
     */
    private function resolveFlashCapacityMb(FirmwareGenerationConfiguration $configuration,): int {

        $capacity = $configuration->options['flash_capacity_mb'] ?? null;

        if (!is_int($capacity) || !in_array($capacity, [2, 4, 8, 16, 32, 64, 128], true)) {
            throw new DomainException('The immutable firmware configuration does not contain a supported physical flash capacity.',);
        }

        return $capacity;
    }

    /**
     * Resolves the flash mode captured in the immutable configuration.
     */
    private function resolveFlashMode(FirmwareGenerationConfiguration $configuration): string
    {
        $mode = $configuration->options['flash_mode'] ?? null;

        if (!is_string($mode) || !in_array($mode, ['qio', 'qout', 'dio', 'dout'], true)) {
            throw new DomainException(
                'The immutable firmware configuration does not contain a supported flash mode.',
            );
        }

        return $mode;
    }

    /**
     * Resolves the flash frequency captured in the immutable configuration.
     */
    private function resolveFlashFrequency(FirmwareGenerationConfiguration $configuration): string
    {
        $frequency = $configuration->options['flash_frequency'] ?? null;

        if (
            !is_string($frequency)
            || !in_array($frequency, ['80000000L', '40000000L', '26000000L', '20000000L'], true)
        ) {
            throw new DomainException(
                'The immutable firmware configuration does not contain a supported flash frequency.',
            );
        }

        return $frequency;
    }

    /**
     * Resolves the serial monitor speed captured in the immutable configuration.
     */
    private function resolveMonitorSpeed(FirmwareGenerationConfiguration $configuration): int
    {
        $speed = $configuration->options['monitor_speed'] ?? null;

        if (!is_int($speed) || $speed < 300 || $speed > 5_000_000) {
            throw new DomainException(
                'The immutable firmware configuration does not contain a valid serial monitor speed.',
            );
        }

        return $speed;
    }

    /**
     * Resolves the PlatformIO board identifier.
     *
     * @throws DomainException When the configured board identifier is invalid.
     */
    private function resolveBoard(FirmwareGenerationConfiguration $configuration): string
    {
        $board = $configuration->options['board'] ?? 'esp32';

        if (!is_string($board) || preg_match('/^[a-zA-Z0-9_-]{1,64}$/D', $board) !== 1) {
            throw new DomainException('The ESP32 PlatformIO board identifier is invalid.');
        }

        return $board;
    }

    /**
     * Resolves the selected PlatformIO environment name.
     *
     * @throws DomainException When the environment identifier is invalid.
     */
    private function resolveBuildEnvironment(FirmwareGenerationConfiguration $configuration): string
    {
        $environment = $configuration->options['build_environment'] ?? 'esp32';

        if (!is_string($environment) || preg_match('/^[a-zA-Z0-9_.-]{1,100}$/D', $environment) !== 1) {
            throw new DomainException('The PlatformIO build environment is invalid.');
        }

        return $environment;
    }
    /**
     * Determines whether the snapshot enables an audio feature.
     *
     * @throws DomainException When the feature list is invalid.
     */
    private function hasAudioFeature(FirmwareGenerationSnapshot $snapshot): bool
    {
        $data = $snapshot->toArray();
        $features = $data['features'] ?? [];

        if (!is_array($features) || !array_is_list($features)) {
            throw new DomainException('The generation snapshot features must be a list.');
        }

        foreach ($features as $feature) {
            if (!is_array($feature)) {
                throw new DomainException('The generation snapshot contains an invalid feature entry.');
            }

            $code = $feature['feature_code'] ?? null;

            if (!is_string($code)) {
                throw new DomainException('The generation snapshot contains a feature without a valid feature code.');
            }

            if (in_array(
                strtoupper(trim($code)),
                [
                    self::INTERNET_RADIO_FEATURE_CODE,
                    self::MP3_PLAYER_FEATURE_CODE,
                ],
                true,
            )) {
                return true;
            }
        }

        return false;
    }
}
