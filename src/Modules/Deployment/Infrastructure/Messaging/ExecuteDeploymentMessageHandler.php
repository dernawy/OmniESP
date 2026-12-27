<?php

declare(strict_types=1);

namespace App\Modules\Deployment\Infrastructure\Messaging;

use App\Modules\Deployment\Application\Service\DeploymentJobProcessor;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class ExecuteDeploymentMessageHandler
{
    public function __construct(private DeploymentJobProcessor $processor,) {
    }

    public function __invoke(ExecuteDeploymentMessage $message): void
    {
        $this->processor->process($message->deploymentId);
    }
}
