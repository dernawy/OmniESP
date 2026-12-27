<?php

declare(strict_types=1);

namespace App\Modules\Deployment\Application\Service;

use App\Modules\Deployment\Application\Contract\DeploymentRecoveryServiceInterface;
use App\Modules\Deployment\Domain\Repository\DeploymentJobRepositoryInterface;
use DateTimeImmutable;

final readonly class DeploymentRecoveryService implements DeploymentRecoveryServiceInterface
{
    private const RECOVERY_TIMEOUT_SECONDS = 900;

    public function __construct(private DeploymentJobRepositoryInterface $deploymentRepository,) {
    }

    /**
     * Recovers deployments that have remained unchanged for too long.
     *
     * The 900-second threshold provides a five-minute safety margin
     * beyond the processor's 600-second execution timeout.
     *
     * @return list<string>
     */
    public function recoverStaleDeployments(int $limit = 50,): array {

        $staleBefore = (new DateTimeImmutable())->modify(sprintf('-%d seconds', self::RECOVERY_TIMEOUT_SECONDS),);

        return $this->deploymentRepository->recoverStaleRunning($staleBefore, $limit,);
    }
}
