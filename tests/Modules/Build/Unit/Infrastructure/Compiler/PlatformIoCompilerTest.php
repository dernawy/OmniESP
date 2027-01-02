<?php

declare(strict_types=1);

namespace App\Tests\Modules\Build\Unit\Infrastructure\Compiler;

use App\Modules\Build\Application\DTO\BuildExecutionRequest;
use App\Modules\Build\Domain\ValueObject\BuildTarget;
use App\Modules\Build\Infrastructure\Compiler\PlatformIoCompiler;
use PHPUnit\Framework\TestCase;
use Random\RandomException;
use RuntimeException;

final class PlatformIoCompilerTest extends TestCase
{
    public function testItSupportsEsp32TargetsOnly(): void
    {
        $compiler = new PlatformIoCompiler();

        self::assertTrue($compiler->supports(new BuildTarget('ESP32', 'esp32dev')));
        self::assertFalse($compiler->supports(new BuildTarget('STM32', 'genericSTM32F103C8')));
    }

    /**
     * @throws RandomException
     */
    public function testItReturnsFailureWhenWorkspaceDoesNotExist(): void
    {
        $compiler = new PlatformIoCompiler();

        $result = $compiler->compile(new BuildExecutionRequest(
            buildJobId: '55555555-5555-4555-8555-555555555555',
            target: new BuildTarget('ESP32', 'esp32dev'),
            workspaceDirectory: sys_get_temp_dir() . '/missing-build-workspace-' . bin2hex(random_bytes(5)),
            timeoutSeconds: 10,
        ));

        self::assertFalse($result->successful);
        self::assertStringContainsString('workspace does not exist', $result->standardError);
    }

    public function testItReturnsFailureWhenPlatformIoConfigurationIsMissing(): void
    {
        $workspace = sys_get_temp_dir() . '/omni-platformio-test-' . bin2hex(random_bytes(5));
        mkdir($workspace, 0700, true);

        try {
            $compiler = new PlatformIoCompiler();

            $result = $compiler->compile(new BuildExecutionRequest(
                buildJobId: '55555555-5555-4555-8555-555555555555',
                target: new BuildTarget('ESP32', 'esp32dev'),
                workspaceDirectory: $workspace,
                timeoutSeconds: 10,
            ));

            self::assertFalse($result->successful);
            self::assertStringContainsString('platformio.ini', $result->standardError);
        } catch (RandomException $e) {
        } finally {
            @rmdir($workspace);
        }
    }

    public function testItRejectsAnEmptyDockerExecutablePath(): void
    {
        $this->expectException(RuntimeException::class);

        new PlatformIoCompiler(dockerBinaryPath: '   ');
    }

    public function testItRejectsAnEmptyDockerImage(): void
    {
        $this->expectException(RuntimeException::class);

        new PlatformIoCompiler(image: '   ');
    }

    public function testItRejectsAnInvalidCpuLimit(): void
    {
        $this->expectException(RuntimeException::class);

        new PlatformIoCompiler(cpuLimit: 0);
    }

    public function testItRejectsAnInvalidMemoryLimit(): void
    {
        $this->expectException(RuntimeException::class);

        new PlatformIoCompiler(memoryLimit: '2g;docker run');
    }

    public function testItRejectsAnInvalidProcessLimit(): void
    {
        $this->expectException(RuntimeException::class);

        new PlatformIoCompiler(processLimit: 1);
    }

    public function testItRejectsAnInvalidDockerCacheVolumeName(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('PlatformIO Docker volume name is invalid.');

        new PlatformIoCompiler(
            cacheVolumeName: 'invalid;docker-volume',
        );
    }

    public function testItAcceptsAValidDockerCacheVolumeName(): void
    {
        $compiler = new PlatformIoCompiler(
            cacheVolumeName: 'omniesp-platformio-cache',
        );

        self::assertTrue(
            $compiler->supports(
                new BuildTarget('ESP32', 'esp32dev'),
            ),
        );
    }

    /**
     * @throws RandomException
     */
    public function testItRejectsWorkspacePathsContainingCommas(): void
    {
        $workspace = sys_get_temp_dir()
            . DIRECTORY_SEPARATOR
            . 'omni,platformio-test-'
            . bin2hex(random_bytes(5));

        mkdir($workspace, 0700, true);

        file_put_contents($workspace . DIRECTORY_SEPARATOR . 'platformio.ini', "[env:esp32dev]\n" . "board_build.partitions = omni-partitions.csv\n",);

        file_put_contents($workspace . DIRECTORY_SEPARATOR . 'omni-partitions.csv', "nvs,data,nvs,0x9000,0x5000,\n",);

        try {
            $compiler = new PlatformIoCompiler();

            $result = $compiler->compile(new BuildExecutionRequest(
                buildJobId: '55555555-5555-4555-8555-555555555555',
                target: new BuildTarget('ESP32', 'esp32dev'),
                workspaceDirectory: $workspace,
                timeoutSeconds: 10,
            ));

            self::assertFalse($result->successful);
            self::assertStringContainsString('cannot contain commas', $result->standardError);
        }
        finally
        {
            @unlink($workspace . DIRECTORY_SEPARATOR . 'platformio.ini');
            @unlink($workspace . DIRECTORY_SEPARATOR . 'omni-partitions.csv');
            @rmdir($workspace);
        }
    }

    /**
     * @throws RandomException
     */
    public function testItRejectsAPlatformIoConfigurationWhenItsPartitionCsvIsMissing(): void
    {
        $workspace = sys_get_temp_dir()
            . '/omni-platformio-missing-partition-'
            . bin2hex(random_bytes(5));

        mkdir($workspace, 0700, true);

        file_put_contents(
            $workspace . DIRECTORY_SEPARATOR . 'platformio.ini',
            "[env:esp32dev]\n"
            . "board = esp32dev\n"
            . "board_build.partitions = omni-partitions.csv\n",
        );

        try {
            $compiler = new PlatformIoCompiler();

            $result = $compiler->compile(new BuildExecutionRequest(
                buildJobId: '55555555-5555-4555-8555-555555555555',
                target: new BuildTarget('ESP32', 'esp32dev'),
                workspaceDirectory: $workspace,
                timeoutSeconds: 10,
            ));

            self::assertFalse($result->successful);
            self::assertStringContainsString(
                'partition CSV',
                $result->standardError,
            );
        } finally {
            @unlink($workspace . DIRECTORY_SEPARATOR . 'platformio.ini');
            @rmdir($workspace);
        }
    }

    /**
     * @throws RandomException
     */
    public function testItRejectsAPartitionCsvReferenceThatEscapesTheWorkspace(): void
    {
        $workspace = sys_get_temp_dir()
            . '/omni-platformio-unsafe-partition-'
            . bin2hex(random_bytes(5));

        mkdir($workspace, 0700, true);

        file_put_contents(
            $workspace . DIRECTORY_SEPARATOR . 'platformio.ini',
            "[env:esp32dev]\n"
            . "board = esp32dev\n"
            . "board_build.partitions = ../outside.csv\n",
        );

        try {
            $compiler = new PlatformIoCompiler();

            $result = $compiler->compile(new BuildExecutionRequest(
                buildJobId: '55555555-5555-4555-8555-555555555555',
                target: new BuildTarget('ESP32', 'esp32dev'),
                workspaceDirectory: $workspace,
                timeoutSeconds: 10,
            ));

            self::assertFalse($result->successful);
            self::assertStringContainsString(
                'invalid or unsafe',
                $result->standardError,
            );
        } catch (RandomException $e) {
        } finally {
            @unlink($workspace . DIRECTORY_SEPARATOR . 'platformio.ini');
            @rmdir($workspace);
        }
    }

    /**
     * @throws RandomException
     */
    public function testItRejectsMultiplePartitionCsvReferences(): void
    {
        $workspace = sys_get_temp_dir()
            . '/omni-platformio-duplicate-partition-'
            . bin2hex(random_bytes(5));

        mkdir($workspace, 0700, true);

        file_put_contents(
            $workspace . DIRECTORY_SEPARATOR . 'platformio.ini',
            "[env:esp32dev]\n"
            . "board_build.partitions = first.csv\n"
            . "board_build.partitions = second.csv\n",
        );

        try {
            $compiler = new PlatformIoCompiler();

            $result = $compiler->compile(new BuildExecutionRequest(
                buildJobId: '55555555-5555-4555-8555-555555555555',
                target: new BuildTarget('ESP32', 'esp32dev'),
                workspaceDirectory: $workspace,
                timeoutSeconds: 10,
            ));

            self::assertFalse($result->successful);
            self::assertStringContainsString(
                'exactly one partition CSV',
                $result->standardError,
            );
        } finally {
            @unlink($workspace . DIRECTORY_SEPARATOR . 'platformio.ini');
            @rmdir($workspace);
        }
    }
}
