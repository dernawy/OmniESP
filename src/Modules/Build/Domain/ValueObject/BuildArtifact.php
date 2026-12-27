<?php

declare(strict_types=1);

namespace App\Modules\Build\Domain\ValueObject;

use App\Modules\Build\Domain\Enum\BuildArtifactType;
use InvalidArgumentException;

final readonly class BuildArtifact
{
    public function __construct(public BuildArtifactType $type, public string $fileName, public string $relativePath, public string $mediaType, public int $sizeBytes, public string $sha256,) {

        if (trim($fileName) === '' || strlen($fileName) > 255) {
            throw new InvalidArgumentException('Invalid artifact file name.');
        }

        if (str_contains($fileName, '/') || str_contains($fileName, '\\') || $fileName === '.' || $fileName === '..') {
            throw new InvalidArgumentException('Artifact file name must not contain a path.');
        }

        if ($relativePath === '' || str_starts_with($relativePath, '/') || str_starts_with($relativePath, '\\') || preg_match('/^[A-Za-z]:/', $relativePath)) {
            throw new InvalidArgumentException('Artifact path must be relative.');
        }

        $normalizedPath = str_replace('\\', '/', $relativePath);
        $segments = explode('/', $normalizedPath);

        foreach ($segments as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                throw new InvalidArgumentException('Artifact path contains an invalid segment.');
            }
        }

        if (strlen($relativePath) > 1024) {
            throw new InvalidArgumentException('Artifact path is too long.');
        }

        if (trim($mediaType) === '' || strlen($mediaType) > 150) {
            throw new InvalidArgumentException('Invalid artifact media type.');
        }

        if ($sizeBytes < 0) {
            throw new InvalidArgumentException('Artifact size cannot be negative.');
        }

        if (!preg_match('/^[a-f0-9]{64}$/D', strtolower($sha256))) {
            throw new InvalidArgumentException('Artifact SHA-256 checksum must contain 64 hexadecimal characters.');
        }
    }

    /**
     * @return array{
     *     type: string,
     *     fileName: string,
     *     relativePath: string,
     *     mediaType: string,
     *     sizeBytes: int,
     *     sha256: string
     * }
     */
    public function toArray(): array
    {
        return [
            'type' => $this->type->value,
            'fileName' => $this->fileName,
            'relativePath' => str_replace('\\', '/', $this->relativePath),
            'mediaType' => $this->mediaType,
            'sizeBytes' => $this->sizeBytes,
            'sha256' => strtolower($this->sha256),
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(type: BuildArtifactType::from((string) ($data['type'] ?? '')), fileName: (string) ($data['fileName'] ?? ''), relativePath: (string) ($data['relativePath'] ?? ''), mediaType: (string) ($data['mediaType'] ?? ''), sizeBytes: (int) ($data['sizeBytes'] ?? -1), sha256: (string) ($data['sha256'] ?? ''),);
    }
}
