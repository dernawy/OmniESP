<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Infrastructure\Generation\Generator;

use App\Modules\Firmware\Application\Contract\FirmwareSourceGeneratorInterface;
use App\Modules\Firmware\Application\Contract\FirmwareTargetSourceGeneratorInterface;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationConfiguration;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationSnapshot;
use App\Modules\Firmware\Domain\ValueObject\FirmwareSourceFile;
use DomainException;
use LogicException;

/**
 * Coordinates target-specific and feature-specific firmware generation.
 *
 * It selects exactly one target generator, then merges its files with the
 * files produced by the feature generator router.
 */
final readonly class FirmwareSourceGeneratorRouter implements FirmwareSourceGeneratorInterface
{
    private FirmwareFeatureSourceGeneratorRouter $featureGeneratorRouter;

    /**
     * @param iterable<FirmwareTargetSourceGeneratorInterface> $generators
     *        Registered target-specific firmware generators.
     */
    public function __construct(private iterable $generators, ?FirmwareFeatureSourceGeneratorRouter $featureGeneratorRouter = null,) {
        $this->featureGeneratorRouter = $featureGeneratorRouter ?? new FirmwareFeatureSourceGeneratorRouter([]);
    }

    /**
     * Generates the target project and all selected feature source files.
     *
     * Both generation stages are executed immediately. The returned array
     * contains all generated files and duplicate paths are rejected.
     *
     * @return list<FirmwareSourceFile>
     *
     * @throws DomainException When no target generator supports the configuration.
     * @throws LogicException When multiple target generators support it,
     *                         a generator returns an invalid value, or paths collide.
     */
    public function generate(FirmwareGenerationConfiguration $configuration, FirmwareGenerationSnapshot $snapshot,): iterable {
        $selectedGenerator = $this->selectTargetGenerator($configuration);

        /** @var list<FirmwareSourceFile> $sourceFiles */
        $sourceFiles = [];

        /** @var array<string, true> $generatedPaths */
        $generatedPaths = [];

        foreach ($selectedGenerator->generate($configuration, $snapshot) as $sourceFile) {
            $this->assertValidSourceFile($sourceFile);
            $this->registerPath($sourceFile, $generatedPaths);

            $sourceFiles[] = $sourceFile;
        }

        foreach ($this->featureGeneratorRouter->generate($configuration, $snapshot) as $sourceFile) {
            $this->assertValidSourceFile($sourceFile);
            $this->registerPath($sourceFile, $generatedPaths);

            $sourceFiles[] = $sourceFile;
        }

        return $sourceFiles;
    }

    /**
     * Selects the unique target generator supporting the configuration.
     *
     * @throws DomainException When no generator supports the configuration.
     * @throws LogicException When multiple generators support the configuration
     *                         or a registered service has an invalid type.
     */
    private function selectTargetGenerator(FirmwareGenerationConfiguration $configuration,): FirmwareTargetSourceGeneratorInterface {
        $selectedGenerator = null;

        foreach ($this->generators as $generator) {
            if (!$generator instanceof FirmwareTargetSourceGeneratorInterface) {
                throw new LogicException('Every registered firmware generator must implement ' . FirmwareTargetSourceGeneratorInterface::class . '.',);
            }

            if (!$generator->supports($configuration)) {
                continue;
            }

            if ($selectedGenerator !== null) {
                throw new LogicException(sprintf('Multiple firmware generators support platform "%s" and target "%s".', $configuration->platformCode, $configuration->targetCode,));
            }

            $selectedGenerator = $generator;
        }

        if ($selectedGenerator === null) {
            throw new DomainException(sprintf('No firmware generator supports target "%s" on platform "%s".', $configuration->targetCode, $configuration->platformCode,));
        }

        return $selectedGenerator;
    }

    /**
     * Ensures a generator returned a valid source-file object.
     *
     * @throws LogicException When the returned value is not a FirmwareSourceFile.
     */
    private function assertValidSourceFile(mixed $sourceFile): void
    {
        if (!$sourceFile instanceof FirmwareSourceFile) {
            throw new LogicException('Firmware generators must return FirmwareSourceFile instances.',);
        }
    }

    /**
     * Registers a source path and prevents collisions between generators.
     *
     * @param array<string, true> $generatedPaths
     *
     * @throws LogicException When the path has already been generated.
     */
    private function registerPath(FirmwareSourceFile $sourceFile, array &$generatedPaths,): void {
        $path = $sourceFile->getPath();

        if (isset($generatedPaths[$path])) {
            throw new LogicException(sprintf('Multiple firmware generators produced the same source path "%s".', $path,));
        }

        $generatedPaths[$path] = true;
    }
}
