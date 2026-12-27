<?php


declare(strict_types=1);

namespace App\Modules\Firmware\Application\Contract;

use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationConfiguration;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationSnapshot;
use App\Modules\Firmware\Domain\ValueObject\FirmwareSourceFile;

/**
 * Contract implemented by a generator dedicated to a firmware target.
 *
 * Each implementation is responsible for generating source files for
 * the target platforms and configurations it explicitly supports.
 */
interface FirmwareTargetSourceGeneratorInterface
{
    /**
     * Determines whether this generator supports the supplied configuration.
     *
     * @param FirmwareGenerationConfiguration $configuration Generation configuration.
     *
     * @return bool True when this generator supports the configuration.
     */
    public function supports(FirmwareGenerationConfiguration $configuration,): bool;

    /**
     * Generates source files for the supplied immutable configuration snapshot.
     *
     * Implementations must yield FirmwareSourceFile instances and should
     * periodically yield files so the generation worker can renew its lease.
     *
     * @param FirmwareGenerationConfiguration $configuration Generation configuration.
     * @param FirmwareGenerationSnapshot $snapshot Immutable generation snapshot.
     *
     * @return iterable<FirmwareSourceFile> Generated source files.
     */
    public function generate(FirmwareGenerationConfiguration $configuration, FirmwareGenerationSnapshot $snapshot,): iterable;
}
