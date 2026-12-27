<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Application\Contract;

use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationSnapshot;

/**
 * Provides an immutable snapshot of the project and device inputs
 * required for firmware generation.
 *
 * The implementation coordinates read-only integrations with the
 * Project, ProjectConfiguration, Device, Hardware, and PlatformCatalog
 * modules.
 */
interface FirmwareGenerationContextProviderInterface
{
    /**
     * Creates the generation snapshot for a project device.
     *
     * @throws \DomainException When the project or device cannot be used
     *                          for firmware generation.
     */
    public function createSnapshot(string $projectId, string $deviceId): FirmwareGenerationSnapshot;
}
