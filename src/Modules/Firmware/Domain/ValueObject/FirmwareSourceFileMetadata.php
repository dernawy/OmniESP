<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Domain\ValueObject;

/**
 * Represents the persisted metadata of a generated firmware source file.
 *
 * The source contents are stored separately by FirmwareArtifactStorageInterface.
 * This value object contains no source contents.
 */
final readonly class FirmwareSourceFileMetadata
{
    private string $path;

    private string $checksum;

    private int $size;

    /**
     * @throws \InvalidArgumentException When metadata is invalid.
     */
    public function __construct(string $path, string $checksum, int $size)
    {
        $path = trim($path);
        $checksum = strtolower(trim($checksum));

        if ($path === '' || strlen($path) > 512 || str_contains($path, "\0") || str_contains($path, '\\') || str_starts_with($path, '/') || preg_match('/^[a-zA-Z]:/', $path) === 1 || preg_match('/[\x00-\x1F\x7F]/', $path) === 1) {
            throw new \InvalidArgumentException('The firmware source-file path is invalid.',);
        }

        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..' || strlen($segment) > 255 || str_ends_with($segment, '.') || str_ends_with($segment, ' ') || preg_match('/[<>:"|?*]/', $segment) === 1 || preg_match('/^(CON|PRN|AUX|NUL|COM[1-9]|LPT[1-9])(?:\.|$)/i', $segment,) === 1) {
                throw new \InvalidArgumentException('The firmware source-file path contains an invalid segment.',);
            }
        }

        if (preg_match('/^[a-f0-9]{64}$/D', $checksum) !== 1) {
            throw new \InvalidArgumentException('The firmware source-file checksum must be a SHA-256 hash.',);
        }

        if ($size < 0 || $size > 25 * 1024 * 1024) {
            throw new \InvalidArgumentException('The firmware source-file size is outside the permitted range of 0 to 25 MiB.',);
        }

        $this->path = $path;
        $this->checksum = $checksum;
        $this->size = $size;
    }

    public static function fromSourceFile(FirmwareSourceFile $file): self
    {
        return new self($file->getPath(), $file->getChecksum(), $file->getSize());
    }

    public function getPath(): string
    {
        return $this->path;
    }

    public function getChecksum(): string
    {
        return $this->checksum;
    }

    public function getSize(): int
    {
        return $this->size;
    }

    public function hasSamePath(self $other): bool
    {
        return $this->path === $other->path;
    }

    public function matchesContent(string $content): bool
    {
        return hash_equals($this->checksum, hash('sha256', $content)) && strlen($content) === $this->size;
    }

    /**
     * @return array{path: string, checksum: string, size: int}
     */
    public function toArray(): array
    {
        return [
            'path' => $this->path,
            'checksum' => $this->checksum,
            'size' => $this->size,
        ];
    }
}
