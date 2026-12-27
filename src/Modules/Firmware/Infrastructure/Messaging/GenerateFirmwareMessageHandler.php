<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Infrastructure\Messaging;

use App\Modules\Firmware\Application\Message\GenerateFirmwareMessage;
use App\Modules\Firmware\Application\Service\FirmwareGenerationService;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationAttemptId;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Throwable;

#[AsMessageHandler]
final readonly class GenerateFirmwareMessageHandler
{
    public function __construct(private FirmwareGenerationService $generationService, private LoggerInterface $logger,) {
    }

    public function __invoke(GenerateFirmwareMessage $message): void
    {
        $attemptId = new FirmwareGenerationAttemptId($message->attemptId);

        try {
            $this->generationService->generateQueued($message->firmwareId, $attemptId,);
        }
        catch (Throwable $exception) {

            try {

                $this->generationService->failQueuedGeneration($message->firmwareId, $attemptId, 'Firmware generation could not start. Please try again or contact support.',);
            }
            catch (Throwable $failureException) {
                $this->logger->critical(
                    'Queued firmware generation failure could not be synchronized.',
                    [
                        'firmware_id' => $message->firmwareId,
                        'attempt_id' => $message->attemptId,
                        'exception' => $failureException,
                        'original_exception' => $exception,
                    ],
                );
            }

            $this->logger->error('Asynchronous firmware generation failed.', [
                'firmware_id' => $message->firmwareId,
                'attempt_id' => $message->attemptId,
                'exception' => $exception,
            ]);
        }
    }
}
