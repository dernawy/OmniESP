<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Infrastructure\Messaging;

use App\Modules\Firmware\Application\Contract\FirmwareGenerationDispatcherInterface;
use App\Modules\Firmware\Application\Message\GenerateFirmwareMessage;
use Symfony\Component\Messenger\MessageBusInterface;

final readonly class MessengerFirmwareGenerationDispatcher implements FirmwareGenerationDispatcherInterface
{
    public function __construct(private MessageBusInterface $messageBus)
    {
    }

    public function dispatch(GenerateFirmwareMessage $message): void
    {
        $this->messageBus->dispatch($message);
    }
}