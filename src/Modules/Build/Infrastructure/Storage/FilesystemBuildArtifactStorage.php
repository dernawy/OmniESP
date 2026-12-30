<?php

declare(strict_types=1);

namespace App\Modules\Build\Infrastructure\Storage;

use App\Modules\Build\Application\Contract\BuildArtifactStorageInterface;
use App\Modules\Build\Domain\Enum\BuildArtifactType;
use App\Modules\Build\Domain\ValueObject\BuildArtifact;
use FilesystemIterator;
use Random\RandomException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;

final readonly class FilesystemBuildArtifactStorage implements BuildArtifactStorageInterface
{
    public function __construct(
        private string $artifactRoot,
    ) {
        if (trim($this->artifactRoot) === '') {
            throw new RuntimeException('Build artifact root cannot be empty.');
        }
    }

    /**
     * @throws RandomException
     */
    public function store(string $buildJobId, string $sourceFilePath, BuildArtifactType $type,): BuildArtifact {

        $this->assertBuildJobId($buildJobId);

        // Check the original path before realpath() resolves symlinks.
        if (is_link($sourceFilePath)) {
            throw new RuntimeException('Build artifact source must not be a symbolic link.');
        }

        $source = realpath($sourceFilePath);

        if ($source === false || !is_file($source) || !is_readable($source)) {
            throw new RuntimeException('Build artifact source file is unavailable.');
        }

        $this->ensureArtifactRoot();

        $root = realpath($this->artifactRoot);

        if ($root === false) {
            throw new RuntimeException('Unable to resolve build artifact root.');
        }

        $buildDirectory = $root . DIRECTORY_SEPARATOR . $buildJobId;

        if (!is_dir($buildDirectory)) {
            if (!mkdir($buildDirectory, 0700) && !is_dir($buildDirectory)) {
                throw new RuntimeException('Unable to create build artifact directory.');
            }
        }

        if (is_link($buildDirectory)) {
            throw new RuntimeException('Build artifact directory must not be a symbolic link.');
        }

        $resolvedBuildDirectory = realpath($buildDirectory);

        if ($resolvedBuildDirectory === false || dirname($resolvedBuildDirectory) !== $root) {
            throw new RuntimeException('Build artifact directory is outside the configured storage root.');
        }

        $fileName = basename($source);
        $destination = $resolvedBuildDirectory . DIRECTORY_SEPARATOR . $fileName;

        if (file_exists($destination) || is_link($destination)) {
            throw new RuntimeException('An artifact with this file name already exists for this build.');
        }

        $temporaryFile = $resolvedBuildDirectory . DIRECTORY_SEPARATOR . '.tmp-' . bin2hex(random_bytes(12));

        try {

            if (!copy($source, $temporaryFile)) {
                throw new RuntimeException('Unable to copy build artifact.');
            }

            if (!chmod($temporaryFile, 0600)) {
                throw new RuntimeException('Unable to secure stored build artifact permissions.');
            }

            if (!rename($temporaryFile, $destination)) {
                throw new RuntimeException('Unable to finalize stored build artifact.');
            }
        }
        finally {

            if (is_file($temporaryFile) || is_link($temporaryFile)) {
                @unlink($temporaryFile);
            }
        }

        $size = filesize($destination);
        $checksum = hash_file('sha256', $destination);

        if ($size === false || $checksum === false) {
            @unlink($destination);

            throw new RuntimeException('Unable to verify stored build artifact.');
        }

        return new BuildArtifact(
            type: $type,
            fileName: $fileName,
            relativePath: $buildJobId . '/' . $fileName,
            mediaType: $this->detectMediaType($destination),
            sizeBytes: $size,
            sha256: $checksum,
        );
    }

    /**
     * @return list<string>
     */
    public function listBinaryFiles(string $buildJobId): array
    {
        $this->assertBuildJobId($buildJobId);

        if (is_link($this->artifactRoot)) {
            throw new RuntimeException('Build artifact root must not be a symbolic link.',);
        }

        $root = realpath($this->artifactRoot);

        if ($root === false) {
            return [];
        }

        $directory = $root . DIRECTORY_SEPARATOR . $buildJobId;

        if (is_link($directory)) {
            throw new RuntimeException('Build artifact directory must not be a symbolic link.',);
        }

        if (!is_dir($directory)) {
            return [];
        }

        $realDirectory = realpath($directory);

        if ($realDirectory === false || dirname($realDirectory) !== $root) {
            throw new RuntimeException('Build artifact directory is outside the configured storage root.',);
        }

        $files = [];

        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($realDirectory, FilesystemIterator::SKIP_DOTS,), RecursiveIteratorIterator::SELF_FIRST,);

        foreach ($iterator as $item) {

            $path = $item->getPathname();

            if ($item->isLink()) {
                throw new RuntimeException('Symbolic links are not permitted in build artifact storage.',);
            }

            if (!$item->isFile()) {
                continue;
            }

            if (strtolower(pathinfo($item->getFilename(), PATHINFO_EXTENSION)) !== 'bin') {
                continue;
            }

            $realPath = realpath($path);

            if ($realPath === false || !is_file($realPath) || !str_starts_with($realPath, $realDirectory . DIRECTORY_SEPARATOR,)) {
                throw new RuntimeException('A binary artifact is outside its BuildJob directory.',);
            }

            $relativePath = substr($realPath, strlen($realDirectory) + 1,);

            if ($relativePath === false || $relativePath === '') {
                throw new RuntimeException('Unable to determine a binary artifact relative path.',);
            }

            $files[] = $buildJobId . '/' . str_replace(DIRECTORY_SEPARATOR, '/', $relativePath);
        }

        sort($files, SORT_STRING);

        return $files;
    }

    public function deleteForBuild(string $buildJobId): void
    {
        $this->assertBuildJobId($buildJobId);

        $root = realpath($this->artifactRoot);

        if ($root === false) {
            return;
        }

        if (is_link($root)) {
            throw new RuntimeException('Build artifact root must not be a symbolic link.');
        }

        $directory = $root . DIRECTORY_SEPARATOR . $buildJobId;

        if (is_link($directory)) {
            throw new RuntimeException('Refusing to delete a symbolic link as an artifact directory.');
        }

        if (!is_dir($directory)) {
            return;
        }

        $realDirectory = realpath($directory);

        if ($realDirectory === false || dirname($realDirectory) !== $root) {
            throw new RuntimeException('Refusing to delete artifacts outside the configured storage root.');
        }

        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($realDirectory, FilesystemIterator::SKIP_DOTS,), RecursiveIteratorIterator::CHILD_FIRST,);

        foreach ($iterator as $item) {

            $path = $item->getPathname();

            if ($item->isLink() || $item->isFile()) {

                if (!unlink($path)) {
                    throw new RuntimeException('Unable to delete stored artifact file.');
                }

                continue;
            }

            if ($item->isDir() && !rmdir($path)) {
                throw new RuntimeException('Unable to delete stored artifact directory.');
            }
        }

        if (!rmdir($realDirectory)) {
            throw new RuntimeException('Unable to delete build artifact directory.');
        }
    }

    public function read(BuildArtifact $artifact): ?string
    {
        $parts = explode('/', str_replace('\\', '/', $artifact->relativePath));
        if (count($parts) !== 2 || $parts[1] !== $artifact->fileName) {
            throw new RuntimeException('Invalid stored build artifact path.');
        }
        $this->assertBuildJobId($parts[0]);
        $root = realpath($this->artifactRoot);
        if ($root === false) return null;
        $directory = $root . DIRECTORY_SEPARATOR . $parts[0];
        $path = $directory . DIRECTORY_SEPARATOR . $parts[1];
        if (is_link($directory) || is_link($path)) throw new RuntimeException('Stored build artifacts cannot be symbolic links.');
        $realDirectory = realpath($directory);
        $realPath = realpath($path);
        if ($realDirectory === false || dirname($realDirectory) !== $root || $realPath === false || dirname($realPath) !== $realDirectory || !is_file($realPath) || !is_readable($realPath)) return null;
        $size = filesize($realPath);
        $checksum = hash_file('sha256', $realPath);
        if ($size !== $artifact->sizeBytes || $checksum === false || !hash_equals($artifact->sha256, $checksum)) {
            throw new RuntimeException('Stored build artifact integrity validation failed.');
        }
        $contents = file_get_contents($realPath);
        return $contents === false ? null : $contents;
    }

    private function ensureArtifactRoot(): void
    {
        if (is_link($this->artifactRoot)) {
            throw new RuntimeException('Build artifact root must not be a symbolic link.');
        }

        if (!is_dir($this->artifactRoot)) {
            if (!mkdir($this->artifactRoot, 0700, true) && !is_dir($this->artifactRoot)) {
                throw new RuntimeException('Unable to create build artifact root.');
            }
        }

        if (is_link($this->artifactRoot) || !is_writable($this->artifactRoot)) {
            throw new RuntimeException('Build artifact root is not a safe writable directory.');
        }
    }

    private function detectMediaType(string $filePath): string
    {
        $fileInfo = new \finfo(FILEINFO_MIME_TYPE);
        $mediaType = $fileInfo->file($filePath);

        return is_string($mediaType) && $mediaType !== '' ? $mediaType : 'application/octet-stream';
    }

    private function assertBuildJobId(string $buildJobId): void
    {
        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/iD', $buildJobId,) !== 1) {
            throw new RuntimeException('Invalid build job identifier.');
        }
    }
}
