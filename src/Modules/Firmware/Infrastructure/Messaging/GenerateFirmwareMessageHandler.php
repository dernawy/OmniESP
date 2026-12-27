<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Infrastructure\Messaging;

use App\Modules\Firmware\Application\Message\GenerateFirmwareMessage;
use App\Modules\Firmware\Application\Service\FirmwareGenerationService;
use App\Modules\Firmware\Domain\Entity\Firmware;
use App\Modules\Firmware\Domain\Enum\FirmwareStatus;
use App\Modules\Firmware\Domain\Repository\FirmwareRepositoryInterface;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationAttemptId;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Throwable;

#[AsMessageHandler]
final readonly class GenerateFirmwareMessageHandler
{
    public function __construct(
        private FirmwareGenerationService $generationService,
        private FirmwareRepositoryInterface $firmwareRepository,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(GenerateFirmwareMessage $message): void
    {
        try {
            $this->generationService->generateQueued($message->firmwareId, new FirmwareGenerationAttemptId($message->attemptId),);
        }
        catch (Throwable $exception) {
            $firmware = $this->firmwareRepository->findById($message->firmwareId);

            if ($firmware instanceof Firmware && $firmware->getStatus() === FirmwareStatus::QUEUED && $firmware->getGenerationAttemptId()?->getValue() === $message->attemptId) {
                $firmware->failQueuedGeneration('Firmware generation could not start. Please try again or contact support.',);

                $this->firmwareRepository->save($firmware);
            }

            $this->logger->error('Asynchronous firmware generation failed.', [
                'firmware_id' => $message->firmwareId,
                'attempt_id' => $message->attemptId,
                'exception' => $exception,
            ]);
        }
    }
}
