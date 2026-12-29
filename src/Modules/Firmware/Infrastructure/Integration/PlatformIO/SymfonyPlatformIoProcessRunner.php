<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Infrastructure\Integration\PlatformIO;

use Symfony\Component\Process\Process;

final class SymfonyPlatformIoProcessRunner implements PlatformIoProcessRunnerInterface
{
    public function run(array $command, int $timeoutSeconds): PlatformIoProcessResult
    {
        $process = new Process($command, null, null, null, $timeoutSeconds,);

        $process->run();

        return new PlatformIoProcessResult(exitCode: $process->getExitCode() ?? 1, standardOutput: $process->getOutput(), standardError: $process->getErrorOutput(),);
    }
}
