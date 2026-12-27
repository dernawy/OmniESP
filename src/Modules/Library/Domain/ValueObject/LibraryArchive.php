<?php

declare(strict_types=1);

namespace App\Modules\Library\Domain\ValueObject;

use InvalidArgumentException;

final readonly class LibraryArchive
{
    private string $originalFilename;

    private string $storageKey;

    private string $sha256;

    private int $sizeBytes;

    public function __construct(string $originalFilename, string $storageKey, string $sha256, int $sizeBytes,) {

        $originalFilename = trim($originalFilename);
        $storageKey = trim($storageKey);
        $sha256 = strtolower(trim($sha256));

        if ($originalFilename === '' || strlen($originalFilename) > 255 || str_contains($originalFilename, '/') || str_contains($originalFilename, '\\') || preg_match('/[\x00-\x1F\x7F]/', $originalFilename) === 1 || preg_match('/\.zip$/iD', $originalFilename) !== 1) {
            throw new InvalidArgumentException('The original library archive filename must be a valid ZIP filename.');
        }

        if ($storageKey === '' || strlen($storageKey) > 512 || str_starts_with($storageKey, '/') || str_contains($storageKey, '\\') || preg_match('/[\x00-\x1F\x7F]/', $storageKey) === 1) {
            throw new InvalidArgumentException('The library archive storage key is invalid.');
        }

        $segments = explode('/', $storageKey);

        foreach ($segments as $segment) {

            if ($segment === '' || $segment === '.' || $segment === '..') {
                throw new InvalidArgumentException('The library archive storage key contains an unsafe path segment.');
            }
        }

        if (!preg_match('~^[a-zA-Z0-9._/-]+$~D', $storageKey)) {
            throw new InvalidArgumentException('The library archive storage key contains unsupported characters.');
        }

        if (preg_match('/\.zip$/iD', $storageKey) !== 1) {
            throw new InvalidArgumentException('The library archive storage key must identify a ZIP file.');
        }

        if (preg_match('/^[a-f0-9]{64}$/D', $sha256) !== 1) {
            throw new InvalidArgumentException('The library archive checksum must be a valid SHA-256 hash.');
        }

        if ($sizeBytes < 1) {
            throw new InvalidArgumentException('The library archive size must be greater than zero.');
        }

        $this->originalFilename = $originalFilename;
        $this->storageKey = $storageKey;
        $this->sha256 = $sha256;
        $this->sizeBytes = $sizeBytes;
    }

    public function originalFilename(): string
    {
        return $this->originalFilename;
    }

    /**
     * Returns an opaque storage key, never an absolute filesystem path.
     */
    public function storageKey(): string
    {
        return $this->storageKey;
    }

    public function sha256(): string
    {
        return $this->sha256;
    }

    public function sizeBytes(): int
    {
        return $this->sizeBytes;
    }

    public function hasSameContent(self $other): bool
    {
        return hash_equals($this->sha256, $other->sha256);
    }
}
