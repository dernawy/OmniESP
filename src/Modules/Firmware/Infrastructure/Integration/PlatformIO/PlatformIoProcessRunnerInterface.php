<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Infrastructure\Integration\PlatformIO;

interface PlatformIoProcessRunnerInterface
{
    /**
     * @param list<string> $command
     */
    public function run(array $command, int $timeoutSeconds): PlatformIoProcessResult;
}
