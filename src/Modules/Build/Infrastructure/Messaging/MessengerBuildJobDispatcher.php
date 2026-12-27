<?php

declare(strict_types=1);

namespace App\Modules\Build\Infrastructure\Messaging;

use App\Modules\Build\Application\Contract\BuildJobDispatcherInterface;
use App\Modules\Build\Application\Message\ExecuteBuildMessage;
use Symfony\Component\Messenger\Exception\ExceptionInterface;
use Symfony\Component\Messenger\MessageBusInterface;

final readonly class MessengerBuildJobDispatcher implements BuildJobDispatcherInterface
{
    public function __construct(private MessageBusInterface $messageBus,) {
    }

    /**
     * @throws ExceptionInterface
     */
    public function dispatch(string $buildJobId): void
    {
        $this->messageBus->dispatch(new ExecuteBuildMessage($buildJobId),);
    }
}
