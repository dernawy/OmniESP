<?php

declare(strict_types=1);

namespace App\Tests\Modules\Firmware\Unit\Presentation\Controller;

use App\Modules\Firmware\Presentation\Controller\ProjectFirmwareController;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Attribute\Route;

final class ProjectFirmwareControllerTest extends TestCase
{
    public function testFirmwareControllerHasExpectedRoutePrefix(): void
    {
        $reflection = new \ReflectionClass(ProjectFirmwareController::class);

        $attributes = $reflection->getAttributes(Route::class);

        self::assertNotEmpty($attributes);

        /** @var Route $route */
        $route = $attributes[0]->newInstance();

        self::assertSame(
            '/{_locale<%app.supported_locales%>}/projects/{projectId}/firmware',
            $route->getPath()
        );
    }

    /**
     * @throws \ReflectionException
     */
    public function testFirmwareActionsHaveRouteAttributes(): void
    {
        $expectedMethods = [
            'index',
            'show',
            'source',
            'create',
            'generationStatus',
            'build',
            'downloadBinary',
            'downloadBuildFiles',
            'delete',
            'platformVersions',
            'boards',
            'boardsProgress',
            'downloadAllBinaries',
            'downloadArchivedBinary',
            'downloadArchivedBinaries',
            'deleteBinaryArchive',
        ];

        $reflection = new \ReflectionClass(ProjectFirmwareController::class);

        foreach ($expectedMethods as $methodName) {
            self::assertTrue(
                $reflection->hasMethod($methodName),
                sprintf('Expected firmware action "%s" to exist.', $methodName)
            );

            self::assertNotEmpty(
                $reflection->getMethod($methodName)->getAttributes(Route::class),
                sprintf('Expected firmware action "%s" to have a Route attribute.', $methodName)
            );
        }
    }

    /**
     * @throws \ReflectionException
     */
    public function testBinaryArchiveRoutesUseExpectedMethods(): void
    {
        $reflection = new \ReflectionClass(ProjectFirmwareController::class);

        $expectedRoutes = [
            'downloadAllBinaries' => [
                'download_binaries',
                '/{firmwareId}/download/binaries',
                ['GET'],
            ],
            'downloadArchivedBinary' => [
                'download_archived_bin',
                '/{firmwareId}/archive/bin',
                ['GET'],
            ],
            'downloadArchivedBinaries' => [
                'download_archived_binaries',
                '/{firmwareId}/archive/binaries',
                ['GET'],
            ],
            'deleteBinaryArchive' => [
                'delete_binary_archive',
                '/{firmwareId}/archive/delete',
                ['POST'],
            ],
        ];

        foreach ($expectedRoutes as $methodName => [$name, $path, $methods]) {
            $attributes = $reflection
                ->getMethod($methodName)
                ->getAttributes(Route::class);

            self::assertNotEmpty($attributes);

            /** @var Route $route */
            $route = $attributes[0]->newInstance();

            self::assertSame($name, $route->getName());
            self::assertSame($path, $route->getPath());
            self::assertSame($methods, $route->getMethods());
        }
    }

    public function testGenerationStatusRouteIsGetOnly(): void
    {
        $reflection = new \ReflectionClass(ProjectFirmwareController::class);
        $route = $reflection->getMethod('generationStatus')->getAttributes(Route::class)[0]->newInstance();

        self::assertSame('generation_status', $route->getName());
        self::assertSame('/{firmwareId}/generation-status', $route->getPath());
        self::assertSame(['GET'], $route->getMethods());
    }
    public function testFirmwareCreationIsPostOnly(): void
    {
        $reflection = new \ReflectionClass(ProjectFirmwareController::class);

        $method = $reflection->getMethod('create');
        $attributes = $method->getAttributes(Route::class);

        self::assertNotEmpty($attributes);

        /** @var Route $route */
        $route = $attributes[0]->newInstance();

        self::assertSame('create', $route->getName());
        self::assertSame(['POST'], $route->getMethods());
    }

    public function testFirmwareDetailsRouteIsGetOnly(): void
    {
        $reflection = new \ReflectionClass(ProjectFirmwareController::class);

        $attributes = $reflection
            ->getMethod('show')
            ->getAttributes(Route::class);

        self::assertNotEmpty($attributes);

        /** @var Route $route */
        $route = $attributes[0]->newInstance();

        self::assertSame('show', $route->getName());
        self::assertSame('/{firmwareId}', $route->getPath());
        self::assertSame(['GET'], $route->getMethods());
    }

    public function testFirmwareSourcePreviewRouteIsGetOnly(): void
    {
        $reflection = new \ReflectionClass(ProjectFirmwareController::class);

        $attributes = $reflection
            ->getMethod('source')
            ->getAttributes(Route::class);

        self::assertNotEmpty($attributes);

        /** @var Route $route */
        $route = $attributes[0]->newInstance();

        self::assertSame('source', $route->getName());
        self::assertSame('/{firmwareId}/source', $route->getPath());
        self::assertSame(['GET'], $route->getMethods());
    }

    public function testFirmwareDetailsActionDoesNotRejectNonGeneratedFirmwareByStatus(): void
    {
        $reflection = new \ReflectionMethod(
            ProjectFirmwareController::class,
            'show',
        );

        $lines = file($reflection->getFileName());

        self::assertIsArray($lines);

        $showSource = implode(
            '',
            array_slice(
                $lines,
                $reflection->getStartLine() - 1,
                $reflection->getEndLine() - $reflection->getStartLine() + 1,
            ),
        );

        self::assertStringContainsString(
            '$firmware->getStatus() === FirmwareStatus::GENERATED',
            $showSource,
        );

        self::assertStringNotContainsString(
            'Generated firmware not found.',
            $showSource,
        );
    }

    public function testPlatformVersionsRouteIsGetOnly(): void
    {
        $reflection = new \ReflectionClass(ProjectFirmwareController::class);

        $route = $reflection->getMethod('platformVersions')->getAttributes(Route::class)[0]->newInstance();

        self::assertSame('platform_versions', $route->getName());
        self::assertSame('/platform-versions', $route->getPath());
        self::assertSame(['GET'], $route->getMethods());
    }

    public function testBoardCatalogRouteIsGetOnly(): void
    {
        $reflection = new \ReflectionClass(ProjectFirmwareController::class);

        $route = $reflection->getMethod('boards')->getAttributes(Route::class)[0]->newInstance();

        self::assertSame('boards', $route->getName());
        self::assertSame('/boards', $route->getPath());
        self::assertSame(['GET'], $route->getMethods());
    }

    public function testBoardCatalogProgressRouteIsGetOnly(): void
    {
        $reflection = new \ReflectionClass(ProjectFirmwareController::class);

        $route = $reflection
            ->getMethod('boardsProgress')
            ->getAttributes(Route::class)[0]
            ->newInstance();

        self::assertSame('boards_progress', $route->getName());
        self::assertSame(
            '/boards/progress/{progressId}',
            $route->getPath(),
        );
        self::assertSame(['GET'], $route->getMethods());
        self::assertSame(
            ['progressId' => '[a-f0-9]{32}'],
            $route->getRequirements(),
        );
    }

    public function testEditableProjectHelperUsesCentralProjectAuthorization(): void
    {
        $source = $this->getControllerMethodSource('getEditableProject');

        self::assertStringContainsString(
            '$this->projectAuthorization->assertCanEdit(',
            $source,
        );

        self::assertStringContainsString(
            '$user->getId()',
            $source,
        );
    }

    public function testFirmwareLookupRejectsFirmwareFromAnotherProject(): void
    {
        $source = $this->getControllerMethodSource('getProjectFirmware');

        self::assertStringContainsString(
            '$firmware->getProjectId() !== $projectId',
            $source,
        );

        self::assertStringContainsString(
            'Firmware not found.',
            $source,
        );
    }

    /**
     * @throws \ReflectionException
     */
    public function testBinaryDownloadEndpointsRequireProjectEditAccessAndFirmwareOwnership(): void
    {
        foreach ([
                     'downloadAllBinaries',
                     'downloadArchivedBinary',
                     'downloadArchivedBinaries',
                 ] as $methodName) {
            $source = $this->getControllerMethodSource($methodName);

            self::assertStringContainsString(
                '$this->getEditableProject($projectId);',
                $source,
                $methodName,
            );

            self::assertStringContainsString(
                '$this->getProjectFirmware($firmwareId, $projectId);',
                $source,
                $methodName,
            );
        }
    }

    /**
     * @throws \ReflectionException
     */
    public function testArchivedBinaryDownloadsRequireFirmwareSoftDeletion(): void
    {
        foreach ([
                     'downloadArchivedBinary',
                     'downloadArchivedBinaries',
                 ] as $methodName) {
            $source = $this->getControllerMethodSource($methodName);

            self::assertStringContainsString(
                '$this->getProjectFirmware($firmwareId, $projectId);',
                $source,
                $methodName,
            );

            self::assertStringContainsString(
                '$firmware->isDeleted()',
                $source,
                sprintf(
                    'Archived downloads must only be available after firmware soft deletion (%s).',
                    $methodName,
                ),
            );

            self::assertStringContainsString(
                '$this->createNotFoundException(',
                $source,
                $methodName,
            );
        }
    }

    /**
     * @throws \ReflectionException
     */
    public function testOrdinaryBinaryDownloadRejectsDeletedFirmware(): void
    {
        $source = $this->getControllerMethodSource('downloadAllBinaries');

        self::assertStringContainsString(
            '$firmware->isDeleted()',
            $source,
        );
    }

    /**
     * @throws \ReflectionException
     */
    public function testDeletionAndCleanupRetryRequireCsrfProtectionAndProjectOwnership(): void
    {
        $deleteSource = $this->getControllerMethodSource('delete');

        self::assertStringContainsString(
            '$this->getEditableProject($projectId);',
            $deleteSource,
        );

        self::assertStringContainsString(
            '$this->getProjectFirmware($firmwareId, $projectId)',
            $deleteSource,
        );

        self::assertStringContainsString(
            'delete_project_firmware_',
            $deleteSource,
        );

        $retrySource = $this->getControllerMethodSource('retryDeletionCleanup');

        self::assertStringContainsString(
            '$this->getEditableProject($projectId);',
            $retrySource,
        );

        self::assertStringContainsString(
            '$this->getProjectFirmware($firmwareId, $projectId)',
            $retrySource,
        );

        self::assertStringContainsString(
            '$firmware->isDeleted()',
            $retrySource,
        );

        self::assertStringContainsString(
            'retry_firmware_deletion_cleanup_',
            $retrySource,
        );
    }

    /**
     * @throws \ReflectionException
     */
    public function testPermanentArchiveDeletionRequiresCsrfAndExplicitConfirmation(): void
    {
        $source = $this->getControllerMethodSource('deleteBinaryArchive');

        self::assertStringContainsString(
            '$this->getEditableProject($projectId);',
            $source,
        );

        self::assertStringContainsString(
            '$this->getProjectFirmware($firmwareId, $projectId)',
            $source,
        );

        self::assertStringContainsString(
            '$firmware->isDeleted()',
            $source,
        );

        self::assertStringContainsString(
            'delete_firmware_binary_archive_',
            $source,
        );

        self::assertStringContainsString(
            "$request->request->get('confirmation') !== 'yes'",
            $source,
        );

        self::assertStringContainsString(
            '$this->binaryArchive->deleteArchive($firmwareId);',
            $source,
        );
    }

    public function testFirmwarePagePresentsSourceGenerationAndCompilationAsIndependentStatuses(): void
    {
        $projectRoot = dirname(
            (new \ReflectionClass(ProjectFirmwareController::class))->getFileName(),
            6,
        );

        $template = file_get_contents(
            $projectRoot . '/templates/firmware/project_index.html.twig',
        );

        self::assertIsString($template);

        self::assertStringContainsString(
            'data-source-generation-status',
            $template,
        );

        self::assertStringContainsString(
            'data-compilation-status',
            $template,
        );

        self::assertStringContainsString(
            "firmware.status.value == 'generated'",
            $template,
        );

        self::assertStringContainsString(
            "latestBuild.status.value == 'SUCCEEDED'",
            $template,
        );

        self::assertStringContainsString(
            "{{ 'Generated'|trans }}",
            $template,
        );

        self::assertStringContainsString(
            "{{ 'Successful'|trans }}",
            $template,
        );

        self::assertStringNotContainsString(
            "firmware.status.value == 'SUCCEEDED'",
            $template,
        );
    }

    public function testFirmwarePagesExtendTheSharedApplicationLayout(): void
    {
        foreach (['project_index.html.twig', 'show.html.twig'] as $templateName) {
            $template = $this->getFirmwareTemplateSource($templateName);

            self::assertStringStartsWith(
                "{% extends 'base.html.twig' %}",
                $template,
                sprintf('%s must extend the shared application layout.', $templateName),
            );
        }
    }

    public function testDraftCreationFormDoesNotQueueGenerationOrCompilation(): void
    {
        $template = $this->getFirmwareTemplateSource('project_index.html.twig');

        $matched = preg_match(
            '/<form method="post" action="\{\{ path\(\'app_project_firmware_create\'[\s\S]*?<\/form>/',
            $template,
            $matches,
        );

        self::assertSame(1, $matched, 'The firmware draft creation form must exist.');

        $form = $matches[0];

        self::assertStringContainsString('name="device_id"', $form);
        self::assertStringContainsString('name="name"', $form);
        self::assertStringContainsString('name="version"', $form);
        self::assertStringContainsString(
            "csrf_token('create_project_firmware_' ~ project.id)",
            $form,
        );

        self::assertStringNotContainsString('app_project_firmware_build', $form);
        self::assertStringNotContainsString('name="platform_version"', $form);
        self::assertStringNotContainsString('name="board"', $form);
    }

    public function testGenerationQueueFormContainsCsrfAndBuildConfigurationControls(): void
    {
        $template = $this->getFirmwareTemplateSource('project_index.html.twig');

        $matched = preg_match(
            '/<form method="post" enctype="multipart\/form-data"[\s\S]*?<\/form>/',
            $template,
            $matches,
        );

        self::assertSame(1, $matched, 'The source-generation queue form must exist.');

        $form = $matches[0];

        self::assertStringContainsString(
            "csrf_token('submit_project_firmware_build_' ~ firmware.id)",
            $form,
        );

        foreach ([
                     'name="platform_version"',
                     'name="board"',
                     'name="flash_capacity_mb"',
                     'name="partition_mode"',
                     'name="partition_csv"',
                     'name="partition_visual_csv"',
                     'data-platform-board-selector',
                     'data-partition-configuration',
                     'data-build-flag-selector',
                     'data-action-progress',
                 ] as $requiredControl) {
            self::assertStringContainsString(
                $requiredControl,
                $form,
                sprintf('The generation form is missing "%s".', $requiredControl),
            );
        }

        self::assertStringContainsString('role="status" aria-live="polite"', $form);
    }

    public function testGenerationQueueFormContainsFlashModeFrequencyAndMonitorSpeedControls(): void
    {
        $template = $this->getFirmwareTemplateSource('project_index.html.twig');

        foreach ([
                     'name="flash_mode"',
                     'name="flash_frequency"',
                     'name="monitor_speed"',
                     'data-flash-mode',
                     'data-flash-frequency',
                     'data-monitor-speed',
                 ] as $requiredControl) {
            self::assertStringContainsString(
                $requiredControl,
                $template,
                sprintf('The generation form is missing "%s".', $requiredControl),
            );
        }
    }

    public function testBuildActionPersistsAllThreeFlashAndMonitorSettings(): void
    {
        $source = $this->getControllerMethodSource('build');

        foreach ([
                     '$this->resolveFlashMode($request, $boardMetadata)',
                     '$this->resolveFlashFrequency($request, $boardMetadata)',
                     '$this->resolveMonitorSpeed($request, $boardMetadata)',
                     "'flash_mode' => \$flashMode",
                     "'flash_frequency' => \$flashFrequency",
                     "'monitor_speed' => \$monitorSpeed",
                 ] as $requiredCode) {
            self::assertStringContainsString(
                $requiredCode,
                $source,
                sprintf('The build action is missing "%s".', $requiredCode),
            );
        }
    }

    public function testMonitorSpeedResolutionDoesNotUsePlatformIoUploadSpeed(): void
    {
        $reflection = new \ReflectionClass(ProjectFirmwareController::class);
        $method = $reflection->getMethod('resolveMonitorSpeed');

        $source = file_get_contents($reflection->getFileName());

        self::assertIsString($source);

        self::assertStringContainsString(
            'The selected board does not provide a monitor-speed default.',
            $source,
        );

        self::assertStringNotContainsString(
            "['upload']['speed']",
            $source,
        );
    }

    public function testVisualPartitionEditorUsesTheEspIdfOtaDataSubtype(): void
    {
        $controllerPath = (new \ReflectionClass(ProjectFirmwareController::class))
            ->getFileName();

        self::assertIsString($controllerPath);

        $javascriptPath = dirname($controllerPath, 6)
            . '/assets/controllers/modules/firmware/partition-table-editor.js';

        self::assertFileExists($javascriptPath);

        $javascript = file_get_contents($javascriptPath);

        self::assertIsString($javascript);

        self::assertStringContainsString(
            "['ota', 'OTA data']",
            $javascript,
            'The visual editor must use the ESP-IDF OTA data subtype.',
        );

        self::assertStringNotContainsString(
            "['otadata', 'OTA data']",
            $javascript,
            'The partition name must never be offered as the OTA data subtype.',
        );
    }

    public function testPlatformBoardSelectorFindsPartitionControlsInItsOwningFirmwareForm(): void
    {
        $controllerPath = (new \ReflectionClass(ProjectFirmwareController::class))
            ->getFileName();

        self::assertIsString($controllerPath);

        $projectRoot = dirname($controllerPath, 6);

        $javascriptPath = $projectRoot
            . '/assets/controllers/modules/firmware/platform-board-selector.js';

        self::assertFileExists($javascriptPath);

        $javascript = file_get_contents($javascriptPath);

        self::assertIsString($javascript);

        self::assertStringContainsString(
            "const firmwareForm = container.closest('form');",
            $javascript,
        );

        foreach ([
                     'data-partition-mode',
                     'data-partition-upload',
                     'data-partition-csv',
                     'data-partition-status',
                 ] as $selector) {
            self::assertSame(
                1,
                preg_match(
                    "/firmwareForm\?\.querySelector\(\s*'\[" . preg_quote($selector, '/') . "]'\s*,?\s*\)/",
                    $javascript,
                ),
                sprintf(
                    'The platform selector must retrieve "%s" from its owning firmware form.',
                    $selector,
                ),
            );
        }

        self::assertStringContainsString(
            '    loadVersions();',
            $javascript,
            'Platform version discovery must start after successful selector initialization.',
        );
    }

    /**
     * @throws \ReflectionException
     */
    public function testGenerationStatusEndpointRequiresProjectEditAccessAndDisablesCaching(): void
    {
        $source = $this->getControllerMethodSource('generationStatus');

        self::assertStringContainsString(
            '$this->getEditableProject($projectId);',
            $source,
        );

        self::assertStringContainsString(
            '$this->getProjectFirmware($firmwareId, $projectId);',
            $source,
        );

        self::assertStringContainsString(
            "'Cache-Control' => 'private, no-store'",
            $source,
        );

        $route = (new \ReflectionClass(ProjectFirmwareController::class))
            ->getMethod('generationStatus')
            ->getAttributes(Route::class)[0]
            ->newInstance();

        self::assertSame(['GET'], $route->getMethods());
    }

    public function testPlatformDiscoveryEndpointsRequireProjectEditAccess(): void
    {
        foreach (['platformVersions', 'boards', 'boardsProgress'] as $methodName) {
            $source = $this->getControllerMethodSource($methodName);

            self::assertStringContainsString(
                '$this->getEditableProject($projectId);',
                $source,
                sprintf('%s must authorize access to the project.', $methodName),
            );
        }
    }

    public function testPermanentArchiveRemovalUiRequiresExplicitConfirmationAndCsrf(): void
    {
        $template = $this->getFirmwareTemplateSource('project_index.html.twig');

        self::assertStringContainsString(
            "csrf_token('delete_firmware_binary_archive_' ~ firmware.id)",
            $template,
        );

        self::assertStringContainsString(
            'name="confirmation" value="yes" required',
            $template,
        );

        self::assertStringContainsString(
            "{{ 'Permanently delete archive'|trans }}",
            $template,
        );
    }

    private function getFirmwareTemplateSource(string $templateName): string
    {
        $controllerPath = (new \ReflectionClass(ProjectFirmwareController::class))->getFileName();

        self::assertIsString($controllerPath);

        $templatePath = dirname($controllerPath, 6)
            . DIRECTORY_SEPARATOR
            . 'templates'
            . DIRECTORY_SEPARATOR
            . 'firmware'
            . DIRECTORY_SEPARATOR
            . $templateName;

        self::assertFileExists($templatePath);

        $template = file_get_contents($templatePath);

        self::assertIsString($template);

        return $template;
    }

    /**
     * @throws \ReflectionException
     */
    private function getControllerMethodSource(string $methodName): string
    {
        $reflection = new \ReflectionMethod(
            ProjectFirmwareController::class,
            $methodName,
        );

        $lines = file($reflection->getFileName());

        self::assertIsArray($lines);

        return implode(
            '',
            array_slice(
                $lines,
                $reflection->getStartLine() - 1,
                $reflection->getEndLine() - $reflection->getStartLine() + 1,
            ),
        );
    }

    public function testVisualPartitionEditorCsvIsValidatedAndNormalizedThroughTheExistingConfigurationResolver(): void
    {
        $source = file_get_contents(
            dirname((new \ReflectionClass(ProjectFirmwareController::class))->getFileName())
            . '/ProjectFirmwareController.php',
        );

        self::assertIsString($source);

        self::assertStringContainsString(
            "elseif (\$mode === 'visual')",
            $source,
        );

        self::assertStringContainsString(
            "\$request->request->get('partition_visual_csv')",
            $source,
        );

        self::assertStringContainsString(
            '$this->partitionTableValidator->validate($content, $flashCapacityMb',
            $source,
        );

        self::assertStringContainsString(
            "\$normalizedCsv = \$validated['normalizedCsv']",
            $source,
        );

        self::assertStringContainsString(
            'FirmwarePartitionTableConfiguration::visualEditor($normalizedCsv',
            $source,
        );

        self::assertStringContainsString(
            'FirmwarePartitionTableConfiguration::MAX_CSV_BYTES',
            $source,
        );

        self::assertStringContainsString(
            "\$validated['maximumApplicationPartitionBytes']",
            $source,
        );
    }

    public function testBuildActionValidatesAndPersistsSubmittedCustomBuildFlags(): void
    {
        $reflection = new \ReflectionMethod(
            ProjectFirmwareController::class,
            'build',
        );

        $source = file(
            $reflection->getFileName(),
        );

        self::assertIsArray($source);

        $buildSource = implode(
            '',
            array_slice(
                $source,
                $reflection->getStartLine() - 1,
                $reflection->getEndLine() - $reflection->getStartLine() + 1,
            ),
        );

        self::assertStringContainsString(
            "['custom_build_flags']",
            $buildSource,
        );

        self::assertStringContainsString(
            'Esp32ArduinoBuildFlagCatalog::validateCustomFlags',
            $buildSource,
        );

        self::assertStringContainsString(
            '$customBuildFlags,',
            $buildSource,
        );
    }


    public function testFirmwareListDisplaysSourceGenerationAndCompilationStatusesIndependently(): void
    {
        $controllerPath = (new \ReflectionClass(ProjectFirmwareController::class))->getFileName();

        self::assertIsString($controllerPath);

        $templatePath = dirname($controllerPath, 6)
            . DIRECTORY_SEPARATOR
            . 'templates'
            . DIRECTORY_SEPARATOR
            . 'firmware'
            . DIRECTORY_SEPARATOR
            . 'project_index.html.twig';

        self::assertFileExists($templatePath);

        $template = file_get_contents($templatePath);

        self::assertIsString($template);

        self::assertStringContainsString('data-source-generation-status', $template);
        self::assertStringContainsString('data-compilation-status', $template);

        self::assertStringContainsString(
            "firmware.status.value == 'generated'",
            $template,
        );

        self::assertStringContainsString(
            "latestBuild.status.value == 'SUCCEEDED'",
            $template,
        );

        self::assertStringContainsString(
            "latestBuild.status.value == 'FAILED'",
            $template,
        );

        self::assertStringContainsString(
            "{{ 'Generated'|trans }}",
            $template,
        );

        self::assertStringContainsString(
            "{{ 'Successful'|trans }}",
            $template,
        );

        self::assertDoesNotMatchRegularExpression(
            '/latestBuild\.status(?!\.value)/',
            $template,
        );
    }

    public function testFirmwareCompilationActionIsHiddenOnlyWhileBuildIsActive(): void
    {
        $controllerPath = (new \ReflectionClass(ProjectFirmwareController::class))->getFileName();

        self::assertIsString($controllerPath);

        $templatePath = dirname($controllerPath, 6)
            . DIRECTORY_SEPARATOR
            . 'templates'
            . DIRECTORY_SEPARATOR
            . 'firmware'
            . DIRECTORY_SEPARATOR
            . 'project_index.html.twig';

        $template = file_get_contents($templatePath);

        self::assertIsString($template);

        self::assertStringContainsString(
            "(not latestBuild or latestBuild.status.value not in ['QUEUED', 'RUNNING'])",
            $template,
        );

        self::assertStringContainsString(
            "latestBuild.status.value in ['FAILED', 'CANCELLED']",
            $template,
        );
    }
}
