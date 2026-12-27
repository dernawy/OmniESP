<?php

declare(strict_types=1);

namespace App\Tests\Modules\Build\Unit\Application\Service;

use App\Modules\Build\Application\Contract\BuildJobDispatcherInterface;
use App\Modules\Build\Application\Service\BuildJobSubmissionService;
use App\Modules\Build\Domain\Entity\BuildJob;
use App\Modules\Build\Domain\Repository\BuildJobRepositoryInterface;
use App\Modules\Build\Domain\ValueObject\BuildTarget;
use App\Modules\Firmware\Application\Contract\FirmwareTransactionInterface;
use App\Modules\Firmware\Domain\Entity\Firmware;
use App\Modules\Firmware\Domain\Enum\FirmwareTargetType;
use App\Modules\Firmware\Domain\Repository\FirmwareRepositoryInterface;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationAttemptId;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationConfiguration;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationSnapshot;
use App\Modules\Firmware\Domain\ValueObject\FirmwareSourceFile;
use App\Modules\Firmware\Domain\ValueObject\FirmwareVersion;
use App\Modules\PlatformCatalog\Application\Contract\PlatformLookupInterface;
use DomainException;
use PHPUnit\Framework\TestCase;

final class BuildJobSubmissionServiceTest extends TestCase
{
    private function generatedFirmware(): Firmware
    {
        $firmware = Firmware::create('22222222-2222-4222-8222-222222222222', '33333333-3333-4333-8333-333333333333', 'Test', new FirmwareVersion('1.0.0'));
        $firmware->startGeneration(new FirmwareGenerationConfiguration(FirmwareTargetType::MCU, 'esp32', 'esp32dev', 'platformio', 'arduino'), new FirmwareGenerationSnapshot(['project_id' => 'test']), FirmwareGenerationAttemptId::generate());
        $firmware->completeGeneration([new FirmwareSourceFile('platformio.ini', '[env:esp32dev]')], $firmware->getGenerationAttemptId());
        return $firmware;
    }

    public function testItPersistsAndDispatchesAQueuedJob(): void
    {
        $repository = $this->createMock(BuildJobRepositoryInterface::class);
        $dispatcher = $this->createMock(BuildJobDispatcherInterface::class);
        $platformLookup = $this->createMock(PlatformLookupInterface::class);
        $firmwares = $this->createMock(FirmwareRepositoryInterface::class);
        $firmwares->method('findByIdForUpdate')->willReturn($this->generatedFirmware());
        $transaction = $this->createMock(FirmwareTransactionInterface::class);
        $transaction->method('transactional')->willReturnCallback(static fn (callable $operation): mixed => $operation());

        $target = new BuildTarget('ESP32', 'esp32dev');

        $platformLookup
            ->expects(self::once())
            ->method('isSelectable')
            ->with('ESP32')
            ->willReturn(true);

        $repository
            ->expects(self::once())
            ->method('save')
            ->with(self::callback(
                static fn (BuildJob $job): bool =>
                    $job->getStatus()->value === 'QUEUED'
                    && $job->getFirmwareId() === '11111111-1111-4111-8111-111111111111'
            ));

        $dispatcher
            ->expects(self::once())
            ->method('dispatch')
            ->with(self::isType('string'));

        $service = new BuildJobSubmissionService(
            $repository,
            $dispatcher,
            $platformLookup,
            $firmwares,
            $transaction,
        );

        $job = $service->submit(
            '11111111-1111-4111-8111-111111111111',
            '22222222-2222-4222-8222-222222222222',
            $target,
        );

        self::assertSame('ESP32', $job->getTarget()->platformCode);
        self::assertSame('esp32dev', $job->getTarget()->environment);
    }

    public function testItRejectsAnUnselectablePlatformBeforePersisting(): void
    {
        $repository = $this->createMock(BuildJobRepositoryInterface::class);
        $dispatcher = $this->createMock(BuildJobDispatcherInterface::class);
        $platformLookup = $this->createMock(PlatformLookupInterface::class);
        $firmwares = $this->createMock(FirmwareRepositoryInterface::class);
        $transaction = $this->createMock(FirmwareTransactionInterface::class);
        $transaction->method('transactional')->willReturnCallback(static fn (callable $operation): mixed => $operation());

        $platformLookup
            ->expects(self::once())
            ->method('isSelectable')
            ->with('ESP32')
            ->willReturn(false);

        $repository->expects(self::never())->method('save');
        $dispatcher->expects(self::never())->method('dispatch');

        $service = new BuildJobSubmissionService(
            $repository,
            $dispatcher,
            $platformLookup,
            $firmwares,
            $transaction,
        );

        $this->expectException(DomainException::class);

        $service->submit(
            '11111111-1111-4111-8111-111111111111',
            '22222222-2222-4222-8222-222222222222',
            new BuildTarget('ESP32', 'esp32dev'),
        );
    }

    public function testItLeavesThePersistedJobWhenDispatchFails(): void
    {
        $repository = $this->createMock(BuildJobRepositoryInterface::class);
        $dispatcher = $this->createMock(BuildJobDispatcherInterface::class);
        $platformLookup = $this->createMock(PlatformLookupInterface::class);
        $firmwares = $this->createMock(FirmwareRepositoryInterface::class);
        $firmwares->method('findByIdForUpdate')->willReturn($this->generatedFirmware());
        $transaction = $this->createMock(FirmwareTransactionInterface::class);
        $transaction->method('transactional')->willReturnCallback(static fn (callable $operation): mixed => $operation());

        $platformLookup
            ->method('isSelectable')
            ->willReturn(true);

        $repository
            ->expects(self::once())
            ->method('save');

        $dispatcher
            ->expects(self::once())
            ->method('dispatch')
            ->willThrowException(new \RuntimeException('Transport unavailable'));

        $service = new BuildJobSubmissionService(
            $repository,
            $dispatcher,
            $platformLookup,
            $firmwares,
            $transaction,
        );

        $this->expectException(\RuntimeException::class);

        $service->submit(
            '11111111-1111-4111-8111-111111111111',
            '22222222-2222-4222-8222-222222222222',
            new BuildTarget('ESP32', 'esp32dev'),
        );
    }
}
