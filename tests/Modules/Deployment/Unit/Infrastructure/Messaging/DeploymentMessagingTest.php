<?php

namespace App\Tests\Modules\Deployment\Unit\Infrastructure\Messaging;

use App\Modules\Deployment\Application\Contract\DeploymentArtifactProviderInterface;
use App\Modules\Deployment\Application\Contract\DeploymentStrategyResolverInterface;
use App\Modules\Deployment\Application\Service\DeploymentJobProcessor;
use App\Modules\Deployment\Domain\Repository\DeploymentJobRepositoryInterface;
use App\Modules\Deployment\Infrastructure\Messaging\ExecuteDeploymentMessage;
use App\Modules\Deployment\Infrastructure\Messaging\ExecuteDeploymentMessageHandler;
use App\Modules\Deployment\Infrastructure\Messaging\MessengerDeploymentJobDispatcher;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\ExceptionInterface;
use Symfony\Component\Messenger\MessageBusInterface;

final class DeploymentMessagingTest extends TestCase
{
    /**
     * @throws ExceptionInterface
     */
    public function testDispatcherDispatchesDeploymentMessage(): void
    {
        $deploymentId = '01912345-6789-7abc-8def-012345678901';

        $messageBus = $this->createMock(MessageBusInterface::class);

        $messageBus
            ->expects($this->once())
            ->method('dispatch')
            ->with(
                $this->callback(
                    static fn (object $message): bool =>
                        $message instanceof ExecuteDeploymentMessage
                        && $message->deploymentId === $deploymentId
                )
            )
            ->willReturnCallback(
                static fn (object $message): Envelope => new Envelope($message)
            );

        $dispatcher = new MessengerDeploymentJobDispatcher($messageBus);

        $dispatcher->dispatch($deploymentId);
    }

    public function testHandlerPassesDeploymentIdToProcessor(): void
    {
        $deploymentId = '01900000-0000-7000-8000-000000000001';

        $repository = $this->createMock(DeploymentJobRepositoryInterface::class);
        $artifactProvider = $this->createMock(DeploymentArtifactProviderInterface::class);
        $resolver = $this->createMock(DeploymentStrategyResolverInterface::class);

        $repository
            ->expects(self::once())
            ->method('claimQueued')
            ->with($deploymentId)
            ->willReturn(null);

        $artifactProvider
            ->expects(self::never())
            ->method('getFirmwareBinaryPath');

        $resolver
            ->expects(self::never())
            ->method('resolve');

        $processor = new DeploymentJobProcessor(
            $repository,
            $artifactProvider,
            $resolver,
        );

        $handler = new ExecuteDeploymentMessageHandler($processor);

        $handler(new ExecuteDeploymentMessage($deploymentId));
    }
}
