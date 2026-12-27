<?php

declare(strict_types=1);

namespace App\Tests\Modules\Firmware\Integration\Persistence\Doctrine;

use App\Modules\Firmware\Domain\Entity\Firmware;
use App\Modules\Firmware\Domain\Repository\FirmwareRepositoryInterface;
use App\Modules\Firmware\Domain\ValueObject\FirmwareVersion;
use App\Modules\Firmware\Infrastructure\Persistence\Doctrine\Repository\DoctrineFirmwareRepository;
use Doctrine\DBAL\Exception;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;

final class DoctrineFirmwareRepositoryTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;

    private FirmwareRepositoryInterface $repository;

    /** @var list<string> */
    private array $createdFirmwareIds = [];

    protected function setUp(): void
    {
        self::bootKernel();

        $this->entityManager = static::getContainer()
            ->get(EntityManagerInterface::class);

        $this->repository = new DoctrineFirmwareRepository(
            $this->entityManager,
        );
    }

    protected function tearDown(): void
    {
        foreach ($this->createdFirmwareIds as $id) {
            $firmware = $this->repository->findById($id);

            if ($firmware !== null) {
                $this->repository->remove($firmware);
            }
        }

        $this->entityManager->clear();

        parent::tearDown();
    }

    public function testItPersistsAndFindsFirmwareById(): void
    {
        $firmware = $this->createFirmware();

        $this->repository->save($firmware);

        $found = $this->repository->findById($firmware->getId());

        self::assertNotNull($found);
        self::assertSame($firmware->getId(), $found->getId());
        self::assertSame('1.0.0', $found->getVersion()->getValue());
    }

    public function testItFindsFirmwareByProjectDeviceAndVersion(): void
    {
        $projectId = Uuid::v4()->toRfc4122();
        $deviceId = Uuid::v4()->toRfc4122();

        $firmware = Firmware::create(
            $projectId,
            $deviceId,
            'Repository lookup',
            new FirmwareVersion('2.0.0'),
        );

        $this->createdFirmwareIds[] = $firmware->getId();
        $this->repository->save($firmware);

        $found = $this->repository->findByProjectDeviceAndVersion(
            $projectId,
            $deviceId,
            '2.0.0',
        );

        self::assertNotNull($found);
        self::assertSame($firmware->getId(), $found->getId());
    }

    public function testItFindsFirmwareByProjectAndDevice(): void
    {
        $projectId = Uuid::v4()->toRfc4122();
        $deviceId = Uuid::v4()->toRfc4122();

        $firmware = Firmware::create(
            $projectId,
            $deviceId,
            'Project/device lookup',
            new FirmwareVersion('3.0.0'),
        );

        $this->createdFirmwareIds[] = $firmware->getId();
        $this->repository->save($firmware);

        self::assertCount(1, $this->repository->findByProject($projectId));
        self::assertCount(1, $this->repository->findByDevice($deviceId));
    }

    public function testItRequiresAnActiveTransactionForPessimisticLocking(): void
    {
        $this->expectException(\LogicException::class);

        $this->repository->findByIdForUpdate(
            Uuid::v4()->toRfc4122(),
        );
    }

    /**
     * @throws Exception
     */
    public function testItFindsAnExistingRecordInsideATransaction(): void
    {
        $firmware = $this->createFirmware();
        $this->repository->save($firmware);

        $connection = $this->entityManager->getConnection();
        $connection->beginTransaction();

        try {
            $found = $this->repository->findByIdForUpdate(
                $firmware->getId(),
            );

            self::assertNotNull($found);
            self::assertSame($firmware->getId(), $found->getId());

        } finally {
            $connection->rollBack();
        }
    }

    private function createFirmware(): Firmware
    {
        $firmware = Firmware::create(
            Uuid::v4()->toRfc4122(),
            Uuid::v4()->toRfc4122(),
            'Doctrine integration test',
            new FirmwareVersion('1.0.0'),
        );

        $this->createdFirmwareIds[] = $firmware->getId();

        return $firmware;
    }
}
