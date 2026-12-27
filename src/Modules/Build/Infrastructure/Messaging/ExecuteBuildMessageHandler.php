<?php

declare(strict_types=1);

namespace App\Modules\Build\Infrastructure\Messaging;

use App\Modules\Build\Application\Message\ExecuteBuildMessage;
use App\Modules\Build\Application\Service\BuildJobProcessor;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class ExecuteBuildMessageHandler
{
    public function __construct(private BuildJobProcessor $processor,) {
    }

    public function __invoke(ExecuteBuildMessage $message): void
    {
        $this->processor->process($message->buildJobId);
    }
}
