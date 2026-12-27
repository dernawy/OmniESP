<?php


declare(strict_types=1);

namespace App\Tests\Modules\Firmware\Unit\Domain\Entity;

use App\Modules\Firmware\Domain\Entity\Firmware;
use App\Modules\Firmware\Domain\Enum\FirmwareStatus;
use App\Modules\Firmware\Domain\Enum\FirmwareTargetType;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationAttemptId;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationConfiguration;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationSnapshot;
use App\Modules\Firmware\Domain\ValueObject\FirmwareSourceFile;
use App\Modules\Firmware\Domain\ValueObject\FirmwareSourceFileMetadata;
use App\Modules\Firmware\Domain\ValueObject\FirmwareVersion;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class FirmwareTest extends TestCase
{
    private function createFirmware(): Firmware
    {
        return Firmware::create(
            Uuid::v4()->toRfc4122(),
            Uuid::v4()->toRfc4122(),
            'Test firmware',
            new FirmwareVersion('1.0.0'),
        );
    }

    private function createConfiguration(): FirmwareGenerationConfiguration
    {
        return new FirmwareGenerationConfiguration(
            FirmwareTargetType::MCU,
            'esp32',
            'esp32-devkit',
            'esp-idf',
            'esp-idf',
            [],
        );
    }

    private function createSnapshot(): FirmwareGenerationSnapshot
    {
        return new FirmwareGenerationSnapshot([
            'project_id' => Uuid::v4()->toRfc4122(),
            'features' => [],
        ]);
    }

    public function testItCreatesFirmwareInDraftStatus(): void
    {
        $firmware = $this->createFirmware();

        self::assertSame(FirmwareStatus::DRAFT, $firmware->getStatus());
        self::assertSame('Test firmware', $firmware->getName());
        self::assertSame('1.0.0', $firmware->getVersion()->getValue());
        self::assertNull($firmware->getGenerationAttemptId());
        self::assertSame([], $firmware->getSourceFiles());
    }

    public function testDeletedFirmwareIsSoftDeletedAndCannotBeEdited(): void
    {
        $firmware = $this->createFirmware();
        $firmware->markDeleted();
        self::assertTrue($firmware->isDeleted());
        self::assertNotNull($firmware->getDeletedAt());
        $this->expectException(\DomainException::class);
        $firmware->assertEditable();
    }

    public function testItRenamesDraftFirmware(): void
    {
        $firmware = $this->createFirmware();

        $firmware->rename('Updated firmware');

        self::assertSame('Updated firmware', $firmware->getName());
    }

    public function testItQueuesGenerationWithoutInventingProgress(): void
    {
        $firmware = $this->createFirmware();
        $snapshot = $this->createSnapshot();
        $attemptId = FirmwareGenerationAttemptId::generate();

        $firmware->queueGeneration(
            $this->createConfiguration(),
            $snapshot,
            $attemptId,
        );

        self::assertSame(FirmwareStatus::QUEUED, $firmware->getStatus());
        self::assertSame($snapshot->getChecksum(), $firmware->getGenerationSnapshotChecksum());
        self::assertTrue($firmware->getGenerationAttemptId()?->equals($attemptId));
        self::assertNull($firmware->getGenerationProgress());
        self::assertSame('Waiting for a generation worker.', $firmware->getGenerationMessage());
    }

    public function testRequeuingInvalidFirmwareClearsThePreviousAttempt(): void
    {
        $firmware = $this->createFirmware();

        $oldAttempt = FirmwareGenerationAttemptId::generate();

        $firmware->startGeneration(
            $this->createConfiguration(),
            $this->createSnapshot(),
            $oldAttempt,
        );

        $firmware->failGeneration($oldAttempt, 'Previous attempt failed.');

        $newAttempt = FirmwareGenerationAttemptId::generate();

        $firmware->queueGeneration(
            $this->createConfiguration(),
            $this->createSnapshot(),
            $newAttempt,
        );

        self::assertSame(FirmwareStatus::QUEUED, $firmware->getStatus());
        self::assertTrue($firmware->getGenerationAttemptId()?->equals($newAttempt));
        self::assertFalse($firmware->getGenerationAttemptId()?->equals($oldAttempt));
        self::assertNull($firmware->getGenerationStartedAt());
        self::assertNull($firmware->getGenerationLeaseExpiresAt());
    }

    public function testQueuedGenerationCanStartAndReportStageMessages(): void
    {
        $firmware = $this->createFirmware();
        $snapshot = $this->createSnapshot();
        $attemptId = FirmwareGenerationAttemptId::generate();

        $firmware->queueGeneration(
            $this->createConfiguration(),
            $snapshot,
            $attemptId,
        );

        $firmware->startGeneration(
            $this->createConfiguration(),
            $snapshot,
            $attemptId,
        );

        self::assertSame(FirmwareStatus::GENERATING, $firmware->getStatus());
        self::assertTrue($firmware->getGenerationAttemptId()?->equals($attemptId));
        self::assertNull($firmware->getGenerationProgress());

        $firmware->reportGenerationProgress($attemptId, null, 'Preparing sources.');

        self::assertNull($firmware->getGenerationProgress());
        self::assertSame('Preparing sources.', $firmware->getGenerationMessage());
    }

    public function testItStartsGenerationAndCreatesLease(): void
    {
        $firmware = $this->createFirmware();
        $attemptId = FirmwareGenerationAttemptId::generate();

        $firmware->startGeneration(
            $this->createConfiguration(),
            $this->createSnapshot(),
            $attemptId,
        );

        self::assertSame(FirmwareStatus::GENERATING, $firmware->getStatus());
        self::assertTrue($firmware->getGenerationAttemptId()?->equals($attemptId));
        self::assertNotNull($firmware->getGenerationStartedAt());
        self::assertNotNull($firmware->getGenerationHeartbeatAt());
        self::assertNotNull($firmware->getGenerationLeaseExpiresAt());
        self::assertNotNull($firmware->getGenerationConfiguration());
        self::assertNotNull($firmware->getGenerationSnapshot());
    }

    /**
     * @throws \DateMalformedStringException
     */
    public function testItRenewsTheGenerationLease(): void
    {
        $firmware = $this->createFirmware();
        $attemptId = FirmwareGenerationAttemptId::generate();
        $now = new \DateTimeImmutable();

        $firmware->startGeneration(
            $this->createConfiguration(),
            $this->createSnapshot(),
            $attemptId,
        );

        $firmware->renewGenerationLease($attemptId, 300, $now);

        self::assertEquals(
            $now,
            $firmware->getGenerationHeartbeatAt(),
        );

        self::assertEquals(
            $now->modify('+300 seconds'),
            $firmware->getGenerationLeaseExpiresAt(),
        );
    }

    /**
     * @throws \DateMalformedStringException
     */
    public function testItRejectsLeaseRenewalForAnotherAttempt(): void
    {
        $firmware = $this->createFirmware();

        $firmware->startGeneration(
            $this->createConfiguration(),
            $this->createSnapshot(),
            FirmwareGenerationAttemptId::generate(),
        );

        $this->expectException(\DomainException::class);

        $firmware->renewGenerationLease(
            FirmwareGenerationAttemptId::generate(),
        );
    }

    public function testItRejectsInvalidLeaseDuration(): void
    {
        $firmware = $this->createFirmware();
        $attemptId = FirmwareGenerationAttemptId::generate();

        $firmware->startGeneration(
            $this->createConfiguration(),
            $this->createSnapshot(),
            $attemptId,
        );

        $this->expectException(\InvalidArgumentException::class);

        $firmware->renewGenerationLease($attemptId, 10);
    }

    public function testItDetectsAnExpiredLease(): void
    {
        $firmware = $this->createFirmware();
        $attemptId = FirmwareGenerationAttemptId::generate();
        $now = new \DateTimeImmutable();

        $firmware->startGeneration(
            $this->createConfiguration(),
            $this->createSnapshot(),
            $attemptId,
        );

        self::assertTrue(
            $firmware->hasExpiredGenerationLease(
                $now->modify('+121 seconds'),
            ),
        );

        self::assertFalse(
            $firmware->hasExpiredGenerationLease(
                $now->modify('+30 seconds'),
            ),
        );
    }

    public function testItCompletesGenerationWithMetadata(): void
    {
        $firmware = $this->createFirmware();
        $attemptId = FirmwareGenerationAttemptId::generate();

        $firmware->startGeneration(
            $this->createConfiguration(),
            $this->createSnapshot(),
            $attemptId,
        );

        $source = new FirmwareSourceFile(
            'src/main.cpp',
            'void setup() {}',
        );

        $metadata = FirmwareSourceFileMetadata::fromSourceFile($source);

        $firmware->completeGeneration([$metadata], $attemptId);

        self::assertSame(FirmwareStatus::GENERATED, $firmware->getStatus());
        self::assertCount(1, $firmware->getSourceFiles());
        self::assertNotNull($firmware->getManifestChecksum());
        self::assertNotNull($firmware->getGeneratedAt());
        self::assertNull($firmware->getGenerationHeartbeatAt());
        self::assertNull($firmware->getGenerationLeaseExpiresAt());
    }

    public function testItRejectsCompletionByAnotherAttempt(): void
    {
        $firmware = $this->createFirmware();

        $firmware->startGeneration(
            $this->createConfiguration(),
            $this->createSnapshot(),
            FirmwareGenerationAttemptId::generate(),
        );

        $this->expectException(\DomainException::class);

        $firmware->completeGeneration(
            [
                FirmwareSourceFileMetadata::fromSourceFile(
                    new FirmwareSourceFile('main.cpp', 'int main() {}'),
                ),
            ],
            FirmwareGenerationAttemptId::generate(),
        );
    }

    public function testItFailsGenerationForTheCurrentAttempt(): void
    {
        $firmware = $this->createFirmware();
        $attemptId = FirmwareGenerationAttemptId::generate();

        $firmware->startGeneration(
            $this->createConfiguration(),
            $this->createSnapshot(),
            $attemptId,
        );

        $firmware->failGeneration($attemptId);

        self::assertSame(FirmwareStatus::INVALID, $firmware->getStatus());
        self::assertSame([], $firmware->getSourceFiles());
        self::assertNull($firmware->getGenerationLeaseExpiresAt());
    }

    public function testItReopensGeneratedFirmwareAndClearsGenerationData(): void
    {
        $firmware = $this->createFirmware();
        $attemptId = FirmwareGenerationAttemptId::generate();

        $firmware->startGeneration(
            $this->createConfiguration(),
            $this->createSnapshot(),
            $attemptId,
        );

        $firmware->completeGeneration(
            [
                FirmwareSourceFileMetadata::fromSourceFile(
                    new FirmwareSourceFile('main.cpp', 'int main() {}'),
                ),
            ],
            $attemptId,
        );

        $firmware->reopen();

        self::assertSame(FirmwareStatus::DRAFT, $firmware->getStatus());
        self::assertSame([], $firmware->getSourceFiles());
        self::assertNull($firmware->getGenerationAttemptId());
        self::assertNull($firmware->getGenerationSnapshot());
        self::assertNull($firmware->getManifestChecksum());
    }

    public function testItCannotArchiveWhileGenerating(): void
    {
        $firmware = $this->createFirmware();

        $firmware->startGeneration(
            $this->createConfiguration(),
            $this->createSnapshot(),
            FirmwareGenerationAttemptId::generate(),
        );

        $this->expectException(\DomainException::class);

        $firmware->archive();
    }
}
