<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Infrastructure\Generation\Generator;

use App\Modules\Firmware\Application\Contract\FirmwareFeatureSourceGeneratorInterface;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationConfiguration;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationSnapshot;
use App\Modules\Firmware\Domain\ValueObject\FirmwareSourceFile;

/**
 * Routes each selected feature to its unique compatible source generator.
 */
final readonly class FirmwareFeatureSourceGeneratorRouter
{
    /**
     * @param iterable<FirmwareFeatureSourceGeneratorInterface> $generators
     */
    public function __construct(private iterable $generators,) {
    }

    /**
     * Generates source files for all features in the snapshot.
     *
     * @return iterable<FirmwareSourceFile>
     */
    public function generate(FirmwareGenerationConfiguration $configuration, FirmwareGenerationSnapshot $snapshot,): iterable {

        $snapshotData = $snapshot->toArray();
        $features = $snapshotData['features'] ?? [];

        if (!is_array($features) || !array_is_list($features)) {
            throw new \DomainException('The firmware generation snapshot must contain a list of features.',);
        }

        $generatedPaths = [];

        foreach ($features as $feature) {
            if (!is_array($feature)) {

                throw new \DomainException('Each firmware feature snapshot entry must be an array.',);
            }

            $selectedGenerator = null;

            foreach ($this->generators as $generator) {

                if (!$generator instanceof FirmwareFeatureSourceGeneratorInterface) {

                    throw new \LogicException('Every feature generator must implement FirmwareFeatureSourceGeneratorInterface.',);
                }

                if (!$generator->supports($feature)) {
                    continue;
                }

                if ($selectedGenerator !== null) {
                    throw new \LogicException('Multiple feature generators support the same feature.',);
                }

                $selectedGenerator = $generator;
            }

            if ($selectedGenerator === null) {
                throw new \DomainException(sprintf('No firmware source generator supports feature "%s".', (string) ($feature['feature_code'] ?? $feature['feature_definition_id'] ?? 'unknown'),),);
            }

            foreach ($selectedGenerator->generate($feature, $configuration, $snapshot,) as $sourceFile) {

                if (!$sourceFile instanceof FirmwareSourceFile) {
                    throw new \UnexpectedValueException('Feature generators must yield FirmwareSourceFile instances.',);
                }

                $path = $sourceFile->getPath();

                if (isset($generatedPaths[$path])) {
                    throw new \DomainException(sprintf('Multiple feature generators produced the same source path "%s".', $path,),);
                }

                $generatedPaths[$path] = true;

                yield $sourceFile;
            }
        }
    }
}
