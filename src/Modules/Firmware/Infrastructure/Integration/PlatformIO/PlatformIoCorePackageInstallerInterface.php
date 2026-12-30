<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Infrastructure\Integration\PlatformIO;

interface PlatformIoCorePackageInstallerInterface
{
    /**
     * Install and verify the exact platform version, then execute the
     * callback with its board definitions directory.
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

    /**
     * Install and verify the exact platform and its selected framework
     * package in isolated temporary PlatformIO storage.
     *
     * The callback receives verified package paths and manifests.
     * Temporary storage must be removed after the callback returns
     * or throws.
     *
     * @template T
     *
     * @param callable(PlatformIoDiscoveryPackageContext): T $callback
     * @param null|callable(string): void $onStage
     *
     * @return T
     */
    public function withPlatformDiscoveryContext(
        string $version,
        string $framework,
        callable $callback,
        ?callable $onStage = null,
    ): mixed;
}
