<?php

declare(strict_types=1);

namespace App\Modules\Deployment\Application\DTO;

use App\Modules\Deployment\Domain\Enum\DeploymentStrategy;
use DomainException;
use Symfony\Component\Uid\Uuid;
use Closure;

final readonly class DeploymentExecutionRequest
{
    public function __construct(public string $deploymentId, public string $deviceId, public DeploymentStrategy $strategy, public string $firmwareBinaryPath, public int $timeoutSeconds = 600, private ?Closure $heartbeatCallback = null,) {

        $this->assertUuid($this->deploymentId, 'Deployment ID');
        $this->assertUuid($this->deviceId, 'Device ID');

        if (trim($this->firmwareBinaryPath) === '') {
            throw new DomainException('Firmware binary path cannot be empty.',);
        }

        if (str_contains($this->firmwareBinaryPath, "\0")) {
            throw new DomainException('Firmware binary path contains an invalid null byte.',);
        }

        if ($this->timeoutSeconds < 1 || $this->timeoutSeconds > 3600) {
            throw new DomainException('Deployment timeout must be between 1 and 3600 seconds.',);
        }
    }

    public function refreshHeartbeat(): bool
    {
        if ($this->heartbeatCallback === null) {
            return false;
        }

        return ($this->heartbeatCallback)();
    }

    private function assertUuid(string $value, string $field): void
    {
        if (!Uuid::isValid($value)) {
            throw new DomainException(sprintf('%s must be a valid UUID.', $field,));
        }
    }
}
