<?php

declare(strict_types=1);

namespace App\Modules\Build\Infrastructure\Persistence\Doctrine\Repository;

use App\Modules\Build\Domain\Entity\BuildJob;
use App\Modules\Build\Domain\Enum\BuildStatus;
use App\Modules\Build\Domain\Repository\BuildJobRepositoryInterface;
use App\Modules\Build\Domain\ValueObject\BuildResult;
use DateTimeImmutable;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Exception\ORMException;
use Doctrine\ORM\OptimisticLockException;
use InvalidArgumentException;

final readonly class DoctrineBuildJobRepository implements BuildJobRepositoryInterface
{
    public function __construct(private EntityManagerInterface $entityManager,) {
    }

    /**
     * @throws OptimisticLockException
     * @throws ORMException
     */
    public function findById(string $id): ?BuildJob
    {
        return $this->entityManager->find(BuildJob::class, $id);
    }

    public function findRecentBySubmitter(string $userId, int $limit = 10): array
    {
        $this->assertLimit($limit);
        return array_values($this->entityManager->getRepository(BuildJob::class)->findBy(
            ['submittedByUserId' => $userId], ['createdAt' => 'DESC'], $limit,
        ));
    }

    public function findActiveBySubmitter(string $userId, int $limit = 20): array
    {
        $this->assertLimit($limit);
        return $this->entityManager->createQueryBuilder()
            ->select('job')->from(BuildJob::class, 'job')
            ->where('job.submittedByUserId = :userId')
            ->andWhere('job.status IN (:statuses)')
            ->setParameter('userId', $userId)
            ->setParameter('statuses', [BuildStatus::QUEUED, BuildStatus::RUNNING])
            ->orderBy('job.createdAt', 'DESC')->setMaxResults($limit)
            ->getQuery()->getResult();
    }

    public function findRecentByProjectAndFirmware(string $projectId, string $firmwareId, int $limit = 20): array
    {
        $this->assertLimit($limit);
        return array_values($this->entityManager->getRepository(BuildJob::class)->findBy(
            ['projectId' => $projectId, 'firmwareId' => $firmwareId], ['createdAt' => 'DESC'], $limit,
        ));
    }

    public function findAllByProjectAndFirmware(string $projectId, string $firmwareId, int $limit = 500): array
    {
        $this->assertLimit($limit);
        return array_values($this->entityManager->getRepository(BuildJob::class)->findBy(
            ['projectId' => $projectId, 'firmwareId' => $firmwareId], ['createdAt' => 'DESC'], $limit,
        ));
    }

    public function countByProjectAndFirmware(string $projectId, string $firmwareId): int
    {
        return (int) $this->entityManager->createQueryBuilder()
            ->select('COUNT(job.id)')
            ->from(BuildJob::class, 'job')
            ->where('job.projectId = :projectId')
            ->andWhere('job.firmwareId = :firmwareId')
            ->setParameter('projectId', $projectId)
            ->setParameter('firmwareId', $firmwareId)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function hasActiveByProjectAndFirmware(string $projectId, string $firmwareId): bool
    {
        return $this->entityManager->createQueryBuilder()->select('COUNT(job.id)')
            ->from(BuildJob::class, 'job')->where('job.projectId = :projectId')
            ->andWhere('job.firmwareId = :firmwareId')->andWhere('job.status IN (:statuses)')
            ->setParameter('projectId', $projectId)->setParameter('firmwareId', $firmwareId)
            ->setParameter('statuses', [BuildStatus::QUEUED, BuildStatus::RUNNING])->getQuery()->getSingleScalarResult() > 0;
    }

    public function findQueued(int $limit = 50): array
    {
        return $this->findByStatus(BuildStatus::QUEUED, $limit);
    }

    public function findByStatus(BuildStatus $status, int $limit = 50,): array {
        $this->assertLimit($limit);

        $result = $this->entityManager
            ->getRepository(BuildJob::class)
            ->findBy(['status' => $status], ['createdAt' => 'ASC'], $limit,);

        return array_values($result);
    }

    public function findSuccessfulByProjectAndFirmware(string $projectId, string $firmwareId, int $limit = 100,): array {

        $this->assertLimit($limit);

        $result = $this->entityManager->getRepository(BuildJob::class)->findBy(['projectId' => $projectId, 'firmwareId' => $firmwareId, 'status' => BuildStatus::SUCCEEDED,], ['createdAt' => 'DESC'], $limit,);

        return array_values($result);
    }

    public function save(BuildJob $buildJob): void
    {
        $this->entityManager->persist($buildJob);
        $this->entityManager->flush();
    }

    public function claimQueued(string $id): ?BuildJob
    {
        return $this->entityManager->wrapInTransaction(

            function () use ($id): ?BuildJob {

                $job = $this->entityManager->getRepository(BuildJob::class)->find($id, LockMode::PESSIMISTIC_WRITE);

                if (!$job instanceof BuildJob) {
                    return null;
                }

                if ($job->getStatus() !== BuildStatus::QUEUED) {
                    return null;
                }

                $job->start();

                $this->entityManager->persist($job);
                $this->entityManager->flush();

                return $job;
            },
        );
    }

    public function recoverStaleRunning(DateTimeImmutable $cutoff, int $limit = 50): array
    {
        $this->assertLimit($limit);

        return $this->entityManager->wrapInTransaction(
            function () use ($cutoff, $limit): array {
                $jobs = $this->entityManager
                    ->createQueryBuilder()
                    ->select('job')
                    ->from(BuildJob::class, 'job')
                    ->where('job.status = :status')
                    ->andWhere('job.startedAt < :cutoff')
                    ->setParameter('status', BuildStatus::RUNNING)
                    ->setParameter('cutoff', $cutoff)
                    ->orderBy('job.startedAt', 'ASC')
                    ->setMaxResults($limit)
                    ->getQuery()
                    ->setLockMode(LockMode::PESSIMISTIC_WRITE)
                    ->getResult();

                $recovered = [];

                foreach ($jobs as $job) {
                    if (!$job instanceof BuildJob) {
                        continue;
                    }

                    // Recheck the state after acquiring the database lock.
                    if (
                        $job->getStatus() !== BuildStatus::RUNNING
                        || $job->getStartedAt() === null
                        || $job->getStartedAt() >= $cutoff
                    ) {
                        continue;
                    }

                    $failureMessage = 'Build worker was interrupted or exceeded its recovery timeout.';

                    $failure = BuildResult::failure(
                        exitCode: null,
                        durationMilliseconds: 0,
                        standardError: $failureMessage,
                    );

                    // Preserve the failed execution as terminal history.
                    // Do not retry automatically: retry() would make the job
                    // QUEUED again and could allow it to run after recovery.
                    $job->fail($failure, $failureMessage);

                    $this->entityManager->persist($job);

                    $recovered[] = $job;
                }

                $this->entityManager->flush();

                return $recovered;
            },
        );
    }

    private function assertLimit(int $limit): void
    {
        if ($limit < 1 || $limit > 500) {
            throw new InvalidArgumentException('Build job query limit must be between 1 and 500.',);
        }
    }
}
