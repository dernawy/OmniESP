<?php

declare(strict_types=1);

namespace App\Modules\Build\Domain\ValueObject;

use InvalidArgumentException;

final readonly class BuildTarget
{
    public string $platformCode;

    public string $environment;

    public function __construct(string $platformCode, string $environment,) {

        $platformCode = strtoupper(trim($platformCode));
        $environment = trim($environment);

        if (!preg_match('/^[A-Z][A-Z0-9_]{1,99}$/D', $platformCode)) {
            throw new InvalidArgumentException('Invalid build platform code.');
        }

        if ($environment === '' || strlen($environment) > 100) {
            throw new InvalidArgumentException('Invalid build environment.');
        }

        if (!preg_match('/^[a-zA-Z0-9_.-]+$/D', $environment)) {
            throw new InvalidArgumentException('Build environment contains unsupported characters.');
        }

        $this->platformCode = $platformCode;
        $this->environment = $environment;
    }

    public function equals(self $other): bool
    {
        return $this->platformCode === $other->platformCode && $this->environment === $other->environment;
    }
}
