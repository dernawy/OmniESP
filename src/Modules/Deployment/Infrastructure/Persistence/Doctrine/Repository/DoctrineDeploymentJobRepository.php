<?php

declare(strict_types=1);

namespace App\Modules\Deployment\Infrastructure\Persistence\Doctrine\Repository;

use App\Modules\Deployment\Domain\Entity\DeploymentJob;
use App\Modules\Deployment\Domain\Enum\DeploymentStatus;
use App\Modules\Deployment\Domain\Repository\DeploymentJobRepositoryInterface;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use InvalidArgumentException;

final readonly class DoctrineDeploymentJobRepository implements DeploymentJobRepositoryInterface
{
    public function __construct(private EntityManagerInterface $entityManager,) {
    }

    public function findById(string $id): ?DeploymentJob
    {
        $deployment = $this->entityManager->find(DeploymentJob::class, $id,);

        return $deployment instanceof DeploymentJob ? $deployment : null;
    }

    public function findQueued(int $limit = 50): array
    {
        return $this->findByStatus(DeploymentStatus::QUEUED, $limit);
    }

    public function findByStatus(DeploymentStatus $status, int $limit = 50,): array {

        $this->assertLimit($limit);

        $result = $this->entityManager->getRepository(DeploymentJob::class)->findBy(['status' => $status], ['createdAt' => 'ASC'], $limit,);

        return array_values($result);
    }

    public function recoverStaleRunning(\DateTimeImmutable $staleBefore, int $limit = 50,): array {

        $this->assertLimit($limit);

        return $this->entityManager->wrapInTransaction(

            function () use ($staleBefore, $limit): array {

                $query = $this->entityManager
                    ->getRepository(DeploymentJob::class)
                    ->createQueryBuilder('deployment')
                    ->where('deployment.status = :status')
                    ->andWhere('(deployment.heartbeatAt < :staleBefore OR ' . '(deployment.heartbeatAt IS NULL AND deployment.startedAt < :staleBefore))',)
                    ->setParameter('status', DeploymentStatus::RUNNING)
                    ->setParameter('staleBefore', $staleBefore)
                    ->orderBy('deployment.updatedAt', 'ASC')
                    ->addOrderBy('deployment.createdAt', 'ASC')
                    ->setMaxResults($limit)
                    ->getQuery();

                $query->setLockMode(LockMode::PESSIMISTIC_WRITE);

                $deployments = $query->getResult();

                $recoveredIds = [];

                foreach ($deployments as $deployment) {

                    if (!$deployment instanceof DeploymentJob) {
                        continue;
                    }

                    // Recheck the state while holding the database lock.
                    if ($deployment->getStatus() !== DeploymentStatus::RUNNING) {
                        continue;
                    }

                    $deployment->fail(
                        'Deployment execution timed out or the worker stopped responding. ' . 'The deployment was recovered automatically.',);

                    $this->entityManager->persist($deployment);

                    $recoveredIds[] = $deployment->getId();
                }

                $this->entityManager->flush();

                return $recoveredIds;
            },
        );
    }

    public function claimQueued(string $deploymentId): ?DeploymentJob
    {
        return $this->entityManager->wrapInTransaction(
            function () use ($deploymentId): ?DeploymentJob {
                $deployment = $this->entityManager
                    ->getRepository(DeploymentJob::class)
                    ->find($deploymentId, LockMode::PESSIMISTIC_WRITE,);

                if (!$deployment instanceof DeploymentJob) {
                    return null;
                }

                if ($deployment->getStatus() !== DeploymentStatus::QUEUED) {
                    return null;
                }

                // The transition occurs while the row is locked.
                $deployment->start();

                $this->entityManager->persist($deployment);
                $this->entityManager->flush();

                return $deployment;
            },
        );
    }

    public function refreshHeartbeat(string $deploymentId): bool
    {
        return $this->entityManager->wrapInTransaction(
            function () use ($deploymentId): bool {
                $deployment = $this->entityManager->getRepository(DeploymentJob::class)->find($deploymentId, LockMode::PESSIMISTIC_WRITE);

                if (!$deployment instanceof DeploymentJob) {
                    return false;
                }

                if ($deployment->getStatus() !== DeploymentStatus::RUNNING) {
                    return false;
                }

                $deployment->heartbeat();

                $this->entityManager->persist($deployment);
                $this->entityManager->flush();

                return true;
            },
        );
    }

    public function findByProjectAndFirmware(string $projectId, string $firmwareId, int $limit = 100,): array {

        $this->assertLimit($limit);

        $result = $this->entityManager->getRepository(DeploymentJob::class)->findBy(['projectId' => $projectId, 'firmwareId' => $firmwareId,], ['createdAt' => 'DESC'], $limit,);

        return array_values($result);
    }

    public function hasActiveByProjectAndFirmware(string $projectId, string $firmwareId): bool
    {
        return $this->entityManager->createQueryBuilder()->select('COUNT(deployment.id)')
            ->from(DeploymentJob::class, 'deployment')->where('deployment.projectId = :projectId')
            ->andWhere('deployment.firmwareId = :firmwareId')
            ->andWhere('deployment.status IN (:statuses)')
            ->setParameter('projectId', $projectId)->setParameter('firmwareId', $firmwareId)
            ->setParameter('statuses', [DeploymentStatus::QUEUED, DeploymentStatus::RUNNING])
            ->getQuery()->getSingleScalarResult() > 0;
    }

    public function save(DeploymentJob $deploymentJob): void
    {
        $this->entityManager->persist($deploymentJob);
        $this->entityManager->flush();
    }

    private function assertLimit(int $limit): void
    {
        if ($limit < 1 || $limit > 500) {
            throw new InvalidArgumentException('Deployment job query limit must be between 1 and 500.',);
        }
    }

    public function succeedIfRunning(string $deploymentId): bool
    {
        return $this->entityManager->wrapInTransaction(
            function () use ($deploymentId): bool {
                $deployment = $this->entityManager->find(
                    DeploymentJob::class,
                    $deploymentId,
                );

                if (!$deployment instanceof DeploymentJob) {
                    return false;
                }

                $this->entityManager->refresh(
                    $deployment,
                    LockMode::PESSIMISTIC_WRITE,
                );

                if ($deployment->getStatus() !== DeploymentStatus::RUNNING) {
                    return false;
                }

                $deployment->succeed();

                $this->entityManager->persist($deployment);

                return true;
            },
        );
    }

    public function failIfRunning(
        string $deploymentId,
        string $failureMessage,
    ): bool {
        return $this->entityManager->wrapInTransaction(
            function () use ($deploymentId, $failureMessage): bool {
                $deployment = $this->entityManager->find(
                    DeploymentJob::class,
                    $deploymentId,
                );

                if (!$deployment instanceof DeploymentJob) {
                    return false;
                }

                $this->entityManager->refresh(
                    $deployment,
                    LockMode::PESSIMISTIC_WRITE,
                );

                if ($deployment->getStatus() !== DeploymentStatus::RUNNING) {
                    return false;
                }

                $deployment->fail($failureMessage);

                $this->entityManager->persist($deployment);

                return true;
            },
        );
    }
}
