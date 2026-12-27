<?php

declare(strict_types=1);

namespace App\Modules\Deployment\Application\DTO;

use InvalidArgumentException;

final readonly class DeploymentExecutionResult
{
    private function __construct(private bool $successful, private ?string $message,) {
    }

    public static function success(): self
    {
        return new self(true, null);
    }

    public static function failure(string $message): self
    {
        $message = trim($message);

        if ($message === '') {
            throw new InvalidArgumentException('A deployment failure message cannot be empty.',);
        }

        if (mb_strlen($message) > 5000) {
            throw new InvalidArgumentException('The deployment failure message cannot exceed 5000 characters.',);
        }

        return new self(false, $message);
    }

    public function isSuccessful(): bool
    {
        return $this->successful;
    }

    public function getMessage(): ?string
    {
        return $this->message;
    }
}
