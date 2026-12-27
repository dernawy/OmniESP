<?php

declare(strict_types=1);

namespace App\Modules\Build\Application\Contract;

use App\Modules\Build\Domain\ValueObject\BuildTarget;

interface BuildCompilerResolverInterface
{
    public function resolve(BuildTarget $target): BuildCompilerInterface;
}
