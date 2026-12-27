<?php

declare(strict_types=1);

namespace App\Modules\Build\Application\Contract;

use App\Modules\Build\Application\DTO\BuildExecutionRequest;
use App\Modules\Build\Domain\ValueObject\BuildResult;
use App\Modules\Build\Domain\ValueObject\BuildTarget;

interface BuildCompilerInterface
{
    /**
     * Determines whether this compiler supports the requested target.
     */
    public function supports(BuildTarget $target): bool;

    /**
     * Executes compilation in the supplied isolated workspace.
     *
     * The implementation must:
     * - Use safe process argument handling.
     * - Enforce the requested timeout.
     * - Capture standard output and standard error.
     * - Return a failed result for compilation or process failures.
     * - Never report success when the compiler exits unsuccessfully.
     */
    public function compile(BuildExecutionRequest $request): BuildResult;
}
