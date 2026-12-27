<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Application\Contract;

use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationConfiguration;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationSnapshot;
use App\Modules\Firmware\Domain\ValueObject\FirmwareSourceFile;

/**
 * Generates source files for one selected firmware feature.
 *
 * Implementations must inspect only the supplied immutable snapshot and
 * must not access FeatureCatalog or ProjectConfiguration repositories.
 */
interface FirmwareFeatureSourceGeneratorInterface
{
    /**
     * Returns whether this generator handles the supplied feature snapshot.
     *
     * @param array<string, mixed> $feature Feature data from the generation snapshot.
     */
    public function supports(array $feature): bool;

    /**
     * Generates source files for one selected feature.
     *
     * @param array<string, mixed> $feature Feature data from the generation snapshot.
     * @param FirmwareGenerationConfiguration $configuration Target generation configuration.
     * @param FirmwareGenerationSnapshot $snapshot Complete immutable generation snapshot.
     *
     * @return iterable<FirmwareSourceFile>
     */
    public function generate(array $feature, FirmwareGenerationConfiguration $configuration, FirmwareGenerationSnapshot $snapshot,): iterable;
}
