<?php

declare(strict_types=1);

namespace App\Modules\FeatureCatalog\Application\Service;

use App\Modules\FeatureCatalog\Domain\Entity\FeatureCategory;
use App\Modules\FeatureCatalog\Domain\Entity\FeatureDefinition;
use App\Modules\FeatureCatalog\Domain\Repository\FeatureCategoryRepositoryInterface;
use App\Modules\FeatureCatalog\Domain\Repository\FeatureDefinitionRepositoryInterface;

/**
 * Initializes the standard FeatureCatalog categories and feature definitions.
 *
 * Initialization is idempotent: existing records are reused and are never
 * overwritten. Newly created feature definitions remain in DRAFT until their
 * parameter definitions and compatibility requirements have been configured.
 */
final readonly class FeatureCatalogInitializationService
{
    /**
     * Creates the catalog initializer.
     */
    public function __construct(
        private FeatureCategoryRepositoryInterface $categoryRepository,
        private FeatureDefinitionRepositoryInterface $featureRepository,
    ) {
    }

    /**
     * Creates any missing standard categories and feature definitions.
     *
     * @return array{
     *     categories_created: int,
     *     categories_existing: int,
     *     features_created: int,
     *     features_existing: int
     * }
     */
    public function initialize(): array
    {
        $categoriesCreated = 0;
        $categoriesExisting = 0;
        $featuresCreated = 0;
        $featuresExisting = 0;

        $categoryDefinitions = [
            [
                'code' => 'AUDIO',
                'name' => 'Audio',
                'description' => 'Audio playback, streaming and audio processing features.',
                'position' => 10,
            ],
            [
                'code' => 'SENSORS',
                'name' => 'Sensors',
                'description' => 'Sensor acquisition and sensor data processing features.',
                'position' => 20,
            ],
            [
                'code' => 'DISPLAY',
                'name' => 'Display',
                'description' => 'Display devices, interfaces and visual output features.',
                'position' => 30,
            ],
            [
                'code' => 'CONNECTIVITY',
                'name' => 'Connectivity',
                'description' => 'Network and communication connectivity features.',
                'position' => 40,
            ],
        ];

        $categories = [];

        foreach ($categoryDefinitions as $definition) {
            $category = $this->categoryRepository->findByCode($definition['code']);

            if ($category !== null) {
                ++$categoriesExisting;
                $categories[$definition['code']] = $category;
                continue;
            }

            $category = new FeatureCategory(
                code: $definition['code'],
                name: $definition['name'],
                description: $definition['description'],
                position: $definition['position'],
            );

            $this->categoryRepository->save($category);

            ++$categoriesCreated;
            $categories[$definition['code']] = $category;
        }

        $featureDefinitions = [
            [
                'code' => 'INTERNET_RADIO',
                'name' => 'Internet Radio',
                'description' => 'Receives and plays audio streams from Internet radio stations.',
                'category' => 'AUDIO',
            ],
            [
                'code' => 'MP3_PLAYER',
                'name' => 'MP3 Player',
                'description' => 'Plays MP3 audio files from supported storage sources, including a network-connected SD Server.',
                'category' => 'AUDIO',
            ],
            [
                'code' => 'SENSOR_ACQUISITION',
                'name' => 'Sensor Acquisition',
                'description' => 'Acquires and processes data from one or more connected sensors.',
                'category' => 'SENSORS',
            ],
            [
                'code' => 'DISPLAY_MANAGEMENT',
                'name' => 'Display Management',
                'description' => 'Manages display hardware and visual information output.',
                'category' => 'DISPLAY',
            ],
            [
                'code' => 'NETWORK_CONNECTIVITY',
                'name' => 'Network Connectivity',
                'description' => 'Provides network connectivity and communication capabilities.',
                'category' => 'CONNECTIVITY',
            ],
        ];

        foreach ($featureDefinitions as $definition) {
            $feature = $this->featureRepository->findByCode($definition['code']);

            if ($feature !== null) {
                ++$featuresExisting;
                continue;
            }

            $categoryCode = $definition['category'];
            $category = $categories[$categoryCode];

            $feature = new FeatureDefinition(
                code: $definition['code'],
                name: $definition['name'],
                category: $category,
                description: $definition['description'],
            );

            $this->featureRepository->save($feature);

            ++$featuresCreated;
        }

        return [
            'categories_created' => $categoriesCreated,
            'categories_existing' => $categoriesExisting,
            'features_created' => $featuresCreated,
            'features_existing' => $featuresExisting,
        ];
    }
}
