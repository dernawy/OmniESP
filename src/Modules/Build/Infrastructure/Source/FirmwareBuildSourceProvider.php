<?php

declare(strict_types=1);

namespace App\Modules\Build\Infrastructure\Source;

use App\Modules\Build\Application\Contract\BuildSourceProviderInterface;
use App\Modules\Build\Domain\Entity\BuildJob;
use App\Modules\Firmware\Application\Contract\FirmwareArtifactStorageInterface;
use App\Modules\Firmware\Domain\Enum\FirmwareGenerationAttemptStatus;
use App\Modules\Firmware\Domain\Repository\FirmwareGenerationAttemptRepositoryInterface;
use App\Modules\Firmware\Domain\Enum\FirmwareStatus;
use App\Modules\Firmware\Domain\Repository\FirmwareRepositoryInterface;
use FilesystemIterator;
use Random\RandomException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Throwable;
use DomainException;

final readonly class FirmwareBuildSourceProvider implements BuildSourceProviderInterface
{
    private const MAX_TOTAL_SOURCE_SIZE = 104857600; // 100 MiB

    public function __construct(
        private FirmwareRepositoryInterface $firmwareRepository,
        private FirmwareGenerationAttemptRepositoryInterface $attemptRepository,
        private FirmwareArtifactStorageInterface $firmwareStorage,
        private string $sourceRoot,
    ) {
        if (trim($this->sourceRoot) === '') {
            throw new RuntimeException('Firmware build source root cannot be empty.');
        }
    }

    /**
     * @throws RandomException
     * @throws \JsonException
     */
    public function getSourceDirectory(BuildJob $buildJob): string
    {
        $firmwareId = $buildJob->getFirmwareId();
        $revisionId = $buildJob->getConfigurationRevisionId();
        $attemptId = $buildJob->getGenerationAttemptId();
        $snapshotChecksum = $buildJob->getGenerationSnapshotChecksum();

        if ($revisionId === null || $attemptId === null || $snapshotChecksum === null) {
            throw new DomainException('Build job is not bound to a firmware configuration revision and generation attempt.');
        }

        $firmware = $this->firmwareRepository->findById($firmwareId);

        if ($firmware === null) {
            throw new DomainException('The firmware associated with this build job no longer exists.');
        }

        if ($firmware->isDeleted()) {
            throw new DomainException('The firmware associated with this build job has been deleted.');
        }

        if (!in_array($firmware->getStatus(), [FirmwareStatus::GENERATED, FirmwareStatus::ARCHIVED], true)) {
            throw new DomainException('The firmware no longer has a usable generated source package.');
        }

        if ($firmware->getCurrentConfigurationRevisionId() !== $revisionId) {
            throw new DomainException('The build job references an outdated firmware configuration revision.');
        }

        $currentAttemptId = $firmware->getGenerationAttemptId()?->getValue();

        if ($currentAttemptId === null || $currentAttemptId !== $attemptId) {
            throw new DomainException('The build job references an outdated firmware generation attempt.');
        }

        $currentSnapshotChecksum = $firmware->getGenerationSnapshotChecksum();

        if ($currentSnapshotChecksum === null || !hash_equals($snapshotChecksum, $currentSnapshotChecksum)) {
            throw new DomainException('The build job references an outdated firmware generation snapshot.');
        }

        $attempt = $this->attemptRepository->findById($attemptId);

        if ($attempt === null) {
            throw new DomainException('The generation attempt captured by this build job does not exist.');
        }

        if ($attempt->getFirmwareId() !== $firmwareId) {
            throw new DomainException('The captured generation attempt belongs to another firmware.');
        }

        if ($attempt->getConfigurationRevisionId() !== $revisionId) {
            throw new DomainException('The captured generation attempt belongs to another configuration revision.');
        }

        if ($attempt->getStatus() !== FirmwareGenerationAttemptStatus::GENERATED) {
            throw new DomainException('The captured generation attempt has not completed source generation.');
        }

        if (!hash_equals($snapshotChecksum, $attempt->getSnapshotChecksum())) {
            throw new DomainException('The captured generation attempt snapshot does not match the build job.');
        }

        // Reconstructing the snapshot verifies its persisted checksum.
        $attempt->getSnapshot();

        // The attempt owns the authoritative source manifest.
        $sourceFiles = $attempt->getSourceFiles();

        if ($sourceFiles === []) {
            throw new DomainException('The captured generation attempt does not contain any source files.');
        }

        $root = $this->ensureSourceRoot();
        $directoryName = bin2hex(random_bytes(16));
        $sourceDirectory = $root . DIRECTORY_SEPARATOR . $directoryName;

        if (!mkdir($sourceDirectory, 0700)) {
            throw new RuntimeException('Unable to create temporary firmware source directory.');
        }

        try {
            $totalSize = 0;
            $writtenPaths = [];

            foreach ($sourceFiles as $metadata) {
                $relativePath = $metadata->getPath();

                $this->assertSafeRelativePath($relativePath);

                if (isset($writtenPaths[$relativePath])) {
                    throw new RuntimeException(sprintf('Duplicate firmware source path "%s".', $relativePath));
                }

                $writtenPaths[$relativePath] = true;

                $contents = $this->firmwareStorage->read($firmwareId, $attemptId, $relativePath,);

                if ($contents === null) {
                    throw new RuntimeException(sprintf('Firmware source file "%s" is missing from storage.', $relativePath));
                }

                $actualSize = strlen($contents);

                if ($actualSize !== $metadata->getSize()) {
                    throw new RuntimeException(sprintf('Firmware source file "%s" has an invalid size.', $relativePath));
                }

                if (!hash_equals($metadata->getChecksum(), hash('sha256', $contents))) {
                    throw new RuntimeException(sprintf('Firmware source file "%s" failed checksum verification.', $relativePath));
                }

                $totalSize += $actualSize;

                if ($totalSize > self::MAX_TOTAL_SOURCE_SIZE) {
                    throw new RuntimeException('Generated firmware source exceeds the maximum allowed size.');
                }

                $targetPath = $sourceDirectory . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);

                $parentDirectory = dirname($targetPath);

                if (!is_dir($parentDirectory) && !mkdir($parentDirectory, 0700, true)) {
                    throw new RuntimeException('Unable to create firmware source subdirectory.');
                }

                $written = file_put_contents($targetPath, $contents, LOCK_EX);

                if ($written === false || $written !== $actualSize) {
                    throw new RuntimeException(sprintf('Unable to write firmware source file "%s".', $relativePath));
                }

                @chmod($targetPath, 0600);
            }

            return $sourceDirectory;
        }
        catch (Throwable $exception) {

            try {
                $this->removeDirectory($sourceDirectory);
            }
            catch (Throwable) {
                // Preserve the original materialization exception.
            }

            throw new RuntimeException('Unable to materialize generated firmware source.', previous: $exception,);
        }
    }

    public function cleanup(string $sourceDirectory): void
    {
        if (is_link($sourceDirectory)) {
            throw new RuntimeException('Refusing to clean a symbolic link.');
        }

        $root = realpath($this->sourceRoot);

        if ($root === false) {
            return;
        }

        $directory = realpath($sourceDirectory);

        if ($directory === false) {
            return;
        }

        if (dirname($directory) !== $root) {
            throw new RuntimeException('Refusing to clean a directory outside the firmware build source root.');
        }

        if (!preg_match('/^[a-f0-9]{32}$/D', basename($directory))) {
            throw new RuntimeException('Refusing to clean an unmanaged firmware source directory.');
        }

        $this->removeDirectory($directory);
    }

    private function ensureSourceRoot(): string
    {
        if (is_link($this->sourceRoot)) {
            throw new RuntimeException('Firmware build source root must not be a symbolic link.');
        }

        if (!is_dir($this->sourceRoot)) {
            if (!mkdir($this->sourceRoot, 0700, true) && !is_dir($this->sourceRoot)) {
                throw new RuntimeException('Unable to create firmware build source root.');
            }
        }

        if (!is_writable($this->sourceRoot)) {
            throw new RuntimeException('Firmware build source root is not writable.');
        }

        $root = realpath($this->sourceRoot);

        if ($root === false || !is_dir($root)) {
            throw new RuntimeException('Unable to resolve firmware build source root.');
        }

        return $root;
    }

    private function assertSafeRelativePath(string $relativePath): void
    {
        if (
            $relativePath === ''
            || strlen($relativePath) > 512
            || str_contains($relativePath, "\0")
            || str_contains($relativePath, '\\')
            || str_starts_with($relativePath, '/')
            || preg_match('/^[a-zA-Z]:/', $relativePath) === 1
            || preg_match('/[\x00-\x1F\x7F]/', $relativePath) === 1
        ) {
            throw new RuntimeException('Firmware source contains an invalid relative path.');
        }

        $segments = explode('/', $relativePath);

        foreach ($segments as $segment) {
            if (
                $segment === ''
                || $segment === '.'
                || $segment === '..'
                || strlen($segment) > 255
                || str_ends_with($segment, '.')
                || str_ends_with($segment, ' ')
                || preg_match('/[<>:"|?*]/', $segment) === 1
                || preg_match('/^(CON|PRN|AUX|NUL|COM[1-9]|LPT[1-9])(?:\..*)?$/i', $segment) === 1
            ) {
                throw new RuntimeException('Firmware source contains an unsafe path segment.');
            }
        }
    }

    private function removeDirectory(string $directory): void
    {
        if (is_link($directory) || is_file($directory)) {
            if (!unlink($directory)) {
                throw new RuntimeException('Unable to remove temporary firmware source entry.');
            }

            return;
        }

        if (!is_dir($directory)) {
            return;
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($iterator as $item) {
            $path = $item->getPathname();

            if ($item->isLink() || $item->isFile()) {
                if (!unlink($path)) {
                    throw new RuntimeException('Unable to remove temporary firmware source file.');
                }

                continue;
            }

            if ($item->isDir() && !rmdir($path)) {
                throw new RuntimeException('Unable to remove temporary firmware source directory.');
            }
        }

        if (!rmdir($directory)) {
            throw new RuntimeException('Unable to remove temporary firmware source root.');
        }
    }
}
