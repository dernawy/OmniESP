<?php

declare(strict_types=1);

namespace App\Modules\Deployment\Application\Service;

use App\Modules\Deployment\Application\Contract\DeploymentJobDispatcherInterface;
use App\Modules\Deployment\Application\Contract\DeploymentReferenceValidatorInterface;
use App\Modules\Deployment\Domain\Entity\DeploymentJob;
use App\Modules\Deployment\Domain\Enum\DeploymentStrategy;
use App\Modules\Deployment\Domain\Repository\DeploymentJobRepositoryInterface;

final readonly class DeploymentSubmissionService
{
    public function __construct(private DeploymentJobRepositoryInterface $deploymentRepository, private DeploymentReferenceValidatorInterface $referenceValidator, private DeploymentJobDispatcherInterface $dispatcher,) {
    }

    public function submit(string $projectId, string $deviceId, string $firmwareId, string $buildJobId, DeploymentStrategy $strategy,): DeploymentJob {

        $this->referenceValidator->validate($projectId, $deviceId, $firmwareId, $buildJobId, $strategy,);

        $deployment = DeploymentJob::create($projectId, $deviceId, $firmwareId, $buildJobId, $strategy,);

        // Persist first. A failed dispatch must never create an unpersisted job.
        $this->deploymentRepository->save($deployment);

        $this->dispatcher->dispatch($deployment->getId());

        return $deployment;
    }
}
