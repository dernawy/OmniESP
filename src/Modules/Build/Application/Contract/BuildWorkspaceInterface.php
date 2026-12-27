<?php

declare(strict_types=1);

namespace App\Modules\Build\Application\Contract;

interface BuildWorkspaceInterface
{
    /**
     * Creates an isolated workspace and copies the source project into it.
     *
     * @return string Absolute path to the created workspace.
     *
     * @throws \RuntimeException When the workspace cannot be created.
     */
    public function create(string $buildJobId, string $sourceDirectory,): string;

    /**
     * Removes the workspace and its temporary contents.
     *
     * Implementations must only remove directories managed by Build.
     */
    public function cleanup(string $workspaceDirectory): void;
}
