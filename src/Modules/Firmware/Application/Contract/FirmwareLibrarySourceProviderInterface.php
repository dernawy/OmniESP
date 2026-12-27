<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Application\Contract;

use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationSnapshot;
use App\Modules\Firmware\Domain\ValueObject\FirmwareSourceFile;

interface FirmwareLibrarySourceProviderInterface
{
    /**
     * Resolves the selected libraries from the immutable generation snapshot.
     *
     * @return iterable<FirmwareSourceFile>
     */
    public function provide(FirmwareGenerationSnapshot $snapshot,): iterable;
}
