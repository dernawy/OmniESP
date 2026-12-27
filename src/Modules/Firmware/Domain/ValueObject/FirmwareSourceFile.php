<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Domain\ValueObject;

use InvalidArgumentException;

/**
 * Immutable generated firmware artifact.
 *
 * Content is stored as bytes, allowing both text source files and binary
 * assets from selected PlatformIO libraries.
 */
final readonly class FirmwareSourceFile
{
    private const MAX_CONTENT_BYTES = 25 * 1024 * 1024;

    private const MAX_PATH_LENGTH = 512;

    private string $path;

    private string $content;

    /**
     * Creates a validated firmware source artifact.
     *
     * @throws InvalidArgumentException When the path or content is invalid.
     */
    public function __construct(string $path, string $content)
    {
        $path = trim($path);

        if (
            $path === ''
            || strlen($path) > self::MAX_PATH_LENGTH
            || str_contains($path, "\0")
            || str_contains($path, '\\')
            || str_starts_with($path, '/')
            || preg_match('/^[A-Za-z]:/', $path) === 1
            || preg_match('/[\x00-\x1F\x7F]/', $path) === 1
        ) {
            throw new InvalidArgumentException(
                'Firmware source file path must be a safe relative path.',
            );
        }

        foreach (explode('/', $path) as $segment) {
            if (
                $segment === ''
                || $segment === '.'
                || $segment === '..'
                || strlen($segment) > 255
                || str_ends_with($segment, '.')
                || str_ends_with($segment, ' ')
                || preg_match('/[<>:"|?*]/', $segment) === 1
                || preg_match(
                    '/^(CON|PRN|AUX|NUL|COM[1-9]|LPT[1-9])(?:\.|$)/i',
                    $segment,
                ) === 1
            ) {
                throw new InvalidArgumentException(
                    'Firmware source file path contains an invalid segment.',
                );
            }
        }

        if (strlen($content) > self::MAX_CONTENT_BYTES) {
            throw new InvalidArgumentException(
                'Firmware source file exceeds the maximum size of 25 MiB.',
            );
        }

        $this->path = $path;
        $this->content = $content;
    }

    /**
     * Returns the relative artifact path.
     */
    public function getPath(): string
    {
        return $this->path;
    }

    /**
     * Returns the artifact content.
     */
    public function getContent(): string
    {
        return $this->content;
    }

    /**
     * Returns the SHA-256 checksum of the artifact content.
     */
    public function getChecksum(): string
    {
        return hash('sha256', $this->content);
    }

    /**
     * Returns the artifact content size in bytes.
     */
    public function getSize(): int
    {
        return strlen($this->content);
    }

    /**
     * Checks whether another artifact has the same relative path.
     */
    public function hasSamePath(self $other): bool
    {
        return $this->path === $other->path;
    }
}
