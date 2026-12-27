<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Application\Contract;

interface FirmwareSelectedLibrarySnapshotProviderInterface
{
    /**
     * Returns deterministic, JSON-compatible metadata for all library
     * versions selected by a project.
     *
     * Each entry contains library/version identifiers, archive checksum,
     * and a manifest of extracted files.
     *
     * @return list<array<string, mixed>>
     */
    public function createSnapshotForProject(string $projectId): array;
}
