<?php

declare(strict_types=1);

namespace App\Modules\Build\Application\Service;

use App\Modules\Build\Application\Contract\BuildJobDispatcherInterface;
use App\Modules\Build\Domain\Entity\BuildJob;
use App\Modules\Build\Domain\Repository\BuildJobRepositoryInterface;
use App\Modules\Build\Domain\ValueObject\BuildTarget;
use App\Modules\Firmware\Application\Contract\FirmwareTransactionInterface;
use App\Modules\Firmware\Domain\Enum\FirmwareStatus;
use App\Modules\Firmware\Domain\Repository\FirmwareRepositoryInterface;
use App\Modules\PlatformCatalog\Application\Contract\PlatformLookupInterface;
use DomainException;

final readonly class BuildJobSubmissionService
{
    public function __construct(private BuildJobRepositoryInterface $buildJobRepository, private BuildJobDispatcherInterface $dispatcher, private PlatformLookupInterface $platformLookup, private FirmwareRepositoryInterface $firmwares, private FirmwareTransactionInterface $transaction,) {
    }

    public function submit(string $firmwareId, string $projectId, BuildTarget $target, ?string $submittedByUserId = null,): BuildJob {

        if (!$this->platformLookup->isSelectable($target->platformCode)) {
            throw new DomainException(sprintf('Platform "%s" is not selectable for compilation.', $target->platformCode,));
        }

        $job = $this->transaction->transactional(function () use ($firmwareId, $projectId, $target, $submittedByUserId): BuildJob {
            $firmware = $this->firmwares->findByIdForUpdate($firmwareId);
            if ($firmware === null || $firmware->getProjectId() !== $projectId || $firmware->isDeleted()) {
                throw new DomainException('Firmware is unavailable for compilation.');
            }
            if ($firmware->getStatus() !== FirmwareStatus::GENERATED) {
                throw new DomainException('Generated firmware source is required before compilation.');
            }
            $created = BuildJob::create(firmwareId: $firmwareId, projectId: $projectId, target: $target, submittedByUserId: $submittedByUserId);
            $this->buildJobRepository->save($created);
            return $created;
        });

        // Persist first. If dispatch fails, the queued job remains available
        // for a recovery process to redispatch later.
        $this->dispatcher->dispatch($job->getId());

        return $job;
    }
}
