<?php

declare(strict_types=1);

namespace App\Tests\Modules\Build\Unit\Application\Service;

use App\Modules\Build\Application\Contract\BuildArtifactStorageInterface;
use App\Modules\Build\Application\Contract\BuildCompilerInterface;
use App\Modules\Build\Application\Contract\BuildCompilerResolverInterface;
use App\Modules\Build\Application\Contract\BuildSourceProviderInterface;
use App\Modules\Build\Application\Contract\BuildWorkspaceInterface;
use App\Modules\Build\Application\DTO\BuildExecutionRequest;
use App\Modules\Build\Application\Service\BuildJobProcessor;
use App\Modules\Build\Domain\Entity\BuildJob;
use App\Modules\Build\Domain\Enum\BuildArtifactType;
use App\Modules\Build\Application\Service\BuildJobGenerationBindingValidator;
use App\Modules\Build\Domain\Enum\BuildStatus;
use App\Modules\Build\Domain\Repository\BuildJobRepositoryInterface;
use App\Modules\Build\Domain\ValueObject\BuildArtifact;
use App\Modules\Build\Domain\ValueObject\BuildResult;
use App\Modules\Build\Domain\ValueObject\BuildTarget;
use App\Modules\PlatformCatalog\Application\Contract\PlatformLookupInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Random\RandomException;

final class BuildJobProcessorTest extends TestCase
{
    private string $workspaceDirectory;

    /**
     * @throws RandomException
     */
    protected function setUp(): void
    {
        $this->workspaceDirectory = sys_get_temp_dir()
            . '/omni-build-processor-'
            . bin2hex(random_bytes(6));

        mkdir($this->workspaceDirectory, 0700, true);
        file_put_contents($this->workspaceDirectory . '/firmware.bin', 'compiled firmware');
    }

    protected function tearDown(): void
    {
        if (!is_dir($this->workspaceDirectory)) {
            return;
        }

        @unlink($this->workspaceDirectory . '/firmware.bin');
        @rmdir($this->workspaceDirectory);
    }

    public function testItProcessesAndStoresASuccessfulBuild(): void
    {
        $job = $this->createJob();

        $repository = $this->createMock(BuildJobRepositoryInterface::class);
        $sourceProvider = $this->createMock(BuildSourceProviderInterface::class);
        $workspace = $this->createMock(BuildWorkspaceInterface::class);
        $resolver = $this->createMock(BuildCompilerResolverInterface::class);
        $compiler = $this->createMock(BuildCompilerInterface::class);
        $artifactStorage = $this->createMock(BuildArtifactStorageInterface::class);
        $platformLookup = $this->createMock(PlatformLookupInterface::class);
        $logger = $this->createMock(LoggerInterface::class);
        $generationBindingValidator = $this->createMock(BuildJobGenerationBindingValidator::class);

        $repository
            ->expects(self::once())
            ->method('claimQueued')
            ->with($job->getId())
            ->willReturnCallback(static function () use ($job): BuildJob {
                $job->start();
                return $job;
            });

        $platformLookup
            ->expects(self::once())
            ->method('isSelectable')
            ->with('ESP32')
            ->willReturn(true);

        $sourceProvider
            ->expects(self::once())
            ->method('getSourceDirectory')
            ->with($job)
            ->willReturn('/temporary/firmware-source');

        $workspace
            ->expects(self::once())
            ->method('create')
            ->with($job->getId(), '/temporary/firmware-source')
            ->willReturn($this->workspaceDirectory);

        $resolver
            ->expects(self::once())
            ->method('resolve')
            ->willReturn($compiler);

        $compiler
            ->expects(self::once())
            ->method('compile')
            ->with(self::isInstanceOf(BuildExecutionRequest::class))
            ->willReturn(BuildResult::success(
                1200,
                'Compilation successful',
                '',
                [
                    new BuildArtifact(
                        BuildArtifactType::FIRMWARE_BINARY,
                        'firmware.bin',
                        'firmware.bin',
                        'application/octet-stream',
                        strlen('compiled firmware'),
                        hash('sha256', 'compiled firmware'),
                    ),
                ],
            ));

        $storedArtifact = new BuildArtifact(
            BuildArtifactType::FIRMWARE_BINARY,
            'firmware.bin',
            $job->getId() . '/firmware.bin',
            'application/octet-stream',
            strlen('compiled firmware'),
            hash('sha256', 'compiled firmware'),
        );

        $artifactStorage
            ->expects(self::once())
            ->method('store')
            ->with(
                $job->getId(),
                realpath($this->workspaceDirectory . '/firmware.bin'),
                BuildArtifactType::FIRMWARE_BINARY,
            )
            ->willReturn($storedArtifact);

        $repository
            ->expects(self::once())
            ->method('save')
            ->with($job);

        $artifactStorage
            ->expects(self::never())
            ->method('deleteForBuild');

        $workspace
            ->expects(self::once())
            ->method('cleanup')
            ->with($this->workspaceDirectory);

        $sourceProvider
            ->expects(self::once())
            ->method('cleanup')
            ->with('/temporary/firmware-source');

        $processor = new BuildJobProcessor(
            $repository,
            $sourceProvider,
            $workspace,
            $resolver,
            $artifactStorage,
            $platformLookup,
            $logger,
            $generationBindingValidator,
        );

        $processor->process($job->getId());

        self::assertSame(
            BuildStatus::SUCCEEDED,
            $job->getStatus(),
            'Build processor failure: ' . ($job->getFailureMessage() ?? 'No failure message recorded.'),
        );
        self::assertSame(1, $job->getAttemptCount());
        self::assertCount(1, $job->getResult()?->getArtifacts() ?? []);
    }

    public function testItDoesNothingWhenTheJobCannotBeClaimed(): void
    {
        $repository = $this->createMock(BuildJobRepositoryInterface::class);
        $sourceProvider = $this->createMock(BuildSourceProviderInterface::class);
        $workspace = $this->createMock(BuildWorkspaceInterface::class);
        $resolver = $this->createMock(BuildCompilerResolverInterface::class);
        $artifactStorage = $this->createMock(BuildArtifactStorageInterface::class);
        $platformLookup = $this->createMock(PlatformLookupInterface::class);
        $logger = $this->createMock(LoggerInterface::class);
        $generationBindingValidator = $this->createMock(BuildJobGenerationBindingValidator::class);
        $generationBindingValidator->expects(self::never())->method('validate');

        $repository
            ->expects(self::once())
            ->method('claimQueued')
            ->willReturn(null);

        $sourceProvider->expects(self::never())->method('getSourceDirectory');
        $workspace->expects(self::never())->method('create');
        $resolver->expects(self::never())->method('resolve');
        $artifactStorage->expects(self::never())->method('store');

        $processor = new BuildJobProcessor(
            $repository,
            $sourceProvider,
            $workspace,
            $resolver,
            $artifactStorage,
            $platformLookup,
            $logger,
            $generationBindingValidator,
        );

        $processor->process('55555555-5555-4555-8555-555555555555');
    }

    public function testItRejectsSuccessfulCompilationWithoutFirmwareBinary(): void
    {
        file_put_contents($this->workspaceDirectory . '/firmware.map', 'map data');

        $job = $this->createJob();

        $repository = $this->createMock(BuildJobRepositoryInterface::class);
        $sourceProvider = $this->createMock(BuildSourceProviderInterface::class);
        $workspace = $this->createMock(BuildWorkspaceInterface::class);
        $resolver = $this->createMock(BuildCompilerResolverInterface::class);
        $compiler = $this->createMock(BuildCompilerInterface::class);
        $artifactStorage = $this->createMock(BuildArtifactStorageInterface::class);
        $platformLookup = $this->createMock(PlatformLookupInterface::class);
        $logger = $this->createMock(LoggerInterface::class);
        $generationBindingValidator = $this->createMock(BuildJobGenerationBindingValidator::class);


        $repository->method('claimQueued')->willReturnCallback(
            static function () use ($job): BuildJob {
                $job->start();
                return $job;
            },
        );

        $platformLookup->method('isSelectable')->willReturn(true);
        $sourceProvider->method('getSourceDirectory')->willReturn('/temporary/source');
        $workspace->method('create')->willReturn($this->workspaceDirectory);
        $resolver->method('resolve')->willReturn($compiler);

        $compiler
            ->method('compile')
            ->willReturn(BuildResult::success(100, artifacts: [
                new BuildArtifact(
                    BuildArtifactType::MAP_FILE,
                    'firmware.map',
                    'firmware.map',
                    'text/plain',
                    1,
                    hash('sha256', 'x'),
                ),
            ]));

        $repository->expects(self::once())->method('save');
        $artifactStorage->expects(self::once())->method('deleteForBuild');
        $artifactStorage->expects(self::never())->method('store');

        $processor = new BuildJobProcessor(
            $repository,
            $sourceProvider,
            $workspace,
            $resolver,
            $artifactStorage,
            $platformLookup,
            $logger,
            $generationBindingValidator,
        );

        $processor->process($job->getId());

        self::assertSame(BuildStatus::FAILED, $job->getStatus());
        self::assertStringContainsString(
            'without producing a firmware binary',
            $job->getFailureMessage() ?? '',
        );
    }

    private function createJob(): BuildJob
    {
        return BuildJob::create(
            '11111111-1111-4111-8111-111111111111',
            '22222222-2222-4222-8222-222222222222',
            new BuildTarget('ESP32', 'esp32dev'),
            null,
            '33333333-3333-4333-8333-333333333333',
            '44444444-4444-4444-8444-444444444444',
            str_repeat('a', 64),
        );
    }

    public function testItRejectsAnUnboundBuildJobBeforeAccessingItsSource(): void
    {
        $job = BuildJob::create(
            '11111111-1111-4111-8111-111111111111',
            '22222222-2222-4222-8222-222222222222',
            new BuildTarget('ESP32', 'esp32dev'),
        );

        $repository = $this->createMock(BuildJobRepositoryInterface::class);
        $sourceProvider = $this->createMock(BuildSourceProviderInterface::class);
        $workspace = $this->createMock(BuildWorkspaceInterface::class);
        $resolver = $this->createMock(BuildCompilerResolverInterface::class);
        $artifactStorage = $this->createMock(BuildArtifactStorageInterface::class);
        $platformLookup = $this->createMock(PlatformLookupInterface::class);
        $logger = $this->createMock(LoggerInterface::class);
        $generationBindingValidator = $this->createMock(BuildJobGenerationBindingValidator::class);

        $generationBindingValidator
            ->expects(self::once())
            ->method('validate')
            ->with($job)
            ->willThrowException(new \DomainException(
                'Build job is not bound to an immutable firmware configuration revision and generation attempt.',
            ));

        $repository
            ->expects(self::once())
            ->method('claimQueued')
            ->with($job->getId())
            ->willReturnCallback(static function () use ($job): BuildJob {
                $job->start();

                return $job;
            });

        $sourceProvider->expects(self::never())->method('getSourceDirectory');
        $workspace->expects(self::never())->method('create');
        $resolver->expects(self::never())->method('resolve');
        $platformLookup->expects(self::never())->method('isSelectable');
        $artifactStorage->expects(self::once())->method('deleteForBuild');
        $repository->expects(self::once())->method('save');

        $processor = new BuildJobProcessor(
            $repository,
            $sourceProvider,
            $workspace,
            $resolver,
            $artifactStorage,
            $platformLookup,
            $logger,
            $generationBindingValidator,
        );

        $processor->process($job->getId());

        self::assertSame(BuildStatus::FAILED, $job->getStatus());
        self::assertStringContainsString(
            'not bound to an immutable firmware configuration revision',
            $job->getFailureMessage() ?? '',
        );
    }
}
