<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Infrastructure\Integration\PlatformIO;

final readonly class PlatformIoDiscoveryPackageContext
{
    /**
     * @param array<string, mixed> $platformManifest
     * @param array<string, mixed> $frameworkManifest
     */
    public function __construct(
        public string $platformVersion,
        public string $framework,
        public string $platformDirectory,
        public string $boardsDirectory,
        public string $frameworkDirectory,
        public string $frameworkPackageName,
        public string $frameworkPackageVersion,
        public array $platformManifest,
        public array $frameworkManifest,
    ) {
    }
}
