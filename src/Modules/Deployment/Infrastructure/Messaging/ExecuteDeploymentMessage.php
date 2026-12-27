<?php

declare(strict_types=1);

namespace App\Modules\Deployment\Infrastructure\Messaging;

final readonly class ExecuteDeploymentMessage
{
    public function __construct(public string $deploymentId,) {
    }
}
