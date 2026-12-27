<?php

declare(strict_types=1);

namespace App\Modules\Deployment\Infrastructure\Messaging;

use App\Modules\Deployment\Application\Contract\DeploymentJobDispatcherInterface;
use Symfony\Component\Messenger\Exception\ExceptionInterface;
use Symfony\Component\Messenger\MessageBusInterface;

final readonly class MessengerDeploymentJobDispatcher implements DeploymentJobDispatcherInterface
{
    public function __construct(private MessageBusInterface $messageBus,) {
    }

    /**
     * @throws ExceptionInterface
     */
    public function dispatch(string $deploymentId): void
    {
        $this->messageBus->dispatch(new ExecuteDeploymentMessage($deploymentId),);
    }
}
