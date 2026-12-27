<?php

declare(strict_types=1);

namespace App\Modules\Build\Application\Contract;

interface BuildJobDispatcherInterface
{
    /**
     * Dispatches a build job for asynchronous execution.
     *
     * The dispatcher must enqueue only the identifier. The worker reloads
     * the authoritative job from the repository before processing it.
     */
    public function dispatch(string $buildJobId): void;
}
