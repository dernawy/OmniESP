<?php

declare(strict_types=1);

namespace App\Tests\Modules\Deployment\Integration\Persistence;

use App\Modules\Deployment\Domain\Entity\DeploymentJob;
use App\Modules\Deployment\Domain\Enum\DeploymentStatus;
use App\Modules\Deployment\Domain\Enum\DeploymentStrategy;
use App\Modules\Deployment\Infrastructure\Persistence\Doctrine\Repository\DoctrineDeploymentJobRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Exception;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use ReflectionProperty;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;

#[Group('integration')]
final class DoctrineDeploymentJobRepositoryTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;

    private DoctrineDeploymentJobRepository $repository;

    /**
     * @throws Exception
     */
    protected function setUp(): void
    {
        parent::setUp();

        self::bootKernel();

        $container = static::getContainer();

        $this->entityManager = $container->get(EntityManagerInterface::class);
        $this->repository = $container->get(DoctrineDeploymentJobRepository::class);

        $this->entityManager->getConnection()->beginTransaction();
    }

    /**
     * @throws Exception
     */
    protected function tearDown(): void
    {
        if (isset($this->entityManager)) {
            $connection = $this->entityManager->getConnection();

            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }

            if ($this->entityManager->isOpen()) {
                $this->entityManager->clear();
            }
        }

        parent::tearDown();
    }

    public function testRecoversStaleRunningDeployment(): void
    {
        $deployment = $this->createRunningDeployment(
            staleUpdatedAt: new DateTimeImmutable('-2 hours'),
        );

        $heartbeatReflection = new \ReflectionProperty(
            DeploymentJob::class,
            'heartbeatAt',
        );

        $heartbeatReflection->setValue(
            $deployment,
            new DateTimeImmutable('-2 hours'),
        );

        $this->entityManager->flush();

        $deploymentId = $deployment->getId();

        $recoveredIds = $this->repository->recoverStaleRunning(
            new DateTimeImmutable('-30 minutes'),
        );

        self::assertSame([$deploymentId], $recoveredIds);

        $this->entityManager->clear();

        $recoveredDeployment = $this->repository->findById($deploymentId);

        self::assertNotNull($recoveredDeployment);
        self::assertSame(DeploymentStatus::FAILED, $recoveredDeployment->getStatus());
        self::assertNotNull($recoveredDeployment->getFinishedAt());

        $failureMessage = $this->readFailureMessage($recoveredDeployment);

        self::assertSame(
            'Deployment execution timed out or the worker stopped responding. '
            . 'The deployment was recovered automatically.',
            $failureMessage,
        );
    }

    public function testDoesNotRecoverRecentRunningDeployment(): void
    {
        $deployment = $this->createRunningDeployment(
            staleUpdatedAt: new DateTimeImmutable('-5 minutes'),
        );

        $deploymentId = $deployment->getId();

        $recoveredIds = $this->repository->recoverStaleRunning(
            new DateTimeImmutable('-30 minutes'),
        );

        self::assertSame([], $recoveredIds);

        $this->entityManager->clear();

        $unchangedDeployment = $this->repository->findById($deploymentId);

        self::assertNotNull($unchangedDeployment);
        self::assertSame(DeploymentStatus::RUNNING, $unchangedDeployment->getStatus());
        self::assertNull($unchangedDeployment->getFinishedAt());
    }

    public function testDoesNotRecoverDeploymentsThatAreNotRunning(): void
    {
        $queued = $this->createDeployment();

        $succeeded = $this->createDeployment();
        $succeeded->start();
        $succeeded->succeed();

        $failed = $this->createDeployment();
        $failed->start();
        $failed->fail('Test failure.');

        $cancelled = $this->createDeployment();
        $cancelled->cancel();

        foreach ([$queued, $succeeded, $failed, $cancelled] as $deployment) {
            $this->entityManager->persist($deployment);
        }

        $this->entityManager->flush();

        $this->entityManager->clear();

        $recoveredIds = $this->repository->recoverStaleRunning(
            new DateTimeImmutable('+1 hour'),
        );

        self::assertSame([], $recoveredIds);

        foreach ([
                     $queued->getId() => DeploymentStatus::QUEUED,
                     $succeeded->getId() => DeploymentStatus::SUCCEEDED,
                     $failed->getId() => DeploymentStatus::FAILED,
                     $cancelled->getId() => DeploymentStatus::CANCELLED,
                 ] as $deploymentId => $expectedStatus) {
            $deployment = $this->repository->findById($deploymentId);

            self::assertNotNull($deployment);
            self::assertSame($expectedStatus, $deployment->getStatus());
        }
    }

    public function testRespectsRecoveryBatchLimit(): void
    {
        $oldest = $this->createRunningDeployment(
            staleUpdatedAt: new DateTimeImmutable('-3 hours'),
        );

        $secondOldest = $this->createRunningDeployment(
            staleUpdatedAt: new DateTimeImmutable('-2 hours'),
        );

        $heartbeatReflection = new \ReflectionProperty(
            DeploymentJob::class,
            'heartbeatAt',
        );

        $heartbeatReflection->setValue(
            $oldest,
            new DateTimeImmutable('-3 hours'),
        );

        $heartbeatReflection->setValue(
            $secondOldest,
            new DateTimeImmutable('-2 hours'),
        );

        $this->entityManager->flush();

        $oldestId = $oldest->getId();
        $secondOldestId = $secondOldest->getId();

        $recoveredIds = $this->repository->recoverStaleRunning(
            new DateTimeImmutable('-30 minutes'),
            1,
        );

        self::assertSame([$oldestId], $recoveredIds);

        $this->entityManager->clear();

        $recoveredDeployment = $this->repository->findById($oldestId);
        $remainingDeployment = $this->repository->findById($secondOldestId);

        self::assertNotNull($recoveredDeployment);
        self::assertSame(
            DeploymentStatus::FAILED,
            $recoveredDeployment->getStatus(),
        );

        self::assertNotNull($remainingDeployment);
        self::assertSame(
            DeploymentStatus::RUNNING,
            $remainingDeployment->getStatus(),
        );
    }

    public function testRejectsLimitBelowMinimum(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'Deployment job query limit must be between 1 and 500.',
        );

        $this->repository->recoverStaleRunning(
            new DateTimeImmutable('-30 minutes'),
            0,
        );
    }

    public function testRejectsLimitAboveMaximum(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'Deployment job query limit must be between 1 and 500.',
        );

        $this->repository->recoverStaleRunning(
            new DateTimeImmutable('-30 minutes'),
            501,
        );
    }

    private function createDeployment(): DeploymentJob
    {
        return DeploymentJob::create(
            Uuid::v7()->toRfc4122(),
            Uuid::v7()->toRfc4122(),
            Uuid::v7()->toRfc4122(),
            Uuid::v7()->toRfc4122(),
            DeploymentStrategy::OTA,
        );
    }

    private function createRunningDeployment(DateTimeImmutable $staleUpdatedAt,): DeploymentJob {

        $deployment = $this->createDeployment();

        $deployment->start();

        $this->setUpdatedAt($deployment, $staleUpdatedAt);

        $this->entityManager->persist($deployment);
        $this->entityManager->flush();

        return $deployment;
    }

    public function testRecoversLegacyRunningDeploymentWithoutHeartbeat(): void
    {
        $deployment = $this->createRunningDeployment(
            staleUpdatedAt: new DateTimeImmutable('-2 hours'),
        );

        $heartbeatReflection = new \ReflectionProperty(
            DeploymentJob::class,
            'heartbeatAt',
        );

        $heartbeatReflection->setValue($deployment, null);

        $startedAtReflection = new \ReflectionProperty(
            DeploymentJob::class,
            'startedAt',
        );

        $startedAtReflection->setValue(
            $deployment,
            new DateTimeImmutable('-2 hours'),
        );

        $this->entityManager->flush();

        $deploymentId = $deployment->getId();

        $recoveredIds = $this->repository->recoverStaleRunning(
            new DateTimeImmutable('-30 minutes'),
        );

        self::assertSame([$deploymentId], $recoveredIds);

        $this->entityManager->clear();

        $recoveredDeployment = $this->repository->findById($deploymentId);

        self::assertNotNull($recoveredDeployment);
        self::assertSame(
            DeploymentStatus::FAILED,
            $recoveredDeployment->getStatus(),
        );
        self::assertNotNull($recoveredDeployment->getFinishedAt());
    }

    private function setUpdatedAt(
        DeploymentJob $deployment,
        DateTimeImmutable $updatedAt,
    ): void {
        $property = new ReflectionProperty(DeploymentJob::class, 'updatedAt');
        $property->setValue($deployment, $updatedAt);
    }

    private function readFailureMessage(DeploymentJob $deployment): ?string
    {
        $property = new ReflectionProperty(DeploymentJob::class, 'failureMessage');

        $value = $property->getValue($deployment);

        return is_string($value) ? $value : null;
    }
}
