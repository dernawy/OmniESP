<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Application\Contract;

use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationConfiguration;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationSnapshot;
use App\Modules\Firmware\Domain\ValueObject\FirmwareSourceFile;

/**
 * Defines the contract for generating firmware source files.
 *
 * Implementations belong to the Firmware infrastructure generation layer.
 *
 * A generator produces source files only. It must not compile firmware,
 * deploy firmware, or execute arbitrary commands supplied by project data.
 */
interface FirmwareSourceGeneratorInterface
{
    /**
     * Generates source files for the requested firmware target.
     *
     * The configuration identifies the target platform and trusted
     * toolchain/framework choices. The snapshot contains the immutable
     * project and device configuration used for reproducible generation.
     *
     * @return iterable<FirmwareSourceFile>
     *
     * @throws \RuntimeException When source generation fails.
     */
    public function generate(FirmwareGenerationConfiguration $configuration, FirmwareGenerationSnapshot $snapshot): iterable;
}
