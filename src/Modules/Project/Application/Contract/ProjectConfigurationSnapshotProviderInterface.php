<?php

declare(strict_types=1);

namespace App\Modules\Project\Application\Contract;

/**
 * Provides a consistent snapshot of a project's feature configuration.
 *
 * The ProjectConfiguration module owns the actual configuration data.
 * Project receives a plain-data snapshot for inclusion in a project revision.
 */
interface ProjectConfigurationSnapshotProviderInterface
{
    /**
     * Creates a snapshot of the project's current configuration.
     *
     * The returned array must contain JSON-compatible values only.
     *
     * @return array<string, mixed>
     *
     * @throws \DomainException When the configuration cannot be snapshotted.
     */
    public function createSnapshot(string $projectId): array;
}
