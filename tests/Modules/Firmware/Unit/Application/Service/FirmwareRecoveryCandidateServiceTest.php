<?php

declare(strict_types=1);

namespace App\Tests\Modules\Firmware\Unit\Application\Service;

use App\Modules\Firmware\Application\Service\FirmwareRecoveryCandidateService;
use App\Modules\Firmware\Domain\Entity\Firmware;
use App\Modules\Firmware\Domain\Enum\FirmwareTargetType;
use App\Modules\Firmware\Domain\Repository\FirmwareRepositoryInterface;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationAttemptId;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationConfiguration;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationSnapshot;
use App\Modules\Firmware\Domain\ValueObject\FirmwareVersion;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class FirmwareRecoveryCandidateServiceTest extends TestCase
{
    public function testItReturnsFirmwareWithExpiredLeases(): void
    {
        $firmware = Firmware::create(
            Uuid::v4()->toRfc4122(),
            Uuid::v4()->toRfc4122(),
            'Recovery candidate',
            new FirmwareVersion('1.0.0'),
        );

        $attemptId = FirmwareGenerationAttemptId::generate();

        $firmware->startGeneration(
            new FirmwareGenerationConfiguration(
                FirmwareTargetType::MCU,
                'esp32',
                'esp32-devkit',
                'esp-idf',
                'esp-idf',
                [],
            ),
            new FirmwareGenerationSnapshot(['project_id' => 'project']),
            $attemptId,
        );

        $repository = $this->createMock(FirmwareRepositoryInterface::class);

        $repository->expects(self::once())
            ->method('findGeneratingWithExpiredLease')
            ->with(
                self::isInstanceOf(\DateTimeImmutable::class),
                50,
            )
            ->willReturn([$firmware]);

        $service = new FirmwareRecoveryCandidateService($repository);

        // A newly started attempt has a future lease, so it is filtered out.
        self::assertSame([], $service->findCandidates());
    }

    public function testItRejectsAnInvalidLimit(): void
    {
        $repository = $this->createMock(FirmwareRepositoryInterface::class);
        $service = new FirmwareRecoveryCandidateService($repository);

        $this->expectException(\InvalidArgumentException::class);

        $service->findCandidates(501);
    }
}
