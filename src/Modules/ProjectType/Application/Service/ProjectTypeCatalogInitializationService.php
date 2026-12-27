<?php

declare(strict_types=1);

namespace App\Modules\ProjectType\Application\Service;

use App\Modules\ProjectType\Domain\Entity\ProjectType;
use App\Modules\ProjectType\Domain\Enum\ProjectTypeStatus;
use App\Modules\ProjectType\Domain\Repository\ProjectTypeRepositoryInterface;
use App\Modules\ProjectType\Domain\ValueObject\ProjectTypeCode;
use App\Modules\ProjectType\Domain\ValueObject\ProjectTypeDescription;
use App\Modules\ProjectType\Domain\ValueObject\ProjectTypeName;

/**
 * Initializes the standard selectable project types.
 *
 * Existing records are preserved. Missing records are created and new
 * or existing DRAFT records from this standard catalog are activated.
 * Deprecated and archived records are never reactivated.
 */
final readonly class ProjectTypeCatalogInitializationService
{
    private const DEFINITIONS = [
        [
            'code' => 'internet-radio',
            'name' => 'Internet Radio',
            'description' => 'An embedded project for receiving and playing Internet radio streams.',
        ],
        [
            'code' => 'mp3-player',
            'name' => 'MP3 Player',
            'description' => 'An embedded project for playing audio files from supported storage sources.',
        ],
        [
            'code' => 'sensor-acquisition',
            'name' => 'Sensor Acquisition',
            'description' => 'An embedded project for acquiring and processing data from connected sensors.',
        ],
        [
            'code' => 'other',
            'name' => 'Other',
            'description' => 'A general embedded project that does not belong to another predefined project type.',
        ],
    ];

    public function __construct(private ProjectTypeRepositoryInterface $projectTypeRepository,) {
    }

    /**
     * @return array{
     *     created: int,
     *     activated: int,
     *     existing: int,
     *     selectable: int
     * }
     */
    public function initialize(): array
    {
        $created = 0;
        $activated = 0;
        $existing = 0;

        foreach (self::DEFINITIONS as $definition) {

            $code = new ProjectTypeCode($definition['code']);

            $projectType = $this->projectTypeRepository->findByCode($code);

            if ($projectType === null) {

                $projectType = ProjectType::create($code, new ProjectTypeName($definition['name']), new ProjectTypeDescription($definition['description']),);

                $projectType->activate();

                $this->projectTypeRepository->save($projectType);

                ++$created;
                ++$activated;

                continue;
            }

            ++$existing;

            if ($projectType->getStatus() === ProjectTypeStatus::DRAFT) {
                $projectType->activate();

                $this->projectTypeRepository->save($projectType);

                ++$activated;
            }
        }

        return [
            'created' => $created,
            'activated' => $activated,
            'existing' => $existing,
            'selectable' => count($this->projectTypeRepository->findAllSelectable()),
        ];
    }
}
