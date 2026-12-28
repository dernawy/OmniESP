<?php

declare(strict_types=1);

namespace App\Modules\Build\Application\Service;

use App\Modules\Build\Application\Contract\BuildArtifactStorageInterface;
use App\Modules\Build\Application\Contract\BuildCompilerResolverInterface;
use App\Modules\Build\Application\Contract\BuildSourceProviderInterface;
use App\Modules\Build\Application\Contract\BuildWorkspaceInterface;
use App\Modules\Build\Application\DTO\BuildExecutionRequest;
use App\Modules\Build\Domain\Enum\BuildArtifactType;
use App\Modules\Build\Domain\Enum\BuildStatus;
use App\Modules\Build\Domain\Repository\BuildJobRepositoryInterface;
use App\Modules\Build\Domain\ValueObject\BuildResult;
use App\Modules\PlatformCatalog\Application\Contract\PlatformLookupInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;
use DomainException;

final readonly class BuildJobProcessor
{
    private const MAX_ARTIFACT_COUNT = 100;

    public function __construct(private BuildJobRepositoryInterface $buildJobRepository, private BuildSourceProviderInterface $sourceProvider, private BuildWorkspaceInterface $workspace, private BuildCompilerResolverInterface $compilerResolver, private BuildArtifactStorageInterface $artifactStorage, private PlatformLookupInterface $platformLookup, private LoggerInterface $logger, private int $buildTimeoutSeconds = 600,) {
        if ($this->buildTimeoutSeconds < 1 || $this->buildTimeoutSeconds > 3600) {
            throw new DomainException('Build timeout must be between 1 and 3600 seconds.',);
        }
    }

    public function process(string $buildJobId): void
    {
        $job = $this->buildJobRepository->claimQueued($buildJobId);

        if ($job === null) {
            return;
        }

        $sourceDirectory = null;
        $workspaceDirectory = null;
        $artifactsStored = false;

        try {

            if ($job->getConfigurationRevisionId() === null || $job->getGenerationAttemptId() === null || $job->getGenerationSnapshotChecksum() === null) {
                throw new DomainException('Build job is not bound to an immutable firmware configuration revision and generation attempt.',);
            }

            $target = $job->getTarget();

            if (!$this->platformLookup->isSelectable($target->platformCode)) {
                throw new DomainException(sprintf('Platform "%s" is not selectable for compilation.', $target->platformCode,),);
            }

            $sourceDirectory = $this->sourceProvider->getSourceDirectory($job);

            $workspaceDirectory = $this->workspace->create($job->getId(), $sourceDirectory,);

            $compiler = $this->compilerResolver->resolve($target);

            $result = $compiler->compile(new BuildExecutionRequest(
                buildJobId: $job->getId(),
                target: $target,
                workspaceDirectory: $workspaceDirectory,
                timeoutSeconds: $this->buildTimeoutSeconds,
                onProgress: function (int $progress, string $stage, string $output) use ($job): void {
                    $job->reportProgress($progress, $stage, $output);
                    $this->buildJobRepository->save($job);
                },
            ));

            if (!$result->successful) {

                $job->fail($result, $this->buildFailureMessage($result),);

                $this->buildJobRepository->save($job);

                return;
            }

            $this->validateCompilerArtifacts($result, $workspaceDirectory,);

            $storedArtifacts = [];

            foreach ($result->getArtifacts() as $artifact) {
                $sourceFile = $this->resolveWorkspaceArtifactPath($workspaceDirectory, $artifact->relativePath,);

                $storedArtifacts[] = $this->artifactStorage->store($job->getId(), $sourceFile, $artifact->type,);
            }

            $successfulResult = BuildResult::success(durationMilliseconds: $result->durationMilliseconds, standardOutput: $result->standardOutput, standardError: $result->standardError, artifacts: $storedArtifacts,);

            $job->succeed($successfulResult);

            $this->buildJobRepository->save($job);

            $artifactsStored = true;
        }
        catch (Throwable $exception) {

            if ($job->getStatus() === BuildStatus::RUNNING) {

                $failure = BuildResult::failure(exitCode: null, durationMilliseconds: 0, standardError: $exception->getMessage(),);

                $job->fail($failure, $exception->getMessage(),);

                try {
                    $this->buildJobRepository->save($job);
                }
                catch (Throwable $persistenceException) {
                    $this->logger->critical('Unable to persist failed build job.', ['build_job_id' => $job->getId(), 'exception' => $persistenceException,],);
                }
            }

            $this->logger->error('Build job execution failed.', ['build_job_id' => $job->getId(), 'exception' => $exception,],);
        }
        finally {

            if (!$artifactsStored) {

                try {
                    $this->artifactStorage->deleteForBuild($job->getId(),);
                }
                catch (Throwable $cleanupException) {
                    $this->logger->error('Unable to remove incomplete build artifacts.', ['build_job_id' => $job->getId(), 'exception' => $cleanupException,],);
                }
            }

            if ($workspaceDirectory !== null) {

                try {
                    $this->workspace->cleanup($workspaceDirectory);
                }
                catch (Throwable $cleanupException) {
                    $this->logger->error('Unable to clean build workspace.', ['build_job_id' => $job->getId(), 'workspace_directory' => $workspaceDirectory, 'exception' => $cleanupException,],);
                }
            }

            if ($sourceDirectory !== null) {

                try {
                    $this->sourceProvider->cleanup($sourceDirectory);
                }
                catch (Throwable $cleanupException) {
                    $this->logger->error('Unable to clean temporary firmware source directory.', ['build_job_id' => $job->getId(), 'source_directory' => $sourceDirectory, 'exception' => $cleanupException,],);
                }
            }
        }
    }

    private function validateCompilerArtifacts(BuildResult $result, string $workspaceDirectory,): void {

        $artifacts = $result->getArtifacts();

        if ($artifacts === []) {
            throw new RuntimeException('Compiler reported success but produced no artifacts.');
        }

        if (count($artifacts) > self::MAX_ARTIFACT_COUNT) {
            throw new RuntimeException('Compiler produced too many artifacts.');
        }

        $seenPaths = [];
        $seenFileNames = [];
        $hasFirmwareBinary = false;

        foreach ($artifacts as $artifact) {
            $relativePath = $artifact->relativePath;

            $normalizedPath = strtolower(str_replace('\\', '/', $relativePath));

            if (isset($seenPaths[$normalizedPath])) {
                throw new RuntimeException(sprintf('Compiler produced duplicate artifact path "%s".', $relativePath),);
            }

            $seenPaths[$normalizedPath] = true;

            // FilesystemBuildArtifactStorage stores artifacts flat by basename.
            // Reject collisions before any artifact is copied.
            $fileName = basename($relativePath);
            $normalizedFileName = strtolower($fileName);

            if (isset($seenFileNames[$normalizedFileName])) {
                throw new RuntimeException(sprintf('Compiler produced multiple artifacts with the same filename "%s".', $fileName,),);
            }

            $seenFileNames[$normalizedFileName] = true;

            $this->assertArtifactExtension($artifact->type, $relativePath);

            $this->resolveWorkspaceArtifactPath($workspaceDirectory, $relativePath);

            if ($artifact->type === BuildArtifactType::FIRMWARE_BINARY) {
                $hasFirmwareBinary = true;
            }
        }

        if (!$hasFirmwareBinary) {
            throw new RuntimeException('Compiler reported success without producing a firmware binary.');
        }
    }

    private function assertArtifactExtension(BuildArtifactType $type, string $relativePath,): void {

        $extension = strtolower(pathinfo($relativePath, PATHINFO_EXTENSION),);

        $valid = match ($type) {
            BuildArtifactType::FIRMWARE_BINARY => $extension === 'bin',
            BuildArtifactType::ELF_BINARY => $extension === 'elf',
            BuildArtifactType::MAP_FILE => $extension === 'map',
            BuildArtifactType::MANIFEST => in_array($extension, ['json', 'yaml', 'yml'], true,),
            BuildArtifactType::OTHER => true,
        };

        if (!$valid) {
            throw new RuntimeException(sprintf('Artifact "%s" has an extension that does not match its declared type "%s".', $relativePath, $type->value,),);
        }
    }

    private function buildFailureMessage(BuildResult $result): string
    {
        $message = trim($result->standardError);

        if ($message === '') {
            $message = trim($result->standardOutput);
        }

        if ($message === '') {
            return 'Firmware compilation failed.';
        }

        return mb_substr($message, 0, 2000, 'UTF-8');
    }

    private function resolveWorkspaceArtifactPath(string $workspaceDirectory, string $relativePath,): string {

        if ($relativePath === '' || str_contains($relativePath, "\0") || str_starts_with($relativePath, '/') || str_contains($relativePath, '\\') || preg_match('/^[a-zA-Z]:/', $relativePath)) {
            throw new RuntimeException('Compiler returned an invalid artifact path.',);
        }

        $segments = explode('/', $relativePath);

        foreach ($segments as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                throw new RuntimeException('Compiler returned an unsafe artifact path.',);
            }
        }

        $root = realpath($workspaceDirectory);

        if ($root === false || !is_dir($root)) {
            throw new RuntimeException('Build workspace is unavailable.',);
        }

        $candidate = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath,);

        if (is_link($candidate)) {
            throw new RuntimeException('Compiler artifact must not be a symbolic link.',);
        }

        $realFile = realpath($candidate);

        $normalizedRoot = rtrim(str_replace('\\', '/', $root), '/',);

        $normalizedFile = $realFile === false ? '' : str_replace('\\', '/', $realFile);

        $prefix = $normalizedRoot . '/';

        if ($realFile === false || !is_file($realFile) || !is_readable($realFile) || !str_starts_with($normalizedFile, $prefix)) {
            throw new RuntimeException('Compiler artifact is missing or outside the build workspace.',);
        }

        return $realFile;
    }
}
