<?php

declare(strict_types=1);

namespace App\Modules\Build\Application\Contract;

use App\Modules\Build\Domain\Enum\BuildArtifactType;
use App\Modules\Build\Domain\ValueObject\BuildArtifact;

interface BuildArtifactStorageInterface
{
    /**
     * Stores a compiled output and returns its verified metadata.
     *
     * The implementation must validate the source file, prevent path
     * traversal, calculate SHA-256, and avoid overwriting another build's
     * artifacts.
     *
     * @throws \RuntimeException When the artifact cannot be stored.
     */
    public function store(string $buildJobId, string $sourceFilePath, BuildArtifactType $type,): BuildArtifact;

    /**
     * Deletes all stored artifacts belonging to the specified build job.
     */
    public function deleteForBuild(string $buildJobId): void;

    /** Reads and verifies one artifact belonging to its recorded build. */
    public function read(BuildArtifact $artifact): ?string;

    /**
     * Lists every physical .bin file belonging to one BuildJob.
     *
     * Paths are returned relative to the artifact root, using forward
     * slashes. Symbolic links and unsafe paths must cause an exception.
     *
     * @return list<string>
     */
    public function listBinaryFiles(string $buildJobId): array;
}
