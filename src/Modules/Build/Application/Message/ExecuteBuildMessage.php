<?php

declare(strict_types=1);

namespace App\Modules\Build\Application\Message;

use InvalidArgumentException;

final readonly class ExecuteBuildMessage
{
    public function __construct(public string $buildJobId,) {
        if (trim($buildJobId) === '') {
            throw new InvalidArgumentException('Build job ID cannot be empty.');
        }
    }
}
