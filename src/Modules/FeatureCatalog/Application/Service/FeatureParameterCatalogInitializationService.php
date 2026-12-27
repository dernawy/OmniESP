<?php

declare(strict_types=1);

namespace App\Modules\FeatureCatalog\Application\Service;

use App\Modules\FeatureCatalog\Domain\Entity\FeatureDefinition;
use App\Modules\FeatureCatalog\Domain\Enum\FeatureParameterDataType;
use App\Modules\FeatureCatalog\Domain\Repository\FeatureDefinitionRepositoryInterface;
use App\Modules\FeatureCatalog\Domain\Repository\FeatureParameterDefinitionRepositoryInterface;
use DomainException;
use JsonException;

/**
 * Initializes the standard parameters required by the initial firmware features.
 *
 * Existing parameter definitions are preserved. Missing definitions are created
 * through FeatureParameterDefinitionManagementService so that normal domain
 * validation and repository persistence are applied.
 */
final readonly class FeatureParameterCatalogInitializationService
{
    /**
     * @param FeatureDefinitionRepositoryInterface $featureRepository
     * @param FeatureParameterDefinitionRepositoryInterface $parameterRepository
     * @param FeatureParameterDefinitionManagementService $parameterManagementService
     */
    public function __construct(private FeatureDefinitionRepositoryInterface $featureRepository, private FeatureParameterDefinitionRepositoryInterface $parameterRepository, private FeatureParameterDefinitionManagementService $parameterManagementService,) {
    }

    /**
     * Creates the initial Internet Radio and MP3 Player parameter definitions.
     *
     * @return array{
     *     parameters_created: int,
     *     parameters_existing: int
     * }
     *
     * @throws DomainException When a required feature definition does not exist.
     * @throws JsonException When parameter configuration cannot be encoded.
     */
    public function initialize(): array
    {
        $created = 0;
        $existing = 0;

        $definitions = [
            [
                'feature_code' => 'INTERNET_RADIO',
                'parameters' => [
                    [
                        'code' => 'STREAM_URL',
                        'name' => 'Stream URL',
                        'dataType' => FeatureParameterDataType::URL,
                        'isRequired' => true,
                        'description' => 'HTTP or HTTPS URL of the Internet Radio audio stream.',
                        'validationRules' => [
                            'maxLength' => 2048,
                        ],
                        'position' => 10,
                    ],
                ],
            ],
            [
                'feature_code' => 'MP3_PLAYER',
                'parameters' => [
                    [
                        'code' => 'SD_SERVER_IP',
                        'name' => 'SD Server Host',
                        'dataType' => FeatureParameterDataType::STRING,
                        'isRequired' => true,
                        'description' => 'IP address or hostname of the SD Server ESP32.',
                        'validationRules' => [
                            'minLength' => 1,
                            'maxLength' => 253,
                        ],
                        'position' => 10,
                    ],
                    [
                        'code' => 'SD_SERVER_PORT',
                        'name' => 'SD Server HTTP Port',
                        'dataType' => FeatureParameterDataType::INTEGER,
                        'isRequired' => true,
                        'defaultValue' => 80,
                        'description' => 'HTTP port exposed by the SD Server.',
                        'validationRules' => [
                            'minimum' => 1,
                            'maximum' => 65535,
                        ],
                        'position' => 20,
                    ],
                    [
                        'code' => 'MUSIC_DIRECTORY',
                        'name' => 'Music Directory',
                        'dataType' => FeatureParameterDataType::STRING,
                        'isRequired' => true,
                        'defaultValue' => '/Music',
                        'description' => 'Music directory on the SD card.',
                        'validationRules' => [
                            'minLength' => 1,
                            'maxLength' => 255,
                            'pattern' => '~^/[A-Za-z0-9_./-]+$~',
                        ],
                        'position' => 30,
                    ],
                    [
                        'code' => 'API_FILE_ENDPOINT',
                        'name' => 'MP3 File Endpoint',
                        'dataType' => FeatureParameterDataType::STRING,
                        'isRequired' => true,
                        'defaultValue' => '/mp3',
                        'description' => 'HTTP endpoint used to retrieve an MP3 file. The song path is passed using the song query parameter.',
                        'validationRules' => [
                            'minLength' => 1,
                            'maxLength' => 128,
                            'pattern' => '~^/[A-Za-z0-9_/-]+$~',
                        ],
                        'position' => 40,
                    ],
                    [
                        'code' => 'API_LIST_ENDPOINT',
                        'name' => 'Music List Endpoint',
                        'dataType' => FeatureParameterDataType::STRING,
                        'isRequired' => true,
                        'defaultValue' => '/music/list',
                        'description' => 'HTTP endpoint used to list music files.',
                        'validationRules' => [
                            'minLength' => 1,
                            'maxLength' => 128,
                            'pattern' => '~^/[A-Za-z0-9_/-]+$~',
                        ],
                        'position' => 50,
                    ],
                    [
                        'code' => 'API_OPEN_ENDPOINT',
                        'name' => 'Music Open Endpoint',
                        'dataType' => FeatureParameterDataType::STRING,
                        'isRequired' => true,
                        'defaultValue' => '/music/open',
                        'description' => 'HTTP endpoint used to open a music resource.',
                        'validationRules' => [
                            'minLength' => 1,
                            'maxLength' => 128,
                            'pattern' => '~^/[A-Za-z0-9_/-]+$~',
                        ],
                        'position' => 60,
                    ],
                    [
                        'code' => 'API_CLOSE_ENDPOINT',
                        'name' => 'Music Close Endpoint',
                        'dataType' => FeatureParameterDataType::STRING,
                        'isRequired' => true,
                        'defaultValue' => '/music/close',
                        'description' => 'HTTP endpoint used to close a music resource.',
                        'validationRules' => [
                            'minLength' => 1,
                            'maxLength' => 128,
                            'pattern' => '~^/[A-Za-z0-9_/-]+$~',
                        ],
                        'position' => 70,
                    ],
                    [
                        'code' => 'API_STATUS_ENDPOINT',
                        'name' => 'Music Status Endpoint',
                        'dataType' => FeatureParameterDataType::STRING,
                        'isRequired' => true,
                        'defaultValue' => '/music/status',
                        'description' => 'HTTP endpoint used to retrieve music playback status.',
                        'validationRules' => [
                            'minLength' => 1,
                            'maxLength' => 128,
                            'pattern' => '~^/[A-Za-z0-9_/-]+$~',
                        ],
                        'position' => 80,
                    ],
                    [
                        'code' => 'API_SERVER_STATUS_ENDPOINT',
                        'name' => 'Server Status Endpoint',
                        'dataType' => FeatureParameterDataType::STRING,
                        'isRequired' => true,
                        'defaultValue' => '/status',
                        'description' => 'HTTP endpoint used to check SD Server status.',
                        'validationRules' => [
                            'minLength' => 1,
                            'maxLength' => 128,
                            'pattern' => '~^/[A-Za-z0-9_/-]+$~',
                        ],
                        'position' => 90,
                    ],
                ],
            ],
        ];

        foreach ($definitions as $definition) {
            $feature = $this->featureRepository->findByCode(
                $definition['feature_code'],
            );

            if (!$feature instanceof FeatureDefinition) {
                throw new DomainException(sprintf('Feature definition "%s" was not found. Initialize the FeatureCatalog first.', $definition['feature_code'],));
            }

            foreach ($definition['parameters'] as $parameter) {
                $this->initializeParameter($feature, $parameter, $created, $existing);
            }
        }

        return [
            'parameters_created' => $created,
            'parameters_existing' => $existing,
        ];
    }

    /**
     * Creates one parameter only when its code does not already exist.
     *
     * @param array{
     *     code: string,
     *     name: string,
     *     dataType: FeatureParameterDataType,
     *     isRequired: bool,
     *     description: string,
     *     validationRules: array<string, int|string>,
     *     position: int,
     *     defaultValue?: int|string
     * } $parameter
     * @throws JsonException
     */
    private function initializeParameter(FeatureDefinition $feature, array $parameter, int &$created, int &$existing,): void {

        if ($this->parameterRepository->findByFeatureAndCode($feature, $parameter['code'],) !== null) {
            ++$existing;
            return;
        }

        $data = [
            'code' => $parameter['code'],
            'name' => $parameter['name'],
            'dataType' => $parameter['dataType'],
            'isRequired' => $parameter['isRequired'],
            'description' => $parameter['description'],
            'validationRulesJson' => json_encode($parameter['validationRules'], JSON_THROW_ON_ERROR,),
            'allowedValuesJson' => '',
            'defaultValueJson' => array_key_exists('defaultValue', $parameter) ? json_encode($parameter['defaultValue'], JSON_THROW_ON_ERROR) : '',
            'position' => $parameter['position'],
            'isAdvanced' => false,
        ];

        $this->parameterManagementService->create($feature, $data);
        ++$created;
    }
}
