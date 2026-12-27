<?php

declare(strict_types=1);

namespace App\Modules\Deployment\Application\Service;

use App\Modules\Deployment\Application\Contract\DeploymentExecutorInterface;
use App\Modules\Deployment\Application\Contract\DeploymentStrategyResolverInterface;
use App\Modules\Deployment\Domain\Enum\DeploymentStrategy;
use DomainException;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

final readonly class DeploymentExecutorResolver implements DeploymentStrategyResolverInterface
{
    /**
     * @param iterable<DeploymentExecutorInterface> $executors
     */
    public function __construct(#[AutowireIterator('app.deployment_executor')] private iterable $executors,) {
    }

    public function resolve(DeploymentStrategy $strategy,): DeploymentExecutorInterface {

        foreach ($this->executors as $executor) {
            if ($executor->supports($strategy)) {
                return $executor;
            }
        }

        throw new DomainException(sprintf('No deployment executor is registered for strategy "%s".', $strategy->value,));
    }
}
