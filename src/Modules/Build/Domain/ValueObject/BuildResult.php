<?php

declare(strict_types=1);

namespace App\Modules\Build\Domain\ValueObject;

use InvalidArgumentException;

final readonly class BuildResult
{
    /**
     * @param list<BuildArtifact> $artifacts
     */
    private function __construct(public bool $successful, public ?int $exitCode, public int $durationMilliseconds, public string $standardOutput, public string $standardError, public array $artifacts,) {

        if ($durationMilliseconds < 0) {
            throw new InvalidArgumentException('Build duration cannot be negative.');
        }

        foreach ($artifacts as $artifact) {
            if (!$artifact instanceof BuildArtifact) {
                throw new InvalidArgumentException('Every build artifact must be a BuildArtifact instance.');
            }
        }

        if ($successful && $exitCode !== 0) {
            throw new InvalidArgumentException('A successful build must have exit code zero.');
        }

        if (!$successful && $exitCode === 0) {
            throw new InvalidArgumentException('A failed build cannot have exit code zero.');
        }

        if ($successful && $exitCode === null) {
            throw new InvalidArgumentException('A successful build must have an exit code.');
        }
    }

    /**
     * @param list<BuildArtifact> $artifacts
     */
    public static function success(int $durationMilliseconds, string $standardOutput = '', string $standardError = '', array $artifacts = [],): self {
        return new self(successful: true, exitCode: 0, durationMilliseconds: $durationMilliseconds, standardOutput: $standardOutput, standardError: $standardError, artifacts: $artifacts,);
    }

    public static function failure(?int $exitCode, int $durationMilliseconds, string $standardOutput = '', string $standardError = '',): self {
        return new self(successful: false, exitCode: $exitCode, durationMilliseconds: $durationMilliseconds, standardOutput: $standardOutput, standardError: $standardError, artifacts: [],);
    }

    /**
     * @return list<BuildArtifact>
     */
    public function getArtifacts(): array
    {
        return $this->artifacts;
    }

    /**
     * @return array{
     *     successful: bool,
     *     exitCode: int|null,
     *     durationMilliseconds: int,
     *     standardOutput: string,
     *     standardError: string,
     *     artifacts: list<array<string, mixed>>
     * }
     */
    public function toArray(): array
    {
        return [
            'successful' => $this->successful,
            'exitCode' => $this->exitCode,
            'durationMilliseconds' => $this->durationMilliseconds,
            'standardOutput' => $this->standardOutput,
            'standardError' => $this->standardError,
            'artifacts' => array_map(static fn (BuildArtifact $artifact): array => $artifact->toArray(), $this->artifacts,),
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $artifacts = [];

        foreach (($data['artifacts'] ?? []) as $artifactData) {

            if (!is_array($artifactData)) {
                throw new InvalidArgumentException('Invalid build artifact data.');
            }

            $artifacts[] = BuildArtifact::fromArray($artifactData);
        }

        return new self(successful: (bool) ($data['successful'] ?? false), exitCode: isset($data['exitCode']) ? (int) $data['exitCode'] : null, durationMilliseconds: (int) ($data['durationMilliseconds'] ?? -1), standardOutput: (string) ($data['standardOutput'] ?? ''), standardError: (string) ($data['standardError'] ?? ''), artifacts: $artifacts,);
    }
}
