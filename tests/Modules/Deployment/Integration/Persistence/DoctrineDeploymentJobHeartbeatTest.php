<?php

declare(strict_types=1);

namespace App\Tests\Modules\Deployment\Integration\Persistence;

use App\Modules\Deployment\Domain\Entity\DeploymentJob;
use App\Modules\Deployment\Domain\Enum\DeploymentStatus;
use App\Modules\Deployment\Domain\Enum\DeploymentStrategy;
use App\Modules\Deployment\Domain\Repository\DeploymentJobRepositoryInterface;
use DateTimeImmutable;
use Doctrine\DBAL\Exception;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Exception\ORMException;
use Doctrine\ORM\OptimisticLockException;
use ReflectionProperty;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DoctrineDeploymentJobHeartbeatTest extends KernelTestCase
{
    private const PROJECT_ID = '01900000-0000-7000-8000-000000000001';
    private const DEVICE_ID = '01900000-0000-7000-8000-000000000002';
    private const FIRMWARE_ID = '01900000-0000-7000-8000-000000000003';
    private const BUILD_JOB_ID = '01900000-0000-7000-8000-000000000004';

    private EntityManagerInterface $entityManager;

    private DeploymentJobRepositoryInterface $repository;

    /**
     * @throws Exception
     */
    protected function setUp(): void
    {
        parent::setUp();

        self::bootKernel();

        $container = static::getContainer();

        $this->entityManager = $container->get(EntityManagerInterface::class);
        $this->repository = $container->get(
            DeploymentJobRepositoryInterface::class,
        );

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

            $this->entityManager->clear();
        }

        parent::tearDown();
    }

    /**
     * @throws OptimisticLockException
     * @throws ORMException
     */
    public function testItRefreshesHeartbeatForRunningDeployment(): void
    {
        $deployment = $this->createRunningDeployment();

        $previousHeartbeat = $deployment->getHeartbeatAt();

        self::assertTrue(
            $this->repository->refreshHeartbeat($deployment->getId()),
        );

        $this->entityManager->clear();

        $reloaded = $this->entityManager->find(
            DeploymentJob::class,
            $deployment->getId(),
        );

        self::assertInstanceOf(DeploymentJob::class, $reloaded);
        self::assertNotNull($reloaded->getHeartbeatAt());

        self::assertGreaterThanOrEqual(
            $previousHeartbeat->getTimestamp(),
            $reloaded->getHeartbeatAt()->getTimestamp(),
        );
    }

    public function testItReturnsFalseWhenRefreshingMissingDeployment(): void
    {
        self::assertFalse(
            $this->repository->refreshHeartbeat(
                '01900000-0000-7000-8000-000000000099',
            ),
        );
    }

    public function testItDoesNotRefreshHeartbeatForQueuedDeployment(): void
    {
        $deployment = $this->createQueuedDeployment();

        self::assertFalse(
            $this->repository->refreshHeartbeat($deployment->getId()),
        );
    }

    /**
     * @throws OptimisticLockException
     * @throws ORMException
     * @throws \ReflectionException
     */
    public function testItRecoversDeploymentWithExpiredHeartbeat(): void
    {
        $deployment = $this->createRunningDeployment();

        $this->setPrivateDate(
            $deployment,
            'heartbeatAt',
            new DateTimeImmutable('-30 minutes'),
        );

        $this->entityManager->flush();

        $recoveredIds = $this->repository->recoverStaleRunning(
            new DateTimeImmutable('-15 minutes'),
        );

        self::assertContains($deployment->getId(), $recoveredIds);

        $this->entityManager->clear();

        $reloaded = $this->entityManager->find(
            DeploymentJob::class,
            $deployment->getId(),
        );

        self::assertInstanceOf(DeploymentJob::class, $reloaded);
        self::assertSame(DeploymentStatus::FAILED, $reloaded->getStatus());
        self::assertNull($reloaded->getHeartbeatAt());
        self::assertNotNull($reloaded->getFailureMessage());
    }

    /**
     * @throws OptimisticLockException
     * @throws ORMException
     */
    public function testItDoesNotRecoverDeploymentWithRecentHeartbeat(): void
    {
        $deployment = $this->createRunningDeployment();

        $recoveredIds = $this->repository->recoverStaleRunning(
            new DateTimeImmutable('-15 minutes'),
        );

        self::assertNotContains($deployment->getId(), $recoveredIds);

        $this->entityManager->clear();

        $reloaded = $this->entityManager->find(
            DeploymentJob::class,
            $deployment->getId(),
        );

        self::assertInstanceOf(DeploymentJob::class, $reloaded);
        self::assertSame(DeploymentStatus::RUNNING, $reloaded->getStatus());
        self::assertNotNull($reloaded->getHeartbeatAt());
    }

    /**
     * @throws OptimisticLockException
     * @throws ORMException
     * @throws \ReflectionException
     */
    public function testItUsesStartedAtForLegacyDeploymentWithoutHeartbeat(): void
    {
        $deployment = $this->createRunningDeployment();

        $staleDate = new DateTimeImmutable('-30 minutes');

        $this->setPrivateDate($deployment, 'heartbeatAt', null);
        $this->setPrivateDate($deployment, 'startedAt', $staleDate);

        $this->entityManager->flush();

        $recoveredIds = $this->repository->recoverStaleRunning(
            new DateTimeImmutable('-15 minutes'),
        );

        self::assertContains($deployment->getId(), $recoveredIds);

        $this->entityManager->clear();

        $reloaded = $this->entityManager->find(
            DeploymentJob::class,
            $deployment->getId(),
        );

        self::assertInstanceOf(DeploymentJob::class, $reloaded);
        self::assertSame(DeploymentStatus::FAILED, $reloaded->getStatus());
        self::assertNull($reloaded->getHeartbeatAt());
    }

    private function createQueuedDeployment(): DeploymentJob
    {
        $deployment = DeploymentJob::create(
            self::PROJECT_ID,
            self::DEVICE_ID,
            self::FIRMWARE_ID,
            self::BUILD_JOB_ID,
            DeploymentStrategy::OTA,
        );

        $this->entityManager->persist($deployment);
        $this->entityManager->flush();

        return $deployment;
    }

    private function createRunningDeployment(): DeploymentJob
    {
        $deployment = $this->createQueuedDeployment();

        $deployment->start();

        $this->entityManager->flush();

        return $deployment;
    }

    /**
     * @throws \ReflectionException
     */
    private function setPrivateDate(
        DeploymentJob $deployment,
        string $propertyName,
        ?DateTimeImmutable $value,
    ): void {
        $property = new ReflectionProperty(
            DeploymentJob::class,
            $propertyName,
        );

        $property->setValue($deployment, $value);
    }

    /**
     * @throws \ReflectionException
     */
    public function testItDoesNotRecoverTheSameDeploymentTwice(): void
    {
        $deployment = $this->createRunningDeployment();

        $this->setPrivateDate(
            $deployment,
            'heartbeatAt',
            new DateTimeImmutable('-30 minutes'),
        );

        $this->entityManager->flush();

        $cutoff = new DateTimeImmutable('-15 minutes');

        $firstRecovery = $this->repository->recoverStaleRunning($cutoff);
        $secondRecovery = $this->repository->recoverStaleRunning($cutoff);

        self::assertContains($deployment->getId(), $firstRecovery);
        self::assertNotContains($deployment->getId(), $secondRecovery);
    }

    /**
     * @throws \ReflectionException
     */
    public function testItRespectsRecoveryLimit(): void
    {
        $first = $this->createRunningDeployment();
        $second = $this->createRunningDeployment();

        $staleDate = new DateTimeImmutable('-30 minutes');

        $this->setPrivateDate($first, 'heartbeatAt', $staleDate);
        $this->setPrivateDate($second, 'heartbeatAt', $staleDate);

        $this->entityManager->flush();

        $recoveredIds = $this->repository->recoverStaleRunning(
            new DateTimeImmutable('-15 minutes'),
            1,
        );

        self::assertCount(1, $recoveredIds);
    }

    public function testItRejectsRecoveryLimitBelowMinimum(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->repository->recoverStaleRunning(
            new DateTimeImmutable('-15 minutes'),
            0,
        );
    }

    public function testItRejectsRecoveryLimitAboveMaximum(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->repository->recoverStaleRunning(
            new DateTimeImmutable('-15 minutes'),
            501,
        );
    }

    /**
     * @throws \ReflectionException
     */
    public function testItDoesNotRecoverDeploymentAtOrAfterTheCutoff(): void
    {
        $deployment = $this->createRunningDeployment();

        $cutoff = new DateTimeImmutable('-15 minutes');

        $this->setPrivateDate(
            $deployment,
            'heartbeatAt',
            $cutoff,
        );

        $this->entityManager->flush();

        $recoveredIds = $this->repository->recoverStaleRunning($cutoff);

        self::assertNotContains($deployment->getId(), $recoveredIds);
    }
}
