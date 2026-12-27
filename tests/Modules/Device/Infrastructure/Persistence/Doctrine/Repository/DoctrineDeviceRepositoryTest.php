<?php

declare(strict_types=1);

namespace App\Tests\Modules\Device\Infrastructure\Persistence\Doctrine\Repository;

use App\Modules\Device\Domain\Entity\Device;
use App\Modules\Device\Domain\Enum\DeviceStatus;
use App\Modules\Device\Domain\ValueObject\DeviceName;
use App\Modules\Device\Infrastructure\Persistence\Doctrine\Repository\DoctrineDeviceRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;

final class DoctrineDeviceRepositoryTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;

    private DoctrineDeviceRepository $repository;

    /** @var list<Device> */
    private array $createdDevices = [];

    protected function setUp(): void
    {
        self::bootKernel();

        $this->entityManager = self::getContainer()->get(
            EntityManagerInterface::class
        );

        $this->repository = new DoctrineDeviceRepository(
            $this->entityManager
        );
    }

    protected function tearDown(): void
    {
        foreach ($this->createdDevices as $device) {
            $managedDevice = $this->entityManager->find(
                Device::class,
                $device->getId()
            );

            if ($managedDevice !== null) {
                $this->entityManager->remove($managedDevice);
            }
        }

        $this->entityManager->flush();
        $this->entityManager->close();

        parent::tearDown();
    }

    public function testItPersistsAndFindsDeviceById(): void
    {
        $device = $this->createAndPersistDevice();

        $this->entityManager->clear();

        $found = $this->repository->findById($device->getId());

        self::assertNotNull($found);
        self::assertSame($device->getId(), $found->getId());
        self::assertSame(
            'ESP32 Main Controller',
            $found->getName()->getValue()
        );
    }

    public function testItFindsDeviceByIdAndProject(): void
    {
        $projectId = Uuid::v4()->toRfc4122();
        $device = $this->createAndPersistDevice($projectId);

        $this->entityManager->clear();

        $found = $this->repository->findByIdAndProject(
            $device->getId(),
            $projectId
        );

        self::assertNotNull($found);
        self::assertSame($projectId, $found->getProjectId());
    }

    public function testItDoesNotFindDeviceUnderAnotherProject(): void
    {
        $device = $this->createAndPersistDevice();

        $wrongProjectId = Uuid::v4()->toRfc4122();

        $this->entityManager->clear();

        self::assertNull(
            $this->repository->findByIdAndProject(
                $device->getId(),
                $wrongProjectId
            )
        );
    }

    public function testItFindsDevicesByProject(): void
    {
        $projectId = Uuid::v4()->toRfc4122();

        $first = $this->createAndPersistDevice($projectId);
        $second = $this->createAndPersistDevice($projectId);

        $this->entityManager->clear();

        $devices = $this->repository->findByProject($projectId);

        self::assertCount(2, $devices);

        $deviceIds = array_map(
            static fn (Device $device): string => $device->getId(),
            $devices
        );

        self::assertContains($first->getId(), $deviceIds);
        self::assertContains($second->getId(), $deviceIds);
    }

    public function testItFindsOnlyActiveDevices(): void
    {
        $projectId = Uuid::v4()->toRfc4122();

        $activeDevice = $this->createAndPersistDevice($projectId);
        $activeDevice->activate();

        $this->createAndPersistDevice($projectId);

        $this->entityManager->flush();
        $this->entityManager->clear();

        $devices = $this->repository->findActiveByProject($projectId);

        self::assertCount(1, $devices);
        self::assertSame(
            DeviceStatus::ACTIVE,
            $devices[0]->getStatus()
        );
        self::assertSame(
            $activeDevice->getId(),
            $devices[0]->getId()
        );
    }

    public function testItRemovesDevice(): void
    {
        $device = $this->createAndPersistDevice();
        $deviceId = $device->getId();

        $this->repository->remove($device);

        $this->entityManager->clear();

        self::assertNull(
            $this->repository->findById($deviceId)
        );

        $this->createdDevices = [];
    }

    private function createAndPersistDevice(?string $projectId = null): Device
    {
        $device = Device::create(
            $projectId ?? Uuid::v4()->toRfc4122(),
            new DeviceName('ESP32 Main Controller')
        );

        $this->repository->save($device);
        $this->createdDevices[] = $device;

        return $device;
    }
}
