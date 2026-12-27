<?php

declare(strict_types=1);

namespace App\Modules\Deployment\Infrastructure\Integration\Build;

use App\Modules\Build\Domain\Enum\BuildArtifactType;
use App\Modules\Build\Domain\Enum\BuildStatus;
use App\Modules\Build\Domain\Repository\BuildJobRepositoryInterface;
use App\Modules\Build\Domain\ValueObject\BuildArtifact;
use App\Modules\Deployment\Application\Contract\DeploymentArtifactProviderInterface;
use DomainException;
use RuntimeException;

final readonly class BuildDeploymentArtifactProvider implements DeploymentArtifactProviderInterface
{
    public function __construct(
        private BuildJobRepositoryInterface $buildJobRepository,
        private string $artifactRoot,
    ) {
        if (trim($this->artifactRoot) === '') {
            throw new RuntimeException(
                'Build artifact root cannot be empty.',
            );
        }
    }

    public function getFirmwareBinaryPath(string $buildJobId): string
    {
        $buildJob = $this->buildJobRepository->findById($buildJobId);

        if ($buildJob === null) {
            throw new DomainException('The requested build job does not exist.');
        }

        if ($buildJob->getStatus() !== BuildStatus::SUCCEEDED) {
            throw new DomainException(
                'Deployment requires a successfully completed build.',
            );
        }

        $result = $buildJob->getResult();

        if ($result === null || !$result->successful) {
            throw new DomainException(
                'The build does not contain a successful result.',
            );
        }

        $firmwareArtifact = null;

        foreach ($result->getArtifacts() as $artifact) {
            if (
                $artifact instanceof BuildArtifact
                && $artifact->type === BuildArtifactType::FIRMWARE_BINARY
            ) {
                $firmwareArtifact = $artifact;
                break;
            }
        }

        if ($firmwareArtifact === null) {
            throw new DomainException(
                'The successful build does not contain a firmware binary.',
            );
        }

        return $this->resolveAndVerifyArtifact(
            $buildJobId,
            $firmwareArtifact,
        );
    }

    private function resolveAndVerifyArtifact(
        string $buildJobId,
        BuildArtifact $artifact,
    ): string {
        if (is_link($this->artifactRoot)) {
            throw new RuntimeException(
                'Build artifact root must not be a symbolic link.',
            );
        }

        $root = realpath($this->artifactRoot);

        if ($root === false || !is_dir($root)) {
            throw new RuntimeException(
                'Build artifact storage root is unavailable.',
            );
        }

        $relativePath = $artifact->relativePath;

        if (
            $relativePath === ''
            || str_contains($relativePath, "\0")
            || str_contains($relativePath, '\\')
            || str_starts_with($relativePath, '/')
            || preg_match('/^[A-Za-z]:/', $relativePath) === 1
        ) {
            throw new RuntimeException(
                'Build artifact contains an invalid relative path.',
            );
        }

        $segments = explode('/', $relativePath);

        if (
            count($segments) !== 2
            || $segments[0] !== $buildJobId
            || $segments[1] !== $artifact->fileName
            || in_array('.', $segments, true)
            || in_array('..', $segments, true)
            || $segments[1] === ''
        ) {
            throw new RuntimeException(
                'Build artifact path does not match its build job.',
            );
        }

        $buildDirectory = $root . DIRECTORY_SEPARATOR . $buildJobId;

        if (is_link($buildDirectory) || !is_dir($buildDirectory)) {
            throw new RuntimeException(
                'Build artifact directory is unavailable or unsafe.',
            );
        }

        $resolvedBuildDirectory = realpath($buildDirectory);

        if (
            $resolvedBuildDirectory === false
            || dirname($resolvedBuildDirectory) !== $root
        ) {
            throw new RuntimeException(
                'Build artifact directory is outside the configured storage root.',
            );
        }

        $filePath = $resolvedBuildDirectory
            . DIRECTORY_SEPARATOR
            . $artifact->fileName;

        if (is_link($filePath)) {
            throw new RuntimeException(
                'Build artifact must not be a symbolic link.',
            );
        }

        $resolvedFilePath = realpath($filePath);

        if (
            $resolvedFilePath === false
            || !is_file($resolvedFilePath)
            || !is_readable($resolvedFilePath)
            || dirname($resolvedFilePath) !== $resolvedBuildDirectory
        ) {
            throw new RuntimeException(
                'Build firmware binary is unavailable or outside its artifact directory.',
            );
        }

        $actualSize = filesize($resolvedFilePath);
        $actualChecksum = hash_file('sha256', $resolvedFilePath);

        if (
            $actualSize === false
            || $actualSize !== $artifact->sizeBytes
            || $actualChecksum === false
            || !hash_equals($artifact->sha256, $actualChecksum)
        ) {
            throw new RuntimeException(
                'Build firmware binary failed its integrity verification.',
            );
        }

        return $resolvedFilePath;
    }
}
