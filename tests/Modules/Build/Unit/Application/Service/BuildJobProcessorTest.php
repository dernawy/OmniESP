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
use App\Modules\Build\Infrastructure\Source\FirmwareBuildSourceProvider;
use App\Modules\Build\Infrastructure\Workspace\FilesystemBuildWorkspace;
use App\Modules\Firmware\Application\Contract\FirmwareArtifactStorageInterface as FirmwareSourceStorageInterface;
use App\Modules\Firmware\Domain\Entity\Firmware;
use App\Modules\Firmware\Domain\Entity\FirmwareConfigurationRevision;
use App\Modules\Firmware\Domain\Entity\FirmwareGenerationAttempt;
use App\Modules\Firmware\Domain\Enum\FirmwareTargetType;
use App\Modules\Firmware\Domain\Enum\FirmwareStatus;
use App\Modules\Firmware\Domain\Repository\FirmwareGenerationAttemptRepositoryInterface;
use App\Modules\Firmware\Domain\Repository\FirmwareRepositoryInterface;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationAttemptId;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationConfiguration;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationSnapshot;
use App\Modules\Firmware\Domain\ValueObject\FirmwareSourceFile;
use App\Modules\Firmware\Domain\ValueObject\FirmwareSourceFileMetadata;
use App\Modules\Firmware\Domain\ValueObject\FirmwareVersion;
use Symfony\Component\Uid\Uuid;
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

    /**
     * @throws \JsonException
     * @throws RandomException
     */
    public function testItPassesTheExactGeneratedAttemptProjectToTheCompiler(): void
    {
        $projectId = Uuid::v4()->toRfc4122();
        $deviceId = Uuid::v4()->toRfc4122();

        $configuration = new FirmwareGenerationConfiguration(
            FirmwareTargetType::MCU,
            'esp32',
            'esp32dev',
            'platformio',
            'arduino',
            [
                'build_environment' => 'esp32dev',
                'platform_version' => '7.1.2',
                'board' => 'esp32dev',
                'flash_capacity_mb' => 16,
                'maximum_application_partition_bytes' => 6291456,
                'flash_mode' => 'dio',
                'flash_frequency' => '40000000L',
                'monitor_speed' => 115200,
            ],
        );

        $firmware = Firmware::create(
            $projectId,
            $deviceId,
            'Immutable build pipeline test',
            new FirmwareVersion('1.0.0'),
        );

        $revision = FirmwareConfigurationRevision::create(
            $firmware->getId(),
            1,
            $configuration,
        );

        $firmware->applyConfigurationRevision($revision);

        $snapshot = new FirmwareGenerationSnapshot([
            'project_id' => $projectId,
            'features' => [],
        ]);

        $attemptId = FirmwareGenerationAttemptId::generate();

        $generatedFiles = [
            'platformio.ini' => implode("\n", [
                '[platformio]',
                'lib_dir = lib',
                '',
                '[env:esp32dev]',
                'platform = espressif32@7.1.2',
                'board = esp32dev',
                'board_build.flash_mode = dio',
                'board_build.f_flash = 40000000L',
                'board_build.flash_size = 16MB',
                'board_build.partitions = omni-partitions.csv',
                'board_upload.maximum_size = 6291456',
                'framework = arduino',
                'monitor_speed = 115200',
                '',
            ]),
            'omni-partitions.csv' => implode("\n", [
                'nvs,data,nvs,0x9000,0x5000,',
                'app0,app,factory,0x10000,0x600000,',
                '',
            ]),
            'src/main.cpp' => "void setup() {}\nvoid loop() {}\n",
        ];

        $sourceFiles = [];
        $metadata = [];

        foreach ($generatedFiles as $path => $contents) {
            $sourceFile = new FirmwareSourceFile($path, $contents);
            $sourceFiles[] = $sourceFile;
            $metadata[] = FirmwareSourceFileMetadata::fromSourceFile($sourceFile);
        }

        $firmware->queueGeneration(
            $configuration,
            $snapshot,
            $attemptId,
        );

        $firmware->startGeneration(
            $configuration,
            $snapshot,
            $attemptId,
        );

        $firmware->completeGeneration($metadata, $attemptId);

        $attempt = FirmwareGenerationAttempt::create(
            $firmware->getId(),
            $revision->getId(),
            $snapshot,
            $attemptId,
        );

        $attempt->start();
        $attempt->complete($metadata);

        $job = BuildJob::create(
            $firmware->getId(),
            $projectId,
            new BuildTarget('ESP32', 'esp32dev'),
            null,
            $revision->getId(),
            $attemptId->getValue(),
            $snapshot->getChecksum(),
        );

        $sourceRoot = sys_get_temp_dir()
            . '/omni-build-exact-source-'
            . bin2hex(random_bytes(6));

        $workspaceRoot = sys_get_temp_dir()
            . '/omni-build-exact-workspace-'
            . bin2hex(random_bytes(6));

        $firmwareRepository = $this->createMock(FirmwareRepositoryInterface::class);
        $attemptRepository = $this->createMock(FirmwareGenerationAttemptRepositoryInterface::class);
        $firmwareStorage = $this->createMock(FirmwareSourceStorageInterface::class);

        $firmwareRepository
            ->expects(self::once())
            ->method('findById')
            ->with($firmware->getId())
            ->willReturn($firmware);

        $attemptRepository
            ->expects(self::once())
            ->method('findById')
            ->with($attemptId->getValue())
            ->willReturn($attempt);

        $firmwareStorage
            ->expects(self::exactly(count($generatedFiles)))
            ->method('read')
            ->willReturnCallback(
                static fn (
                    string $firmwareId,
                    string $generationAttemptId,
                    string $relativePath,
                ): ?string => $generatedFiles[$relativePath] ?? null,
            );

        $sourceProvider = new FirmwareBuildSourceProvider(
            $firmwareRepository,
            $attemptRepository,
            $firmwareStorage,
            $sourceRoot,
        );

        $workspace = new FilesystemBuildWorkspace($workspaceRoot);

        $repository = $this->createMock(BuildJobRepositoryInterface::class);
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

        $resolver
            ->expects(self::once())
            ->method('resolve')
            ->with(self::callback(
                static fn (BuildTarget $target): bool =>
                    $target->platformCode === 'ESP32'
                    && $target->environment === 'esp32dev',
            ))
            ->willReturn($compiler);

        $compiledContents = 'compiled firmware from immutable generated project';

        $compiler
            ->expects(self::once())
            ->method('compile')
            ->willReturnCallback(
                static function (BuildExecutionRequest $request) use (
                    $generatedFiles,
                    $compiledContents,
                ): BuildResult {
                    self::assertSame('esp32dev', $request->target->environment);

                    foreach ($generatedFiles as $relativePath => $expectedContents) {
                        $actualPath = $request->workspaceDirectory
                            . DIRECTORY_SEPARATOR
                            . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);

                        self::assertFileExists($actualPath);
                        self::assertSame(
                            $expectedContents,
                            file_get_contents($actualPath),
                            sprintf('Unexpected generated project file: %s', $relativePath),
                        );
                    }

                    $outputDirectory = $request->workspaceDirectory
                        . DIRECTORY_SEPARATOR . '.pio'
                        . DIRECTORY_SEPARATOR . 'build'
                        . DIRECTORY_SEPARATOR . 'esp32dev';

                    mkdir($outputDirectory, 0700, true);

                    $binaryPath = $outputDirectory
                        . DIRECTORY_SEPARATOR . 'firmware.bin';

                    file_put_contents($binaryPath, $compiledContents);

                    return BuildResult::success(
                        1200,
                        'Compilation successful',
                        '',
                        [
                            new BuildArtifact(
                                BuildArtifactType::FIRMWARE_BINARY,
                                'firmware.bin',
                                '.pio/build/esp32dev/firmware.bin',
                                'application/octet-stream',
                                strlen($compiledContents),
                                hash('sha256', $compiledContents),
                            ),
                        ],
                    );
                },
            );

        $storedArtifact = new BuildArtifact(
            BuildArtifactType::FIRMWARE_BINARY,
            'firmware.bin',
            $job->getId() . '/firmware.bin',
            'application/octet-stream',
            strlen($compiledContents),
            hash('sha256', $compiledContents),
        );

        $artifactStorage
            ->expects(self::once())
            ->method('store')
            ->with(
                $job->getId(),
                self::callback(
                    static fn (string $path): bool =>
                        is_file($path)
                        && file_get_contents($path) === $compiledContents,
                ),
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

        $sourceManifestChecksum = $firmware->getManifestChecksum();
        $sourceFilesBeforeCompilation = $firmware->getSourceFiles();

        try {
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

            self::assertSame(BuildStatus::SUCCEEDED, $job->getStatus());
            self::assertSame(1, $job->getAttemptCount());
            self::assertCount(1, $job->getResult()?->getArtifacts() ?? []);
            // Compilation must not change the independent source-generation lifecycle.
            self::assertSame(FirmwareStatus::GENERATED, $firmware->getStatus());
            self::assertSame($attemptId->getValue(), $firmware->getGenerationAttemptId()?->getValue(),);
            self::assertSame($sourceManifestChecksum, $firmware->getManifestChecksum(),);
            self::assertSame(array_map(static fn (FirmwareSourceFileMetadata $file): array => $file->toArray(), $sourceFilesBeforeCompilation,), array_map(static fn (FirmwareSourceFileMetadata $file): array => $file->toArray(), $firmware->getSourceFiles(),),);
        }
        finally {
            if (is_dir($sourceRoot)) {
                @rmdir($sourceRoot);
            }

            if (is_dir($workspaceRoot)) {
                @rmdir($workspaceRoot);
            }
        }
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
