<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Presentation\Controller;

use App\Modules\Build\Application\Service\BuildJobSubmissionService;
use App\Modules\Build\Domain\Repository\BuildJobRepositoryInterface;
use App\Modules\Build\Application\Contract\BuildArtifactStorageInterface;
use App\Modules\Build\Domain\Enum\BuildArtifactType;
use App\Modules\Build\Domain\ValueObject\BuildArtifact;
use App\Modules\Build\Domain\ValueObject\BuildTarget;
use App\Modules\Device\Application\Service\DeviceManagementService;
use App\Modules\Device\Domain\Repository\DeviceRepositoryInterface;
use App\Modules\Firmware\Domain\Entity\Firmware;
use App\Modules\Firmware\Domain\Enum\FirmwareStatus;
use App\Modules\Firmware\Application\Service\FirmwarePartitionTableValidator;
use App\Modules\Firmware\Domain\Enum\FirmwareTargetType;
use App\Modules\Firmware\Domain\Repository\FirmwareRepositoryInterface;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationConfiguration;
use App\Modules\Firmware\Domain\ValueObject\FirmwareVersion;
use App\Modules\Firmware\Application\Service\FirmwareGenerationSubmissionService;
use App\Modules\Firmware\Application\Service\FirmwareDeletionService;
use App\Modules\Firmware\Application\Contract\FirmwareTransactionInterface;
use App\Modules\Project\Application\Service\ProjectAccessAuthorizationService;
use App\Modules\Firmware\Infrastructure\Integration\PlatformIO\PlatformIoBoardCatalogProgressStore;
use App\Modules\Project\Domain\Entity\Project;
use App\Modules\Project\Domain\Repository\ProjectRepositoryInterface;
use App\Modules\Firmware\Application\Contract\FirmwareArtifactStorageInterface;
use App\Modules\Firmware\Domain\ValueObject\FirmwarePartitionTableConfiguration;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use App\Modules\Firmware\Application\Service\FirmwareBinaryArchiveService;
use App\Modules\User\Domain\Entity\User;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use App\Modules\Firmware\Domain\Catalog\Esp32ArduinoBuildFlagCatalog;
use DomainException;
use App\Modules\Firmware\Infrastructure\Integration\PlatformIO\PlatformIoRegistryClient;
use App\Modules\Firmware\Infrastructure\Integration\PlatformIO\PlatformIoBoardCatalogProvider;
use JsonException;
use Psr\Cache\InvalidArgumentException;
use RuntimeException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Throwable;
use Psr\Log\LoggerInterface;

#[Route('/{_locale<%app.supported_locales%>}/projects/{projectId}/firmware', name: 'app_project_firmware_')]
final class ProjectFirmwareController extends AbstractController
{
    public function __construct(
        private readonly ProjectRepositoryInterface $projectRepository,
        private readonly ProjectAccessAuthorizationService $projectAuthorization,
        private readonly DeviceManagementService $deviceManagement,
        private readonly FirmwareRepositoryInterface $firmwareRepository,
        private readonly FirmwareGenerationSubmissionService $firmwareGenerationSubmission,
        private readonly BuildJobSubmissionService $buildSubmission,
        private readonly BuildJobRepositoryInterface $buildJobs,
        private readonly BuildArtifactStorageInterface $buildArtifactStorage,
        private readonly FirmwareDeletionService $firmwareDeletion,
        private readonly FirmwareBinaryArchiveService $binaryArchive,
        private readonly FirmwareTransactionInterface $firmwareTransaction,
        private readonly DeviceRepositoryInterface $deviceRepository,
        private readonly FirmwareArtifactStorageInterface $artifactStorage,
        private readonly LoggerInterface $logger,
        private readonly PlatformIoRegistryClient $platformIoRegistry,
        private readonly PlatformIoBoardCatalogProvider $platformIoBoardCatalog,
        private readonly FirmwarePartitionTableValidator $partitionTableValidator,
        private readonly PlatformIoBoardCatalogProgressStore $boardCatalogProgress,
    ) {
    }

    #[Route('', name: 'index', methods: ['GET'])]
    public function index(string $_locale, string $projectId): Response
    {
        $project = $this->getEditableProject($projectId);
        $devices = $this->deviceManagement->listActiveByProject($projectId);
        $firmwares = $this->firmwareRepository->findByProject($projectId);
        $firmwareCountsByDevice = [];
        foreach ($devices as $device) $firmwareCountsByDevice[$device->getId()] = $this->firmwareRepository->countActiveByProjectAndDevice($projectId, $device->getId());

        $buildsByFirmware = [];
        $successfulBuildsByFirmware = [];
        $binaryArchivesByFirmware = [];

        foreach ($firmwares as $firmware) {

            $firmwareId = $firmware->getId();

            $buildsByFirmware[$firmwareId] = $this->buildJobs->findRecentByProjectAndFirmware($projectId, $firmwareId);

            $successfulBuildsByFirmware[$firmwareId] = $this->buildJobs->findSuccessfulByProjectAndFirmware($projectId, $firmwareId, 1);

            try {
                $binaryArchivesByFirmware[$firmwareId] = $this->binaryArchive->hasArchive($firmwareId);
            }
            catch (Throwable $exception) {
                $binaryArchivesByFirmware[$firmwareId] = false;

                $this->logger->warning(
                    'The preserved firmware binary archive could not be inspected.',
                    [
                        'firmware_id' => $firmwareId,
                        'exception' => $exception,
                    ],
                );
            }
        }

        return $this->render('firmware/project_index.html.twig', [
            'locale' => $_locale,
            'project' => $project,
            'devices' => $devices,
            'firmwares' => $firmwares,
            'buildsByFirmware' => $buildsByFirmware,
            'buildFlagCatalog' => Esp32ArduinoBuildFlagCatalog::all(),
            'successfulBuildsByFirmware' => $successfulBuildsByFirmware,
            'firmwareCountsByDevice' => $firmwareCountsByDevice,
            'binaryArchivesByFirmware' => $binaryArchivesByFirmware,
            'targetTypes' => FirmwareTargetType::cases(),
        ]);
    }

    #[Route('/platform-versions', name: 'platform_versions', methods: ['GET'])]
    public function platformVersions(string $projectId): JsonResponse
    {
        $this->getEditableProject($projectId);

        try {
            $versions = $this->platformIoRegistry->getAvailableVersions();

            return new JsonResponse([
                'versions' => $versions,
                // This is a UI preference only, never a generation fallback.
                'defaultVersion' => in_array('7.1.2', $versions, true) ? '7.1.2' : null,
            ], Response::HTTP_OK, [
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }
        catch (Throwable $exception) {
            $this->logger->error(
                'PlatformIO Registry versions could not be retrieved.',
                [
                    'project_id' => $projectId,
                    'exception' => $exception,
                ],
            );

            return new JsonResponse([
                'error' => 'PlatformIO versions are temporarily unavailable. Please try again.',
            ], Response::HTTP_SERVICE_UNAVAILABLE, [
                'Cache-Control' => 'no-store',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }
    }

    /**
     * @throws InvalidArgumentException
     */
    #[Route('/boards', name: 'boards', methods: ['GET'])]
    public function boards(Request $request, string $projectId): JsonResponse
    {
        $this->getEditableProject($projectId);

        $platformVersion = trim((string) $request->query->get('platform_version', ''),);

        $framework = strtolower(trim((string) $request->query->get('framework', 'arduino')),);

        $progressId = trim((string) $request->query->get('progress_id', ''),);

        if ($progressId !== '' && preg_match('/^[a-f0-9]{32}$/D', $progressId) !== 1) {
            return new JsonResponse(['error' => 'The board catalog progress identifier is invalid.',], Response::HTTP_UNPROCESSABLE_ENTITY, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',]);
        }

        if ($platformVersion === '') {
            return new JsonResponse(['error' => 'Select a PlatformIO platform version first.',], Response::HTTP_UNPROCESSABLE_ENTITY, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',]);
        }

        if ($framework !== 'arduino') {
            return new JsonResponse(['error' => 'The selected framework is not supported by this firmware target.',], Response::HTTP_UNPROCESSABLE_ENTITY, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',]);
        }

        if ($progressId !== '') {

            $this->boardCatalogProgress->start($progressId, $projectId, $platformVersion,);

            $this->boardCatalogProgress->setStage($progressId, 'checking',);
        }

        /*
         * PlatformIO may need considerable time to install the exact
         * platform and framework packages on a cache miss.
         * Extend this request's PHP execution limit without requiring
         * a change to the machine-wide php.ini configuration.
         */
        set_time_limit(4200);

        /*
         * The board catalog request can spend several minutes installing
         * a platform package. Release the PHP session lock so the browser's
         * separate progress-polling requests can run concurrently.
         */
        if ($request->hasSession() && $request->getSession()->isStarted()) {
            $request->getSession()->save();
        }

        try {

            $availableVersions = $this->platformIoRegistry->getAvailableVersions();

            if (!in_array($platformVersion, $availableVersions, true)) {

                if ($progressId !== '') {

                    $this->boardCatalogProgress->setStage($progressId, 'error',);
                }

                return new JsonResponse(['error' => 'The selected PlatformIO version is not available in the Registry.',], Response::HTTP_UNPROCESSABLE_ENTITY, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',]);
            }

            $onStage = $progressId === '' ? null : fn (string $stage) => $this->boardCatalogProgress->setStage($progressId, $stage,);

            $boards = $this->platformIoBoardCatalog->getBoards($platformVersion, $framework, $onStage,);

            $partitionAvailability = $this->platformIoBoardCatalog->getPartitionAvailability($platformVersion, $framework,);

            return new JsonResponse(['platformVersion' => $platformVersion, 'framework' => $framework, 'boards' => $boards, 'partitionAvailability' => $partitionAvailability,], Response::HTTP_OK, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',]);
        }
        catch (Throwable $exception) {

            if ($progressId !== '') {

                $this->boardCatalogProgress->setStage($progressId, 'error',);
            }

            $this->logger->error('The PlatformIO board catalog could not be retrieved.', ['project_id' => $projectId, 'platform_version' => $platformVersion, 'framework' => $framework, 'exception' => $exception,],);

            return new JsonResponse(['error' => 'The board catalog is temporarily unavailable. Please try again.',], Response::HTTP_SERVICE_UNAVAILABLE, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',]);
        }
    }

    #[Route('/boards/progress/{progressId}', name: 'boards_progress', requirements: ['progressId' => '[a-f0-9]{32}'], methods: ['GET'],)]
    public function boardsProgress(string $projectId, string $progressId,): JsonResponse {

        $this->getEditableProject($projectId);

        $progress = $this->boardCatalogProgress->findForProject($progressId, $projectId,);

        if ($progress === null) {
            throw $this->createNotFoundException('Board catalog progress was not found.',);
        }

        return new JsonResponse([
            'platformVersion' => $progress['platformVersion'],
            'stage' => $progress['stage'],
            'terminal' => $progress['terminal'],
        ], Response::HTTP_OK, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    #[Route('/{firmwareId}', name: 'show', methods: ['GET'])]
    public function show(string $_locale, string $projectId, string $firmwareId,): Response {

        $project = $this->getEditableProject($projectId);
        $firmware = $this->getProjectFirmware($firmwareId, $projectId);

        if ($firmware->isDeleted()) throw $this->createNotFoundException('Firmware not found.');

        $attempt = $firmware->getGenerationAttemptId();
        $attemptId = $attempt?->getValue();

        $files = [];
        $manifest = null;

        // Only expose source artifacts after successful generation.
        if ($firmware->getStatus() === FirmwareStatus::GENERATED && $attemptId !== null) {

            $files = $this->artifactStorage->listFiles($firmware->getId(), $attemptId,);

            foreach ($files as $file) {

                if ($file->getPath() !== 'omni-firmware-manifest.json') {
                    continue;
                }

                try {
                    $decoded = json_decode($file->getContent(), true, 512, JSON_THROW_ON_ERROR,);

                    if (is_array($decoded)) {
                        $manifest = $decoded;
                    }
                }
                catch (JsonException $exception) {

                    $this->logger->warning(
                        'The generated firmware manifest is not valid JSON.',
                        [
                            'firmware_id' => $firmwareId,
                            'attempt_id' => $attemptId,
                            'exception' => $exception,
                        ],
                    );
                }

                break;
            }
        }

        return $this->render('firmware/show.html.twig', [
            'locale' => $_locale,
            'project' => $project,
            'firmware' => $firmware,
            'attemptId' => $attemptId,
            'files' => $files,
            'manifest' => $manifest,
        ]);
    }

    /**
     * Displays one generated text source file.
     *
     * Binary files and files larger than 1 MiB are not rendered in the browser.
     */
    #[Route('/{firmwareId}/source', name: 'source', methods: ['GET'],)]
    public function source(Request $request, string $projectId, string $firmwareId,): Response {

        $this->getEditableProject($projectId);
        $firmware = $this->getProjectFirmware($firmwareId, $projectId);
        if ($firmware->isDeleted()) throw $this->createNotFoundException('Firmware not found.');

        if ($firmware->getStatus() !== FirmwareStatus::GENERATED) {
            throw $this->createNotFoundException('Generated firmware not found.');
        }

        $attemptId = $firmware->getGenerationAttemptId();

        if ($attemptId === null) {
            throw $this->createNotFoundException('The firmware has no generation attempt.',);
        }

        $path = (string) $request->query->get('path', '');

        // The path must match a file recorded in this firmware's metadata.
        $knownFile = null;

        foreach ($firmware->getSourceFiles() as $file) {
            if ($file->getPath() === $path) {
                $knownFile = $file;
                break;
            }
        }

        if ($knownFile === null) {
            throw $this->createNotFoundException('Source file not found.');
        }

        if ($knownFile->getSize() > 1024 * 1024) {
            throw $this->createAccessDeniedException('Files larger than 1 MiB cannot be previewed.',);
        }

        $content = $this->artifactStorage->read($firmware->getId(), $attemptId->getValue(), $knownFile->getPath(),);

        if ($content === null || str_contains($content, "\0") || !mb_check_encoding($content, 'UTF-8')) {
            throw $this->createNotFoundException('The requested file is unavailable as text.',);
        }

        if (!hash_equals($knownFile->getChecksum(), hash('sha256', $content))) {
            $this->logger->critical(
                'A generated firmware source file failed its checksum verification.',
                ['firmware_id' => $firmwareId, 'attempt_id' => $attemptId->getValue(), 'path' => $knownFile->getPath(),],
            );

            throw $this->createNotFoundException('The source file failed integrity verification.',);
        }

        return new Response(
            $content,
            Response::HTTP_OK,
            [
                'Content-Type' => 'text/plain; charset=UTF-8',
                'X-Content-Type-Options' => 'nosniff',
                'Content-Security-Policy' => "default-src 'none'; sandbox",
                'Cache-Control' => 'private, no-store',
            ],
        );
    }

    #[Route('/create', name: 'create', methods: ['POST'])]
    public function create(Request $request, string $_locale, string $projectId,): Response {

        $this->getEditableProject($projectId);

        if (!$this->isCsrfTokenValid('create_project_firmware_' . $projectId, (string) $request->request->get('_token'),)) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        try {

            $deviceId = trim((string) $request->request->get('device_id'));
            $name = trim((string) $request->request->get('name'));
            $version = new FirmwareVersion((string) $request->request->get('version'),);

            $firmware = $this->firmwareTransaction->transactional(function () use ($projectId, $deviceId, $name, $version): Firmware {
                $this->assertActiveProjectDevice($deviceId, $projectId);
                $device = $this->deviceRepository->findByIdForUpdate($deviceId);
                if ($device === null || $device->getProjectId() !== $projectId) throw new DomainException('The selected device is unavailable.');
                if ($this->firmwareRepository->countActiveByProjectAndDevice($projectId, $deviceId) >= 2) {
                    throw new DomainException('The Free plan allows up to 2 firmware versions per device.');
                }
                if ($this->firmwareRepository->findByProjectDeviceAndVersion($projectId, $deviceId, $version->getValue()) !== null) {
                    throw new DomainException('A firmware with this version already exists for this device.');
                }
                $firmware = Firmware::create($projectId, $deviceId, $name, $version);
                $this->firmwareRepository->save($firmware);
                return $firmware;
            });

            $this->addFlash('success', 'Firmware draft created.');
        }
        catch (DomainException | \InvalidArgumentException | JsonException $exception) {
            $this->addFlash('error', $exception->getMessage());
        }
        catch (Throwable) {
            $this->addFlash('error', 'The operation failed unexpectedly. Check the application logs.',);
        }

        return $this->redirectToRoute('app_project_firmware_index', [
            '_locale' => $_locale,
            'projectId' => $projectId,
        ]);
    }

    #[Route('/{firmwareId}/generation-status', name: 'generation_status', methods: ['GET'])]
    public function generationStatus(string $_locale, string $projectId, string $firmwareId): JsonResponse
    {
        $this->getEditableProject($projectId);
        $firmware = $this->getProjectFirmware($firmwareId, $projectId);

        return new JsonResponse([
            'status' => $firmware->getStatus()->value,
            'progress' => $firmware->getGenerationProgress(),
            'message' => $firmware->getGenerationMessage(),
            'error' => $firmware->getGenerationError(),
        ], Response::HTTP_OK, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    #[Route('/{firmwareId}/download/bin', name: 'download_bin', methods: ['GET'])]
    public function downloadBinary(string $projectId, string $firmwareId): Response
    {
        $this->getEditableProject($projectId);
        $firmware = $this->getProjectFirmware($firmwareId, $projectId);
        if ($firmware->isDeleted()) throw $this->createNotFoundException('Firmware not found.');
        $build = $this->buildJobs->findSuccessfulByProjectAndFirmware($projectId, $firmwareId, 1)[0] ?? null;
        $artifact = $this->findArtifact($build, 'firmware.bin');
        if ($artifact === null) throw $this->createNotFoundException('A successful firmware.bin is not available.');
        $contents = $this->buildArtifactStorage->read($artifact);
        if ($contents === null) throw $this->createNotFoundException('The stored firmware binary is unavailable.');
        return new Response($contents, Response::HTTP_OK, [
            'Content-Type' => 'application/octet-stream',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, 'firmware.bin'),
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    #[Route('/{firmwareId}/download/zip', name: 'download_zip', methods: ['GET'])]
    public function downloadBuildFiles(string $projectId, string $firmwareId): Response
    {
        $this->getEditableProject($projectId);
        $firmware = $this->getProjectFirmware($firmwareId, $projectId);
        if ($firmware->isDeleted()) throw $this->createNotFoundException('Firmware not found.');
        if (!class_exists(\ZipArchive::class)) throw new ServiceUnavailableHttpException(null, 'ZIP support is unavailable.');
        $build = $this->buildJobs->findSuccessfulByProjectAndFirmware($projectId, $firmwareId, 1)[0] ?? null;
        if (!$build instanceof \App\Modules\Build\Domain\Entity\BuildJob) throw $this->createNotFoundException('A successful build is not available.');
        $result = $build->getResult();
        $files = [];
        foreach ($result?->getArtifacts() ?? [] as $artifact) {
            if (in_array($artifact->fileName, ['firmware.bin', 'firmware.elf', 'firmware.map', 'partitions.bin', 'bootloader.bin'], true)) $files[] = $artifact;
        }
        if ($files === []) throw $this->createNotFoundException('No downloadable build files were found.');
        $temporary = tempnam(sys_get_temp_dir(), 'omniesp-build-');
        if ($temporary === false) throw new \RuntimeException('Unable to prepare the build archive.');
        try {
            $zip = new \ZipArchive();
            if ($zip->open($temporary, \ZipArchive::OVERWRITE) !== true) throw new \RuntimeException('Unable to create the build archive.');
            foreach ($files as $artifact) {
                $contents = $this->buildArtifactStorage->read($artifact);
                if ($contents === null || !$zip->addFromString($artifact->fileName, $contents)) throw new \RuntimeException('A build artifact could not be added to the archive.');
            }
            if (!$zip->close()) throw new \RuntimeException('Unable to finalize the build archive.');
            $contents = file_get_contents($temporary);
            if ($contents === false) throw new \RuntimeException('Unable to read the completed build archive.');
            return new Response($contents, Response::HTTP_OK, [
                'Content-Type' => 'application/zip',
                'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, 'firmware-build-' . $firmware->getVersion()->getValue() . '.zip'),
                'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
            ]);
        } finally {
            if (is_file($temporary)) @unlink($temporary);
        }
    }

    #[Route('/{firmwareId}/download/binaries', name: 'download_binaries', methods: ['GET'])]
    public function downloadAllBinaries(string $projectId, string $firmwareId,): Response {

        $this->getEditableProject($projectId);

        $firmware = $this->getProjectFirmware($firmwareId, $projectId);

        if ($firmware->isDeleted()) {
            throw $this->createNotFoundException('Firmware not found.');
        }

        $maximumBuildJobs = 500;
        $maximumBinaryFiles = 1000;
        $maximumBinaryFileBytes = 25 * 1024 * 1024;
        $maximumTotalBinaryBytes = 100 * 1024 * 1024;

        $totalJobs = $this->buildJobs->countByProjectAndFirmware($projectId, $firmwareId,);

        if ($totalJobs > $maximumBuildJobs) {
            throw new ServiceUnavailableHttpException(null, 'The complete build history is too large to prepare safely.',);
        }

        $jobs = $this->buildJobs->findAllByProjectAndFirmware($projectId, $firmwareId, $maximumBuildJobs,);

        if (count($jobs) !== $totalJobs) {
            throw new ServiceUnavailableHttpException(null, 'The complete build history could not be retrieved.',);
        }

        if (!class_exists(\ZipArchive::class)) {
            throw new ServiceUnavailableHttpException(null, 'ZIP support is unavailable.',);
        }

        $temporary = tempnam(sys_get_temp_dir(), 'omniesp-firmware-binaries-',);

        if ($temporary === false) {
            throw new RuntimeException('Unable to prepare the binary download.',);
        }

        $zip = new \ZipArchive();
        $zipOpened = false;
        $keepTemporaryFile = false;
        $binaryCount = 0;
        $totalBinaryBytes = 0;
        $entryNames = [];

        try {

            if ($zip->open($temporary, \ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Unable to create the binary ZIP.',);
            }

            $zipOpened = true;

            foreach ($jobs as $job) {

                if (!$job instanceof \App\Modules\Build\Domain\Entity\BuildJob || $job->getProjectId() !== $projectId || $job->getFirmwareId() !== $firmwareId) {
                    throw new RuntimeException('The build history contains an invalid firmware association.',);
                }

                $recordedPaths = [];

                foreach ($job->getResult()?->getArtifacts() ?? [] as $artifact) {

                    if (!$artifact instanceof BuildArtifact) {
                        throw new RuntimeException('A build contains invalid artifact metadata.',);
                    }

                    if (strtolower(pathinfo($artifact->fileName, PATHINFO_EXTENSION)) !== 'bin') {
                        continue;
                    }

                    ++$binaryCount;

                    if ($binaryCount > $maximumBinaryFiles) {
                        throw new RuntimeException('The firmware has more than 1,000 binary files. The download was stopped.',);
                    }

                    if ($artifact->sizeBytes < 0 || $artifact->sizeBytes > $maximumBinaryFileBytes) {
                        throw new RuntimeException(sprintf('Binary artifact "%s" exceeds the 25 MB per-file download limit.', $artifact->fileName,),);
                    }

                    if ($artifact->sizeBytes > $maximumTotalBinaryBytes - $totalBinaryBytes) {
                        throw new RuntimeException('The firmware binaries exceed the 100 MB total download limit.',);
                    }

                    $expectedPath = $job->getId() . '/' . $artifact->fileName;

                    $actualPath = str_replace('\\', '/', $artifact->relativePath,);

                    if ($actualPath !== $expectedPath) {
                        throw new RuntimeException('A binary artifact references an unexpected build directory.',);
                    }

                    $recordedPaths[] = $actualPath;

                    // read() verifies the artifact against its stored metadata.
                    // Only one artifact's contents are held here at a time.
                    $contents = $this->buildArtifactStorage->read($artifact);

                    if ($contents === null || strlen($contents) !== $artifact->sizeBytes || !hash_equals(strtolower($artifact->sha256), hash('sha256', $contents),)) {
                        throw new RuntimeException(sprintf('Binary artifact "%s" could not be verified.', $artifact->fileName,),);
                    }

                    $entryName = sprintf('builds/%s/%s', $job->getId(), $artifact->fileName,);

                    if (isset($entryNames[$entryName])) {
                        throw new RuntimeException('Duplicate binary archive entry detected.',);
                    }

                    if (!$zip->addFromString($entryName, $contents)) {
                        throw new RuntimeException('A binary artifact could not be added to the ZIP.',);
                    }

                    $entryNames[$entryName] = true;
                    $totalBinaryBytes += strlen($contents);

                    unset($contents);
                }

                // Reject unregistered physical .bin files instead of silently
                // omitting them from the download.
                $physicalPaths = $this->buildArtifactStorage->listBinaryFiles($job->getId(),);

                sort($recordedPaths, SORT_STRING);
                sort($physicalPaths, SORT_STRING);

                if ($recordedPaths !== $physicalPaths) {
                    throw new RuntimeException(sprintf('The physical binaries for build "%s" do not match their recorded artifact metadata.', $job->getId(),),);
                }
            }

            if ($binaryCount === 0) {
                throw $this->createNotFoundException('No binary files are available for this firmware.',);
            }

            if (!$zip->close()) {
                throw new RuntimeException('Unable to finalize the binary ZIP.',);
            }

            $zipOpened = false;

            if (!is_file($temporary) || is_link($temporary) || !is_readable($temporary)) {
                throw new RuntimeException('The completed binary ZIP is unavailable.',);
            }

            $zipSize = filesize($temporary);

            if ($zipSize === false || $zipSize <= 0) {
                throw new RuntimeException('The completed binary ZIP is empty or could not be verified.',);
            }

            $response = new BinaryFileResponse($temporary);

            $response->setContentDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, 'firmware-binaries.zip',);

            $response->headers->set('Content-Type', 'application/zip',);

            $response->headers->set('Cache-Control', 'private, no-store',);

            $response->headers->set('X-Content-Type-Options', 'nosniff',);

            // Symfony removes the temporary ZIP after it has been sent.
            $response->deleteFileAfterSend(true);
            $keepTemporaryFile = true;

            return $response;
        }
        finally {

            if ($zipOpened) {
                $zip->close();
            }

            if (!$keepTemporaryFile && is_file($temporary)) {
                @unlink($temporary);
            }
        }
    }

    #[Route('/{firmwareId}/archive/bin', name: 'download_archived_bin', methods: ['GET'])]
    public function downloadArchivedBinary(string $projectId, string $firmwareId): Response
    {
        $this->getEditableProject($projectId);

        $firmware = $this->getProjectFirmware($firmwareId, $projectId);

        if (!$firmware->isDeleted()) {
            throw $this->createNotFoundException('The preserved firmware archive is not available.');
        }

        $contents = $this->binaryArchive->readLatestBinary($firmwareId);

        if ($contents === null) {
            throw $this->createNotFoundException('No preserved latest successful firmware.bin is available.',);
        }

        return new Response($contents, Response::HTTP_OK, [
            'Content-Type' => 'application/octet-stream',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, 'firmware.bin',),
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    #[Route('/{firmwareId}/archive/binaries', name: 'download_archived_binaries', methods: ['GET'])]
    public function downloadArchivedBinaries(string $projectId, string $firmwareId): Response
    {
        $this->getEditableProject($projectId);

        $firmware = $this->getProjectFirmware($firmwareId, $projectId);

        if (!$firmware->isDeleted()) {
            throw $this->createNotFoundException('The preserved firmware archive is not available.');
        }

        $path = $this->binaryArchive->getZipFilePath($firmwareId);

        if ($path === null) {
            throw $this->createNotFoundException(
                'The preserved firmware binary ZIP is unavailable.',
            );
        }

        $response = new BinaryFileResponse($path);

        $response->setContentDisposition(
            HeaderUtils::DISPOSITION_ATTACHMENT,
            'firmware-binaries.zip',
        );

        $response->headers->set('Content-Type', 'application/zip');
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        // The preserved archive must remain available after the download.
        $response->deleteFileAfterSend(false);

        return $response;
    }

    #[Route('/{firmwareId}/archive/delete', name: 'delete_binary_archive', methods: ['POST'])]
    public function deleteBinaryArchive(Request $request, string $_locale, string $projectId, string $firmwareId,): Response {

        $this->getEditableProject($projectId);

        $firmware = $this->getProjectFirmware($firmwareId, $projectId);

        if (!$firmware->isDeleted()) {
            throw $this->createAccessDeniedException('The preserved archive can only be removed after firmware deletion.',);
        }

        if (!$firmware->isDeletionCleanupCompleted()) {
            throw $this->createAccessDeniedException('The preserved archive cannot be removed until firmware file cleanup has completed.',);
        }

        if (!$this->isCsrfTokenValid('delete_firmware_binary_archive_' . $firmwareId, (string) $request->request->get('_token'),)) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        if ($request->request->get('confirmation') !== 'yes') {
            throw $this->createAccessDeniedException('Explicit confirmation is required to permanently delete the preserved archive.',);
        }

        try {

            if (!$this->binaryArchive->hasArchive($firmwareId)) {
                throw new DomainException('No preserved binary archive exists for this firmware.',);
            }

            $this->binaryArchive->deleteArchive($firmwareId);

            $this->addFlash('success', 'The preserved firmware binary archive was permanently deleted.',);
        }
        catch (DomainException $exception) {
            $this->addFlash('error', $exception->getMessage());
        }
        catch (Throwable $exception) {$this->logger->error('The preserved firmware binary archive could not be deleted.', ['firmware_id' => $firmwareId, 'exception' => $exception,],);

            $this->addFlash('error', 'The preserved archive could not be deleted. Check the application logs.',);
        }

        return $this->redirectToRoute(
            'app_project_firmware_index',
            [
                '_locale' => $_locale,
                'projectId' => $projectId,
            ],
        );
    }

    private function findArtifact(?\App\Modules\Build\Domain\Entity\BuildJob $build, string $fileName): ?\App\Modules\Build\Domain\ValueObject\BuildArtifact
    {
        foreach ($build?->getResult()?->getArtifacts() ?? [] as $artifact) {
            if ($artifact->fileName === $fileName && $artifact->type === BuildArtifactType::FIRMWARE_BINARY) return $artifact;
        }
        return null;
    }

    #[Route('/{firmwareId}/build', name: 'build', methods: ['POST'])]
    public function build(Request $request, string $_locale, string $projectId, string $firmwareId): Response
    {
        $isAjax = $request->isXmlHttpRequest();

        $this->getEditableProject($projectId);

        $firmware = $this->getProjectFirmware($firmwareId, $projectId);

        if ($firmware->isDeleted()) {
            throw $this->createNotFoundException('Firmware not found.');
        }

        if (!$this->isCsrfTokenValid('submit_project_firmware_build_' . $firmwareId, (string) $request->request->get('_token'),)) {

            if ($isAjax) {
                return new JsonResponse(['error' => 'Your request could not be verified. Refresh the page and try again.',], Response::HTTP_FORBIDDEN, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',]);
            }

            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        try {

            $this->assertActiveProjectDevice($firmware->getDeviceId(), $projectId);

            $environment = trim((string) $request->request->get('environment', ''));

            if ($firmware->getStatus()->canStartGeneration()) {

                $platformVersion = trim((string) $request->request->get('platform_version', ''),);

                $boardId = trim((string) $request->request->get('board', ''),);

                $boardMetadata = $this->assertSupportedPlatformBoard($platformVersion, $boardId);

                $submittedParameters = $request->request->all();
                $submittedBuildFlags = $submittedParameters['build_flags'] ?? [];

                if (!is_array($submittedBuildFlags)) {
                    throw new DomainException('The submitted build flag selection is invalid.');
                }

                $buildFlags = Esp32ArduinoBuildFlagCatalog::validateSelection($submittedBuildFlags, $boardMetadata,);

                $submittedCustomFlags = $submittedParameters['custom_build_flags'] ?? [];

                if (!is_array($submittedCustomFlags) || !array_is_list($submittedCustomFlags)) {
                    throw new DomainException('The submitted custom build flags are invalid.');
                }

                $normalizedCustomFlags = [];

                foreach ($submittedCustomFlags as $submittedCustomFlag) {

                    if (!is_array($submittedCustomFlag)) {
                        throw new DomainException('A submitted custom build flag is invalid.');
                    }

                    $hasValue = ($submittedCustomFlag['has_value'] ?? '0') === '1';

                    $normalizedCustomFlags[] = [
                        'name' => $submittedCustomFlag['name'] ?? null,
                        'has_value' => $hasValue,
                        'value' => $hasValue ? ($submittedCustomFlag['value'] ?? null) : null,
                    ];
                }

                $customBuildFlags = Esp32ArduinoBuildFlagCatalog::validateCustomFlags($normalizedCustomFlags, $buildFlags,);

                $boardBuildMetadata = $boardMetadata['build'] ?? [];
                $boardMcu = is_array($boardBuildMetadata) && is_string($boardBuildMetadata['mcu'] ?? null) ? strtolower(trim($boardBuildMetadata['mcu'])) : null;

                $flashCapacityMb = $this->resolveFlashCapacityMb($request, $boardMetadata,);

                $flashMode = $this->resolveFlashMode($request, $boardMetadata);
                $flashFrequency = $this->resolveFlashFrequency($request, $boardMetadata);
                $monitorSpeed = $this->resolveMonitorSpeed($request, $boardMetadata);

                $partitionValidation = $this->resolvePartitionTableConfiguration($request, $platformVersion, $boardId, $flashCapacityMb,);

                $partitionTable = $partitionValidation['configuration'];

                $target = new BuildTarget('ESP32', $environment);

                $configuration = new FirmwareGenerationConfiguration(
                    FirmwareTargetType::MCU,
                    'esp32',
                    'esp32',
                    'platformio',
                    'arduino',
                    [
                        'platform_version' => $platformVersion,
                        'board' => $boardId,
                        'board_mcu' => $boardMcu,
                        'flash_capacity_mb' => $flashCapacityMb,
                        'flash_mode' => $flashMode,
                        'flash_frequency' => $flashFrequency,
                        'monitor_speed' => $monitorSpeed,
                        'maximum_application_partition_bytes' => $partitionValidation['maximumApplicationPartitionBytes'],
                        'build_environment' => $target->environment,
                    ],
                    $partitionTable,
                    $buildFlags,
                    $customBuildFlags,
                );

                $queued = $this->firmwareGenerationSubmission->submit($firmwareId, $configuration,);

                if ($queued->getStatus() !== FirmwareStatus::QUEUED) {
                    throw new DomainException('Firmware source generation was not queued successfully.',);
                }

                $this->addFlash('success', 'Firmware source generation was queued. Generate firmware will be available when source generation completes.',);

            }
            elseif ($firmware->getStatus() === FirmwareStatus::GENERATED) {

                $configuration = $firmware->getGenerationConfiguration();

                if ($configuration === null) {
                    throw new DomainException('The firmware has no saved generation configuration.',);
                }

                $savedEnvironment = $configuration->options['build_environment'] ?? null;

                if (is_string($savedEnvironment) && $savedEnvironment !== '') {
                    $environment = $savedEnvironment;
                }

                $target = new BuildTarget(strtoupper($configuration->platformCode), $environment,);

                $user = $this->getUser();

                if (!$user instanceof User) {

                    if ($isAjax) {

                        return new JsonResponse([
                            'error' => 'Your session has expired. Sign in again and retry the build.',
                        ], Response::HTTP_UNAUTHORIZED, [
                            'Cache-Control' => 'private, no-store',
                            'X-Content-Type-Options' => 'nosniff',
                        ]);
                    }

                    throw $this->createAccessDeniedException('Authentication is required.');
                }

                $job = $this->buildSubmission->submit($firmware->getId(), $projectId, $target, $user->getId(),);

                if ($isAjax) {

                    return new JsonResponse([
                        'jobId' => $job->getId(),
                        'status' => $job->getStatus()->value,
                    ], Response::HTTP_ACCEPTED, [
                        'Cache-Control' => 'private, no-store',
                        'X-Content-Type-Options' => 'nosniff',
                    ]);
                }

                $this->addFlash('success', sprintf('Build job "%s" is QUEUED.', $job->getId()),);

            }
            else
            {
                throw new DomainException('Firmware must be a draft or generated source before this action can continue.',);
            }
        }
        catch (DomainException | \InvalidArgumentException $exception) {

            if ($isAjax) {
                return new JsonResponse([
                    'error' => $exception->getMessage(),
                ], Response::HTTP_UNPROCESSABLE_ENTITY, [
                    'Cache-Control' => 'private, no-store',
                    'X-Content-Type-Options' => 'nosniff',
                ]);
            }

            $this->addFlash('error', $exception->getMessage());

        }
        catch (RuntimeException $exception) {

            $this->logger->warning(
                'Firmware build submission could not be completed.',
                [
                    'exception' => $exception,
                    'firmware_id' => $firmwareId,
                    'project_id' => $projectId,
                ],
            );

            if ($isAjax) {

                return new JsonResponse([
                    'error' => 'The build service is temporarily unavailable. Please try again.',
                ], Response::HTTP_SERVICE_UNAVAILABLE, [
                    'Cache-Control' => 'private, no-store',
                    'X-Content-Type-Options' => 'nosniff',
                ]);
            }

            $this->addFlash('error', 'The build service is temporarily unavailable. Please try again.',);

        }
        catch (Throwable $exception) {

            $this->logger->error(

                'Firmware build workflow could not be submitted.',
                [
                    'exception' => $exception,
                    'firmware_id' => $firmwareId,
                    'project_id' => $projectId,
                ],
            );

            if ($isAjax) {
                return new JsonResponse([
                    'error' => 'The operation failed unexpectedly. Check the application logs.',
                ], Response::HTTP_INTERNAL_SERVER_ERROR, [
                    'Cache-Control' => 'private, no-store',
                    'X-Content-Type-Options' => 'nosniff',
                ]);
            }

            $this->addFlash('error', 'The operation failed unexpectedly. Check the application logs.',);
        }

        return $this->redirectToRoute('app_project_firmware_index', [
            '_locale' => $_locale,
            'projectId' => $projectId,
        ]);
    }

    #[Route('/{firmwareId}/delete', name: 'delete', methods: ['POST'])]
    public function delete(Request $request, string $_locale, string $projectId, string $firmwareId): Response
    {
        $this->getEditableProject($projectId);
        $this->getProjectFirmware($firmwareId, $projectId);

        if (!$this->isCsrfTokenValid('delete_project_firmware_' . $firmwareId, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        try {

            $result = $this->firmwareDeletion->delete($projectId, $firmwareId);

            if ($result->wasCorrupted) {

                if ($result->binaryArchiveCreated) {
                    $this->addFlash('success', 'The corrupted firmware was deleted. Its verified binary archive has been preserved and is available for download.',);
                }
                else
                {
                    $this->addFlash('warning', 'The corrupted firmware was deleted, but it had no eligible binary files to archive.',);
                }
            }
            else
            {
                $this->addFlash('success', 'The firmware version was deleted. Its history remains available. Any binaries you wanted to keep had to be downloaded before deletion.',);
            }
        }
        catch (DomainException $exception) {
            $this->addFlash('error', $exception->getMessage());
        }
        catch (Throwable $exception) {
            $this->logger->error('Firmware files could not be fully removed.', ['firmware_id' => $firmwareId, 'exception' => $exception]);
            $this->addFlash('error', 'Firmware deletion could not be completed. If it has already been marked deleted, you can retry its file cleanup.',);
        }
        return $this->redirectToRoute('app_project_firmware_index', ['_locale' => $_locale, 'projectId' => $projectId]);
    }

    #[Route('/{firmwareId}/cleanup/retry', name: 'retry_deletion_cleanup', methods: ['POST'])]
    public function retryDeletionCleanup(Request $request, string $_locale, string $projectId, string $firmwareId,): Response {

        $this->getEditableProject($projectId);

        $firmware = $this->getProjectFirmware($firmwareId, $projectId);

        if (!$firmware->isDeleted()) {
            throw $this->createNotFoundException('Deleted firmware not found.');
        }

        if (!$this->isCsrfTokenValid('retry_firmware_deletion_cleanup_' . $firmwareId, (string) $request->request->get('_token'),)) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        try {

            $this->firmwareDeletion->cleanupDeletedFirmware($projectId, $firmwareId,);

            $this->addFlash('success', 'Firmware file cleanup completed successfully.',);
        }
        catch (DomainException $exception) {
            $this->addFlash('error', $exception->getMessage());
        }
        catch (Throwable $exception) {

            $this->logger->error('Firmware deletion cleanup could not be completed.', ['firmware_id' => $firmwareId, 'exception' => $exception,],);

            $this->addFlash('error', 'Firmware cleanup is still pending. You can safely retry it later.',);
        }

        return $this->redirectToRoute(
            'app_project_firmware_index',
            [
                '_locale' => $_locale,
                'projectId' => $projectId,
            ],
        );
    }

    /**
     * Resolves, validates, and normalizes every supported partition-table input.
     *
     * All partition modes use the same parser and validator. Only normalized
     * CSV content is persisted in the immutable generation configuration.
     *
     * @return array{
     *     configuration: FirmwarePartitionTableConfiguration,
     *     maximumApplicationPartitionBytes: int
     * }
     */
    private function resolvePartitionTableConfiguration(Request $request, string $platformVersion, string $boardId, int $flashCapacityMb,): array {

        $mode = trim((string) $request->request->get('partition_mode', ''));

        $sourceFilename = null;
        $content = null;

        if ($mode === 'board_default' || $mode === 'huge_app') {

            $table = $this->platformIoBoardCatalog->getPartitionTable($platformVersion, 'arduino', $boardId, $mode,);

            $content = $table['content'] ?? null;
            $sourceFilename = $table['filename'] ?? null;

            if (!is_string($content) || $content === '' || !is_string($sourceFilename) || $sourceFilename === '') {
                throw new DomainException('The selected PlatformIO partition table is unavailable or invalid.',);
            }
        }
        elseif ($mode === 'custom_csv') {

            $file = $request->files->get('partition_csv');

            if (!$file instanceof UploadedFile || !$file->isValid()) {
                throw new DomainException('Select a valid partition CSV file.');
            }

            $size = $file->getSize();

            if ($size === false || $size < 1 || $size > FirmwarePartitionTableConfiguration::MAX_CSV_BYTES) {
                throw new DomainException('The partition CSV must contain between 1 byte and 128 KiB.',);
            }

            $sourceFilename = basename(str_replace('\\', '/', $file->getClientOriginalName()),);

            if (strtolower(pathinfo($sourceFilename, PATHINFO_EXTENSION)) !== 'csv') {
                throw new DomainException('The uploaded partition file must have a .csv extension.',);
            }

            $content = $file->getContent();

            if (!is_string($content) || strlen($content) < 1 || strlen($content) > FirmwarePartitionTableConfiguration::MAX_CSV_BYTES) {
                throw new DomainException('The uploaded partition CSV could not be read or exceeds the size limit.',);
            }
        }
        elseif ($mode === 'visual') {

            $content = $request->request->get('partition_visual_csv');

            if (!is_string($content) || trim($content) === '') {
                throw new DomainException('Add and complete at least one partition in the visual editor.',);
            }

            $sourceFilename = 'visual-editor.csv';
        }
        else
        {
            throw new DomainException('Select a supported partition table option.');
        }

        if (!is_string($content) || strlen($content) > FirmwarePartitionTableConfiguration::MAX_CSV_BYTES || str_contains($content, "\0") || preg_match('//u', $content) !== 1) {
            throw new DomainException('The partition table is invalid or exceeds the 128 KiB limit.',);
        }

        try {
            $validated = $this->partitionTableValidator->validate($content, $flashCapacityMb,);
        }
        catch (\InvalidArgumentException $exception) {
            throw new DomainException($exception->getMessage(), previous: $exception,);
        }

        $normalizedCsv = $validated['normalizedCsv'];

        $configuration = match ($mode) {
            'board_default' => FirmwarePartitionTableConfiguration::boardDefault($normalizedCsv, $sourceFilename,),
            'huge_app' => FirmwarePartitionTableConfiguration::hugeApplication($normalizedCsv, $sourceFilename,),
            'custom_csv' => FirmwarePartitionTableConfiguration::customCsv($normalizedCsv, $sourceFilename,),
            'visual' => FirmwarePartitionTableConfiguration::visualEditor($normalizedCsv,),
        };

        return [
            'configuration' => $configuration,
            'maximumApplicationPartitionBytes' => $validated['maximumApplicationPartitionBytes'],
        ];
    }

    /**
     * Resolves the effective physical flash capacity.
     *
     * The default is taken from the authoritative board JSON. The user may
     * override it, but only with one of the supported physical capacities.
     *
     * @param array<string, mixed> $boardMetadata
     */
    private function resolveFlashCapacityMb(Request $request, array $boardMetadata,): int {

        $upload = $boardMetadata['upload'] ?? null;

        if (!is_array($upload)) {
            throw new DomainException(
                'The selected board does not provide flash-capacity metadata.',
            );
        }

        $boardFlashSize = $upload['flash_size'] ?? null;

        if (
            !is_string($boardFlashSize)
            || preg_match('/^([0-9]+)\s*(?:MB|M)$/iD', trim($boardFlashSize), $matches) !== 1
        ) {
            throw new DomainException(
                'The selected board does not provide a supported default flash capacity.',
            );
        }

        $boardDefaultMb = (int) $matches[1];

        $supportedCapacities = [2, 4, 8, 16, 32, 64, 128];

        if (!in_array($boardDefaultMb, $supportedCapacities, true)) {
            throw new DomainException(
                'The selected board reports an unsupported default flash capacity.',
            );
        }

        $submitted = trim((string) $request->request->get('flash_capacity_mb', ''));

        // Non-JavaScript submissions may omit the field. In that case, use
        // the verified board default rather than browser-provided metadata.
        if ($submitted === '') {
            return $boardDefaultMb;
        }

        if (preg_match('/^[0-9]+$/D', $submitted) !== 1) {
            throw new DomainException(
                'Enter a valid physical flash capacity in MB.',
            );
        }

        $capacityMb = (int) $submitted;

        if (!in_array($capacityMb, $supportedCapacities, true)) {
            throw new DomainException(
                'Choose a supported physical flash capacity: 2, 4, 8, 16, 32, 64, or 128 MB.',
            );
        }

        return $capacityMb;
    }

    /**
     * Resolves the selected flash mode against the supported generator values.
     *
     * The exact selected board metadata provides the initial default.
     * A valid user override is permitted.
     *
     * @param array<string, mixed> $boardMetadata
     */
    private function resolveFlashMode(Request $request, array $boardMetadata): string
    {
        $build = $boardMetadata['build'] ?? [];
        $boardDefault = is_array($build) ? ($build['flash_mode'] ?? null) : null;

        $submitted = $request->request->get('flash_mode');

        if ($submitted !== null && !is_string($submitted)) {
            throw new DomainException('The submitted flash mode is invalid.');
        }

        $mode = trim($submitted ?? '');

        if ($mode === '') {
            $mode = is_string($boardDefault)
                ? strtolower(trim($boardDefault))
                : '';
        }

        if (!in_array($mode, ['qio', 'qout', 'dio', 'dout'], true)) {
            throw new DomainException(
                'Select a supported flash mode: QIO, QOUT, DIO, or DOUT.',
            );
        }

        return $mode;
    }

    /**
     * Resolves the selected flash frequency against the supported generator values.
     *
     * The exact selected board metadata provides the initial default.
     * A valid user override is permitted.
     *
     * @param array<string, mixed> $boardMetadata
     */
    private function resolveFlashFrequency(Request $request, array $boardMetadata): string
    {
        $build = $boardMetadata['build'] ?? [];
        $boardDefault = is_array($build) ? ($build['f_flash'] ?? null) : null;

        $submitted = $request->request->get('flash_frequency');

        if ($submitted !== null && !is_string($submitted)) {
            throw new DomainException('The submitted flash frequency is invalid.');
        }

        $frequency = trim($submitted ?? '');

        if ($frequency === '') {
            $frequency = is_string($boardDefault)
                ? trim($boardDefault)
                : '';
        }

        if (!in_array(
            $frequency,
            ['80000000L', '40000000L', '26000000L', '20000000L'],
            true,
        )) {
            throw new DomainException(
                'Select a supported flash frequency: 80, 40, 26, or 20 MHz.',
            );
        }

        return $frequency;
    }

    /**
     * Resolves the serial monitor speed.
     *
     * A board default is used only when explicitly available in its metadata.
     * PlatformIO upload.speed is deliberately not treated as monitor speed.
     *
     * @param array<string, mixed> $boardMetadata
     */
    private function resolveMonitorSpeed(Request $request, array $boardMetadata): int
    {
        $build = $boardMetadata['build'] ?? [];

        $boardDefault = $boardMetadata['monitor_speed']
            ?? (is_array($build) ? ($build['monitor_speed'] ?? null) : null);

        $submitted = $request->request->get('monitor_speed');

        if (
            $submitted !== null
            && !is_string($submitted)
            && !is_int($submitted)
        ) {
            throw new DomainException('The submitted serial monitor speed is invalid.');
        }

        $value = $submitted !== null ? trim((string) $submitted) : '';

        if ($value === '') {
            if (!is_string($boardDefault) && !is_int($boardDefault)) {
                throw new DomainException(
                    'Select a serial monitor speed because the selected board does not provide a monitor-speed default.',
                );
            }

            $value = trim((string) $boardDefault);
        }

        if (preg_match('/^[0-9]{1,7}$/D', $value) !== 1) {
            throw new DomainException('Enter a valid serial monitor speed.');
        }

        $speed = (int) $value;

        if ($speed < 300 || $speed > 5_000_000) {
            throw new DomainException(
                'The serial monitor speed must be between 300 and 5,000,000 baud.',
            );
        }

        return $speed;
    }

    /**
     * Returns authoritative board metadata from the exact selected platform
     * version. Browser-submitted board metadata is never trusted.
     *
     * @return array<string, mixed>
     */
    private function assertSupportedPlatformBoard(string $platformVersion, string $boardId,): array {

        if (preg_match(
                '/^(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9]*)(?:-[0-9A-Za-z.-]+)?(?:\+[0-9A-Za-z.-]+)?$/D',
                $platformVersion,
            ) !== 1) {
            throw new DomainException('Select a valid PlatformIO platform version.');
        }

        if (preg_match('/^[a-zA-Z0-9_-]{1,64}$/D', $boardId) !== 1) {
            throw new DomainException('Select a valid PlatformIO board.');
        }

        $availableVersions = $this->platformIoRegistry->getAvailableVersions();

        if (!in_array($platformVersion, $availableVersions, true)) {
            throw new DomainException(
                'The selected PlatformIO platform version is no longer available. Refresh the version list and select an available version.',
            );
        }

        $boards = $this->platformIoBoardCatalog->getBoards(
            $platformVersion,
            'arduino',
        );

        foreach ($boards as $board) {
            if (($board['id'] ?? null) !== $boardId) {
                continue;
            }

            $metadata = $board['metadata'] ?? null;

            if (!is_array($metadata)) {
                throw new DomainException(
                    'The selected board does not contain valid PlatformIO metadata.',
                );
            }

            return $metadata;
        }

        throw new DomainException(sprintf(
            'Board "%s" is not available for PlatformIO version "%s" with the Arduino framework. Select a compatible board.',
            $boardId,
            $platformVersion,
        ));
    }

    private function getEditableProject(string $projectId): Project
    {
        $user = $this->getUser();

        if (!$user instanceof User) {
            throw $this->createAccessDeniedException(
                'Authentication is required.',
            );
        }

        $this->projectAuthorization->assertCanEdit(
            $projectId,
            $user->getId(),
        );

        $project = $this->projectRepository->findById($projectId);

        if (!$project instanceof Project) {
            throw $this->createNotFoundException('Project not found.');
        }

        return $project;
    }

    private function getProjectFirmware(string $firmwareId, string $projectId,): Firmware {
        $firmware = $this->firmwareRepository->findById($firmwareId);

        if (!$firmware instanceof Firmware
            || $firmware->getProjectId() !== $projectId
        ) {
            throw $this->createNotFoundException('Firmware not found.');
        }

        return $firmware;
    }

    private function assertActiveProjectDevice(string $deviceId, string $projectId,): void {
        $activeDevices = $this->deviceManagement->listActiveByProject(
            $projectId,
        );

        foreach ($activeDevices as $device) {
            if ($device->getId() === $deviceId) {
                // Also verify the device/project relationship through
                // the dedicated Device application service.
                $this->deviceManagement->getByIdAndProject(
                    $deviceId,
                    $projectId,
                );

                return;
            }
        }

        throw new DomainException(
            'The selected device is not active in this project.',
        );
    }
}
