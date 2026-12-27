<?php

declare(strict_types=1);

namespace App\Modules\Build\Infrastructure\Workspace;

use App\Modules\Build\Application\Contract\BuildWorkspaceInterface;
use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Throwable;

final readonly class FilesystemBuildWorkspace implements BuildWorkspaceInterface
{
    public function __construct(private string $workspaceRoot,) {
        if (trim($this->workspaceRoot) === '') {
            throw new RuntimeException('Build workspace root cannot be empty.');
        }
    }

    public function create(string $buildJobId, string $sourceDirectory,): string {
        $this->assertBuildJobId($buildJobId);

        if (is_link($sourceDirectory)) {
            throw new RuntimeException('Firmware source directory must not be a symbolic link.',);
        }

        $source = realpath($sourceDirectory);

        if ($source === false || !is_dir($source)) {
            throw new RuntimeException('Firmware source directory is unavailable.',);
        }

        $this->ensureWorkspaceRoot();

        $root = realpath($this->workspaceRoot);

        if ($root === false) {
            throw new RuntimeException('Unable to resolve build workspace root.',);
        }

        $destination = $root . DIRECTORY_SEPARATOR . $buildJobId;

        if (file_exists($destination) || is_link($destination)) {
            throw new RuntimeException('A workspace already exists for this build job.',);
        }

        if (!mkdir($destination, 0700)) {
            throw new RuntimeException('Unable to create build workspace.',);
        }

        try {
            $this->copySource($source, $destination);
        }
        catch (Throwable $exception) {

            try {
                $this->removeDirectory($destination);
            }
            catch (Throwable) {
                // Preserve the original workspace preparation exception.
            }

            throw new RuntimeException('Unable to prepare isolated build workspace.', previous: $exception,);
        }

        return $destination;
    }

    public function cleanup(string $workspaceDirectory): void
    {
        if (is_link($workspaceDirectory)) {
            throw new RuntimeException('Refusing to clean a symbolic link.',);
        }

        $root = realpath($this->workspaceRoot);

        if ($root === false) {
            return;
        }

        $workspace = realpath($workspaceDirectory);

        if ($workspace === false) {
            return;
        }

        if (dirname($workspace) !== $root) {
            throw new RuntimeException('Refusing to clean a directory outside the Build workspace root.',);
        }

        $this->assertBuildJobId(basename($workspace));

        $this->removeDirectory($workspace);
    }

    private function ensureWorkspaceRoot(): void
    {
        if (is_link($this->workspaceRoot)) {
            throw new RuntimeException('Build workspace root must not be a symbolic link.',);
        }

        if (!is_dir($this->workspaceRoot)) {
            if (!mkdir($this->workspaceRoot, 0700, true) && !is_dir($this->workspaceRoot)) {
                throw new RuntimeException('Unable to create build workspace root.',);
            }
        }

        if (!is_writable($this->workspaceRoot)) {
            throw new RuntimeException('Build workspace root is not writable.',);
        }
    }

    private function copySource(string $source, string $destination,): void {

        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS,), RecursiveIteratorIterator::SELF_FIRST,);

        foreach ($iterator as $item) {
            $sourcePath = $item->getPathname();

            if ($item->isLink()) {
                throw new RuntimeException('Symbolic links are not allowed in firmware source projects.',);
            }

            $relativePath = substr($sourcePath, strlen($source) + 1,);

            $normalizedPath = str_replace('\\', '/', $relativePath);
            $segments = explode('/', $normalizedPath);

            if ($normalizedPath === '' || in_array('', $segments, true) || in_array('.', $segments, true) || in_array('..', $segments, true)) {
                throw new RuntimeException('Invalid source path encountered.',);
            }

            // Ignore PlatformIO's previous build output.
            if (($segments[0] ?? '') === '.pio') {
                continue;
            }

            $targetPath = $destination . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $normalizedPath,);

            if ($item->isDir()) {
                if (!is_dir($targetPath) && !mkdir($targetPath, 0700, true)) {
                    throw new RuntimeException('Unable to create workspace subdirectory.',);
                }

                continue;
            }

            if (!$item->isFile() || !is_readable($sourcePath)) {
                throw new RuntimeException('Source project contains an unreadable or unsupported entry.',);
            }

            $parentDirectory = dirname($targetPath);

            if (!is_dir($parentDirectory) && !mkdir($parentDirectory, 0700, true)) {
                throw new RuntimeException('Unable to create workspace directory.',);
            }

            if (!copy($sourcePath, $targetPath)) {
                throw new RuntimeException('Unable to copy firmware source file.',);
            }
        }
    }

    private function removeDirectory(string $directory): void
    {
        if (is_link($directory) || is_file($directory)) {
            if (!unlink($directory)) {
                throw new RuntimeException('Unable to remove build workspace entry.',);
            }

            return;
        }

        if (!is_dir($directory)) {
            return;
        }

        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS,), RecursiveIteratorIterator::CHILD_FIRST,);

        foreach ($iterator as $item) {
            $path = $item->getPathname();

            if ($item->isLink() || $item->isFile()) {
                if (!unlink($path)) {
                    throw new RuntimeException('Unable to remove workspace file.',);
                }

                continue;
            }

            if ($item->isDir() && !rmdir($path)) {
                throw new RuntimeException('Unable to remove workspace directory.',);
            }
        }

        if (!rmdir($directory)) {
            throw new RuntimeException('Unable to remove build workspace root directory.',);
        }
    }

    private function assertBuildJobId(string $buildJobId): void
    {
        if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/iD', $buildJobId,)) {
            throw new RuntimeException('Invalid build job identifier.',);
        }
    }
}
