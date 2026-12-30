<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Infrastructure\Integration\PlatformIO;

interface PlatformIoCorePackageInstallerInterface
{
    /**
     * Install and verify the exact platform version, then execute the
     * callback with its board definitions directory.
     *
     * The optional stage callback receives truthful installation stages.
     * The temporary package storage must be removed after the callback,
     * including when the callback throws.
     *
     * @template T
     *
     * @param callable(string): T $callback
     * @param null|callable(string): void $onStage
     *
     * @return T
     */
    public function withPlatformBoardDirectory(
        string $version,
        callable $callback,
        ?callable $onStage = null,
    ): mixed;
}
