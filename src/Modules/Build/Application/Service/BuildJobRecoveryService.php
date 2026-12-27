<?php

declare(strict_types=1);

namespace App\Modules\Build\Application\Service;

use App\Modules\Build\Application\Contract\BuildJobDispatcherInterface;
use App\Modules\Build\Domain\Repository\BuildJobRepositoryInterface;
use DateTimeImmutable;
use Psr\Log\LoggerInterface;
use Throwable;
use DomainException;

final readonly class BuildJobRecoveryService
{
    public function __construct(private BuildJobRepositoryInterface $buildJobRepository, private BuildJobDispatcherInterface $dispatcher, private LoggerInterface $logger, private int $staleAfterSeconds = 900, private int $batchSize = 50,) {
        if ($this->staleAfterSeconds < 1) {
            throw new DomainException('Build recovery timeout must be greater than zero.',);
        }

        if ($this->batchSize < 1 || $this->batchSize > 500) {
            throw new DomainException('Build recovery batch size must be between 1 and 500.',);
        }
    }

    /**
     * @return array{
     *     recovered: int,
     *     dispatched: int,
     *     dispatch_failed: int
     * }
     * @throws \Exception
     */
    public function recoverAndDispatch(): array
    {
        $cutoff = new DateTimeImmutable(sprintf('-%d seconds', $this->staleAfterSeconds),);

        $recoveredJobs = $this->buildJobRepository->recoverStaleRunning($cutoff, $this->batchSize,);

        $queuedJobs = $this->buildJobRepository->findQueued($this->batchSize,);

        $dispatched = 0;
        $dispatchFailed = 0;

        foreach ($queuedJobs as $job) {

            try {
                $this->dispatcher->dispatch($job->getId());

                ++$dispatched;
            } catch (Throwable $exception) {
                ++$dispatchFailed;

                $this->logger->error('Unable to dispatch queued build job during recovery.', ['build_job_id' => $job->getId(), 'exception' => $exception,],);
            }
        }

        return [
            'recovered' => count($recoveredJobs),
            'dispatched' => $dispatched,
            'dispatch_failed' => $dispatchFailed,
        ];
    }
}
