<?php

declare(strict_types=1);

namespace App\Modules\Build\Application\Service;

use App\Modules\Build\Application\Contract\BuildCompilerInterface;
use App\Modules\Build\Application\Contract\BuildCompilerResolverInterface;
use App\Modules\Build\Domain\ValueObject\BuildTarget;
use DomainException;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

final readonly class BuildCompilerResolver implements BuildCompilerResolverInterface
{
    /**
     * @var list<BuildCompilerInterface>
     */
    private array $compilers;

    /**
     * @param iterable<BuildCompilerInterface> $compilers
     */
    public function __construct(#[AutowireIterator('app.build_compiler')] iterable $compilers,) {
        $this->compilers = is_array($compilers) ? array_values($compilers) : iterator_to_array($compilers);
    }

    public function resolve(BuildTarget $target): BuildCompilerInterface
    {
        foreach ($this->compilers as $compiler) {
            if ($compiler->supports($target)) {
                return $compiler;
            }
        }

        throw new DomainException(sprintf('No compiler supports platform "%s" and environment "%s".', $target->platformCode, $target->environment,));
    }
}
