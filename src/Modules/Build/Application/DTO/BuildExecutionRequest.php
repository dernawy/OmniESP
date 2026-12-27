<?php

declare(strict_types=1);

namespace App\Modules\Build\Application\DTO;

use App\Modules\Build\Domain\ValueObject\BuildTarget;
use Closure;
use InvalidArgumentException;

final readonly class BuildExecutionRequest
{
    public function __construct(public string $buildJobId, public BuildTarget $target, public string $workspaceDirectory, public int $timeoutSeconds = 600, public ?Closure $onProgress = null,) {

        if (trim($buildJobId) === '') {
            throw new InvalidArgumentException('Build job ID cannot be empty.');
        }

        if (str_contains($buildJobId, "\0")) {
            throw new InvalidArgumentException('Build job ID contains an invalid character.');
        }

        if (!$this->isAbsolutePath($workspaceDirectory)) {
            throw new InvalidArgumentException('Build workspace directory must be an absolute path.');
        }

        if (str_contains($workspaceDirectory, "\0")) {
            throw new InvalidArgumentException('Build workspace directory contains an invalid character.');
        }

        if ($timeoutSeconds < 1 || $timeoutSeconds > 3600) {
            throw new InvalidArgumentException('Build timeout must be between 1 and 3600 seconds.');
        }
    }

    private function isAbsolutePath(string $path): bool
    {
        return str_starts_with($path, '/') || preg_match('/^[A-Za-z]:[\/\\\\]/D', $path) === 1 || str_starts_with($path, '\\\\');
    }
}
