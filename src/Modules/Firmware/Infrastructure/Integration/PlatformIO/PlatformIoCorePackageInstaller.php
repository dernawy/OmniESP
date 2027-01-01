<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Infrastructure\Integration\PlatformIO;

use FilesystemIterator;
use Random\RandomException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Throwable;

final readonly class PlatformIoCorePackageInstaller implements PlatformIoCorePackageInstallerInterface
{
    private const VERSION_PATTERN =
        '/^(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)(?:-[0-9A-Za-z.-]+)?(?:\+[0-9A-Za-z.-]+)?$/D';

    private const MAX_PACKAGE_ENTRIES = 20000;

    private const MAX_RELATIVE_PATH_LENGTH = 512;

    private const MAX_MANIFEST_BYTES = 1048576;

    public function __construct(
        private PlatformIoProcessRunnerInterface $processRunner,
        private string $dockerBinaryPath = 'docker',
        private string $image = 'omniesp-platformio:latest',
        private float $cpuLimit = 2.0,
        private string $memoryLimit = '2g',
        private int $processLimit = 512,
        private int $installationTimeoutSeconds = 4200,
        private ?string $temporaryStorageRoot = null,
    ) {
        if (trim($this->dockerBinaryPath) === '' || trim($this->image) === '') {
            throw new RuntimeException('PlatformIO Docker configuration is invalid.');
        }

        if ($this->cpuLimit <= 0 || $this->cpuLimit > 64) {
            throw new RuntimeException('PlatformIO Docker CPU limit is invalid.');
        }

        if (!preg_match('/^[1-9][0-9]*[kmg]?$/iD', $this->memoryLimit)) {
            throw new RuntimeException('PlatformIO Docker memory limit is invalid.');
        }

        if ($this->processLimit < 32 || $this->processLimit > 65536) {
            throw new RuntimeException('PlatformIO Docker process limit is invalid.');
        }

        if ($this->installationTimeoutSeconds < 30 || $this->installationTimeoutSeconds > 4200) {
            throw new RuntimeException('PlatformIO installation timeout is invalid.');
        }
    }

    /**
     * Installs one exact platform version into isolated temporary storage.
     *
     * The callback receives the verified board definitions directory.
     * Temporary storage is removed after the callback returns or throws.
     *
     * @template T
     *
     * @param callable(string): T $callback
     * @param null|callable(string): void $onStage
     *
     * @return T
     *
     * @throws RandomException
     */
    public function withPlatformBoardDirectory(string $version, callable $callback, ?callable $onStage = null,): mixed {

        if (preg_match(self::VERSION_PATTERN, $version) !== 1) {
            throw new RuntimeException('The requested PlatformIO platform version is invalid.',);
        }

        $temporaryRoot = $this->temporaryStorageRoot ?? sys_get_temp_dir();

        if (!is_dir($temporaryRoot) || is_link($temporaryRoot)) {
            throw new RuntimeException('The temporary PlatformIO storage root is unavailable or unsafe.',);
        }

        $realTemporaryRoot = realpath($temporaryRoot);

        if ($realTemporaryRoot === false) {
            throw new RuntimeException('The temporary PlatformIO storage root is unavailable.',);
        }

        $temporaryDirectory = rtrim($realTemporaryRoot, DIRECTORY_SEPARATOR,) . DIRECTORY_SEPARATOR . 'omniesp-pio-catalog-' . bin2hex(random_bytes(16));

        if (!mkdir($temporaryDirectory, 0700, true)) {
            throw new RuntimeException('Temporary PlatformIO storage could not be created.',);
        }

        try {
            $this->assertSafeTemporaryDirectory($temporaryDirectory);

            $this->installExactPlatform($temporaryDirectory, $version, $onStage,);

            $platformDirectory = $temporaryDirectory . DIRECTORY_SEPARATOR . 'espressif32';

            $this->assertVerifiedPlatform($platformDirectory, $version);

            if ($onStage !== null) {
                $onStage('downloaded');
            }

            $this->assertSafePlatformPackageTree($platformDirectory);

            $boardsDirectory = $platformDirectory . DIRECTORY_SEPARATOR . 'boards';

            if (!is_dir($boardsDirectory) || is_link($boardsDirectory)) {
                throw new RuntimeException('The installed PlatformIO platform has no valid boards directory.',);
            }

            return $callback($boardsDirectory);
        }
        catch (ProcessTimedOutException $exception) {
            throw new RuntimeException('PlatformIO Core timed out while installing the selected platform version.', 0, $exception,);
        }
        catch (Throwable $exception) {

            if ($exception instanceof RuntimeException) {
                throw $exception;
            }

            throw new RuntimeException('PlatformIO Core could not install or inspect the selected platform version.', 0, $exception,);
        }
        finally {
            $this->removeTemporaryDirectory($temporaryDirectory);
        }
    }

    /**
     * Installs the exact platform and its selected framework package
     * into one isolated temporary PlatformIO storage directory.
     *
     * @template T
     *
     * @param callable(PlatformIoDiscoveryPackageContext): T $callback
     * @param null|callable(string): void $onStage
     *
     * @return T
     *
     * @throws RandomException
     */
    public function withPlatformDiscoveryContext(string $version, string $framework, callable $callback, ?callable $onStage = null,): mixed {

        if (preg_match(self::VERSION_PATTERN, $version) !== 1) {
            throw new RuntimeException('The requested PlatformIO platform version is invalid.',);
        }

        $framework = strtolower(trim($framework));

        if ($framework === '' || preg_match('/^[a-z0-9_-]+$/D', $framework) !== 1) {
            throw new RuntimeException('The selected PlatformIO framework identifier is invalid.',);
        }

        $temporaryRoot = $this->temporaryStorageRoot ?? sys_get_temp_dir();

        if (!is_dir($temporaryRoot) || is_link($temporaryRoot)) {
            throw new RuntimeException('The temporary PlatformIO storage root is unavailable or unsafe.',);
        }

        $realTemporaryRoot = realpath($temporaryRoot);

        if ($realTemporaryRoot === false) {
            throw new RuntimeException('The temporary PlatformIO storage root is unavailable.',);
        }

        $temporaryDirectory = rtrim($realTemporaryRoot, DIRECTORY_SEPARATOR,) . DIRECTORY_SEPARATOR . 'omniesp-pio-discovery-' . bin2hex(random_bytes(16));

        if (!mkdir($temporaryDirectory, 0700, true)) {
            throw new RuntimeException('Temporary PlatformIO discovery storage could not be created.',);
        }

        try {
            $this->assertSafeTemporaryDirectory($temporaryDirectory);

            $this->installExactPlatform($temporaryDirectory, $version, $onStage,);

            $platformDirectory = $temporaryDirectory . DIRECTORY_SEPARATOR . 'espressif32';

            $this->assertVerifiedPlatform($platformDirectory, $version);
            $this->assertSafePlatformPackageTree($platformDirectory);

            $platformManifest = $this->readPackageManifest($platformDirectory, 'platform.json',);

            $boardsDirectory = $platformDirectory . DIRECTORY_SEPARATOR . 'boards';

            if (!is_dir($boardsDirectory) || is_link($boardsDirectory)) {
                throw new RuntimeException('The installed PlatformIO platform has no valid boards directory.',);
            }

            $frameworkDefinition = $platformManifest['frameworks'][$framework] ?? null;

            if (!is_array($frameworkDefinition)) {
                throw new RuntimeException(sprintf('PlatformIO platform version "%s" does not declare framework "%s".', $version, $framework,),);
            }

            $frameworkPackageName = $frameworkDefinition['package'] ?? null;
            $packageDefinition = null;

            if (is_string($frameworkPackageName)) {
                $packageDefinition = $platformManifest['packages'][$frameworkPackageName] ?? null;
            }

            if (!is_string($frameworkPackageName) || preg_match('/^[a-z0-9][a-z0-9_-]*$/D', $frameworkPackageName) !== 1 || !is_array($packageDefinition) || ($packageDefinition['type'] ?? null) !== 'framework') {
                throw new RuntimeException(sprintf('The selected framework "%s" has invalid package metadata in the installed platform manifest.', $framework,),);
            }

            $owner = $packageDefinition['owner'] ?? null;
            $versionConstraint = $packageDefinition['version'] ?? null;

            if (!is_string($owner) || preg_match('/^[a-z0-9][a-z0-9_-]*$/D', $owner) !== 1 || !is_string($versionConstraint) || trim($versionConstraint) === '' || preg_match('/^[~^<>=0-9A-Za-z.*+|,\- ]+$/D', $versionConstraint) !== 1) {
                throw new RuntimeException('The selected framework package has an invalid owner or version constraint.',);
            }

            $this->installExactFrameworkPackage($temporaryDirectory, $owner, $frameworkPackageName, $versionConstraint,);

            $frameworkDirectory = $this->findInstalledFrameworkPackage($temporaryDirectory, $frameworkPackageName,);

            $this->assertSafePlatformPackageTree($frameworkDirectory);

            $frameworkManifest = $this->readPackageManifest($frameworkDirectory, 'package.json',);

            $frameworkPackageVersion = $frameworkManifest['version'] ?? null;

            if (($frameworkManifest['name'] ?? null) !== $frameworkPackageName || !is_string($frameworkPackageVersion) || preg_match(self::VERSION_PATTERN, $frameworkPackageVersion) !== 1) {
                throw new RuntimeException('The installed PlatformIO framework package manifest is invalid.',);
            }

            if ($onStage !== null) {
                $onStage('downloaded');
            }

            $context = new PlatformIoDiscoveryPackageContext(
                platformVersion: $version,
                framework: $framework,
                platformDirectory: $platformDirectory,
                boardsDirectory: $boardsDirectory,
                frameworkDirectory: $frameworkDirectory,
                frameworkPackageName: $frameworkPackageName,
                frameworkPackageVersion: $frameworkPackageVersion,
                platformManifest: $platformManifest,
                frameworkManifest: $frameworkManifest,
            );

            return $callback($context);
        }
        catch (ProcessTimedOutException $exception) {
            throw new RuntimeException('PlatformIO Core timed out while preparing the selected platform and framework.', 0, $exception,);
        }
        catch (Throwable $exception) {

            if ($exception instanceof RuntimeException) {
                throw $exception;
            }

            throw new RuntimeException('PlatformIO Core could not prepare or inspect the selected discovery packages.', 0, $exception,);
        }
        finally {
            $this->removeTemporaryDirectory($temporaryDirectory);
        }
    }

    /**
     * Installs the framework package using the constraint declared by
     * the exact installed platform manifest.
     *
     * The package is unpacked inside a Docker-managed volume so that
     * Docker Desktop does not perform thousands of random writes through
     * the Windows/WSL2 bind-mounted filesystem.
     *
     * The completed package is exported to the temporary host directory
     * for the existing PHP verification and discovery workflow.
     *
     * @throws RandomException
     */
    private function installExactFrameworkPackage(string $storageDirectory, string $owner, string $packageName, string $versionConstraint,): void {

        if (str_contains($storageDirectory, ',')) {
            throw new RuntimeException('The temporary PlatformIO path cannot contain commas.',);
        }

        $volumeName = 'omni-pio-framework-' . bin2hex(random_bytes(16));
        $containerName = 'omni-pio-framework-' . bin2hex(random_bytes(12));

        $volumeCreated = false;

        try {
            // Docker may create the volume even if the CLI call later times out.
            // Mark it for cleanup before invoking Docker so that failure path is covered.
            $volumeCreated = true;

            $volumeResult = $this->processRunner->run(
                [
                    $this->dockerBinaryPath,
                    'volume',
                    'create',
                    $volumeName,
                ],
                30,
            );

            if (!$volumeResult->isSuccessful()) {
                throw new RuntimeException('The temporary Docker volume for PlatformIO framework installation could not be created: ' . trim($volumeResult->standardError . "\n" . $volumeResult->standardOutput),);
            }

            if (trim($volumeResult->standardOutput) !== $volumeName) {
                throw new RuntimeException('Docker returned an unexpected temporary PlatformIO volume name.',);
            }

            $command = [
                $this->dockerBinaryPath,
                'run',
                '--rm',
                '--name',
                $containerName,
                '--network',
                'bridge',
                '--cpus',
                (string) $this->cpuLimit,
                '--memory',
                $this->memoryLimit,
                '--pids-limit',
                (string) $this->processLimit,
                '--mount',
                'type=volume,source=' . $volumeName . ',target=/opt/platformio',
                '--env',
                'HOME=/opt/platformio',
                '--env',
                'PLATFORMIO_CORE_DIR=/opt/platformio',
                $this->image,
                'pio',
                'pkg',
                'install',
                '--global',
                '--tool',
                $owner . '/' . $packageName . '@' . $versionConstraint,
                '--storage-dir',
                '/opt/platformio',
                '--skip-dependencies',
            ];

            try {
                $result = $this->processRunner->run($command, $this->installationTimeoutSeconds,);
            }
            catch (Throwable $exception) {
                $this->removeContainer($containerName);

                throw $exception;
            }

            if (!$result->isSuccessful()) {

                $this->removeContainer($containerName);

                $details = trim($result->standardError . "\n" . $result->standardOutput,);

                throw new RuntimeException('PlatformIO Core framework package installation failed: ' . $details,);
            }

            $this->exportFrameworkVolume(
                $volumeName,
                $storageDirectory,
                $packageName,
            );
        } finally {
            if ($volumeCreated) {
                $this->removeTemporaryVolume($volumeName);
            }
        }
    }

    /**
     * Exports the completed Docker-managed PlatformIO storage volume
     * into the temporary host directory.
     *
     * Package installation and unpacking happen inside Docker's native
     * volume storage. The Windows bind mount is used only for the final
     * sequential export.
     * @throws RandomException
     * @throws \JsonException
     */
    private function exportFrameworkVolume(string $volumeName, string $storageDirectory, string $expectedPackageName,): void {

        $containerName = 'omni-pio-export-' . bin2hex(random_bytes(12));
        $archiveName = '.framework-export-' . bin2hex(random_bytes(12)) . '.zip';
        $archivePath = $storageDirectory . DIRECTORY_SEPARATOR . $archiveName;

        $expectedPackageJson = json_encode($expectedPackageName, JSON_THROW_ON_ERROR);

        $pythonScript = <<<PYTHON
        import json
        import os
        import re
        import shutil
        import stat
        import zipfile

        root = "/source"
        expected_name = {$expectedPackageJson}
        matches = []
        entry_limit = 20000
        byte_limit = 2147483648
        path_limit = 512

        def raise_walk_error(error):
            raise error

        for current, directories, files in os.walk(root, topdown=True, followlinks=False, onerror=raise_walk_error):
            directories[:] = [
                directory for directory in directories
                if not os.path.islink(os.path.join(current, directory))
            ]

            for filename in files:
                if filename != "package.json":
                    continue

                path = os.path.join(current, filename)

                if not stat.S_ISREG(os.lstat(path).st_mode):
                    continue

                try:
                    with open(path, "r", encoding="utf-8") as manifest_file:
                        manifest = json.load(manifest_file)
                except (OSError, ValueError):
                    continue

                if isinstance(manifest, dict) and manifest.get("name") == expected_name:
                    matches.append(current)



        if len(matches) != 1:
            raise RuntimeError("The exact installed PlatformIO framework package could not be identified uniquely.")

        package_root = matches[0]
        archive_path = "/tmp/framework-export.zip"
        entry_count = 0
        total_bytes = 0

        with zipfile.ZipFile(archive_path, "w", compression=zipfile.ZIP_DEFLATED, compresslevel=1, allowZip64=True) as archive:
            for current, directories, files in os.walk(package_root, topdown=True, followlinks=False, onerror=raise_walk_error):
                for directory in directories:
                    path = os.path.join(current, directory)
                    if os.path.islink(path):
                        raise RuntimeError("The framework package contains a symbolic link.")

                for filename in files:
                    path = os.path.join(current, filename)
                    metadata = os.lstat(path)

                    if not stat.S_ISREG(metadata.st_mode):
                        raise RuntimeError("The framework package contains an unsupported filesystem entry.")

                    relative_path = os.path.relpath(path, package_root).replace(os.sep, "/")
                    archive_path_name = os.path.basename(package_root) + "/" + relative_path
                    path_segments = archive_path_name.split("/")

                    if (
                        not relative_path
                        or len(archive_path_name) > path_limit
                        or any(
                            not segment
                            or segment in (".", "..")
                            or chr(92) in segment
                            or any(character in segment for character in '<>:"|?*')
                            or segment.endswith((".", " "))
                            or re.match(
                                r"^(?:CON|PRN|AUX|NUL|COM[1-9]|LPT[1-9])(?:\..*)?$",
                                segment,
                                re.IGNORECASE,
                            )
                            for segment in path_segments
                        )
                    ):
                        raise RuntimeError("The framework package contains an unsafe relative path.")

                    entry_count += 1
                    total_bytes += metadata.st_size

                    if entry_count > entry_limit or total_bytes > byte_limit:
                        raise RuntimeError(
                            "The framework package exceeds the export safety limits: "
                            f"files={entry_count}/{entry_limit}, "
                            f"uncompressed_bytes={total_bytes}/{byte_limit}."
                        )

                    archive.write(path, archive_path_name)

        shutil.copyfile(archive_path, "/export/{$archiveName}")
        os.remove(archive_path)
        PYTHON;

        $command = [
            $this->dockerBinaryPath,
            'run',
            '--rm',
            '--name',
            $containerName,
            '--network',
            'none',
            '--mount',
            'type=volume,source=' . $volumeName . ',target=/source,readonly',
            '--mount',
            'type=bind,source=' . $storageDirectory . ',target=/export',
            $this->image,
            'python',
            '-c',
            $pythonScript,
        ];

        try {
            $result = $this->processRunner->run($command, 1800);

            if (!$result->isSuccessful()) {
                $details = trim($result->standardError . "\n" . $result->standardOutput);

                throw new RuntimeException('The installed PlatformIO framework package could not be archived: ' . $details,);
            }

            $this->extractVerifiedFrameworkArchive($archivePath, $storageDirectory);
        }
        catch (Throwable $exception) {
            $this->removeContainer($containerName);

            throw new RuntimeException('The installed PlatformIO framework package could not be exported and verified from temporary Docker storage.', 0, $exception,);
        }
        finally {
            if (is_file($archivePath) && !is_link($archivePath)) {
                @unlink($archivePath);
            }
        }
    }

    private function extractVerifiedFrameworkArchive(string $archivePath, string $storageDirectory,): void
    {
        if (
            !is_file($archivePath)
            || is_link($archivePath)
            || !is_dir($storageDirectory)
            || is_link($storageDirectory)
        ) {
            throw new RuntimeException('The temporary PlatformIO framework archive or extraction directory is unsafe.');
        }

        $archiveSize = filesize($archivePath);

        if ($archiveSize === false || $archiveSize < 22 || $archiveSize > 2147483648) {
            throw new RuntimeException('The temporary PlatformIO framework archive has an invalid size.');
        }

        $archive = new \ZipArchive();
        $opened = $archive->open($archivePath, \ZipArchive::RDONLY);

        if ($opened !== true) {
            throw new RuntimeException('The temporary PlatformIO framework archive is not a valid ZIP archive.');
        }

        try {
            if ($archive->numFiles < 1 || $archive->numFiles > self::MAX_PACKAGE_ENTRIES) {
                throw new RuntimeException('The framework archive contains an invalid number of entries.');
            }

            $seenPaths = [];
            $seenDirectories = [];
            $archiveRoot = null;
            $totalUncompressedBytes = 0;

            for ($index = 0; $index < $archive->numFiles; ++$index) {
                $entry = $archive->statIndex($index);

                if (!is_array($entry) || !is_string($entry['name'] ?? null)) {
                    throw new RuntimeException('The framework archive contains an invalid entry.');
                }

                $name = $entry['name'];

                // The exporter writes files only; directory entries are unnecessary.
                if ($name === '' || str_ends_with($name, '/')) {
                    throw new RuntimeException('The framework archive contains an invalid directory entry.');
                }

                $normalizedName = str_replace('\\', '/', $name);

                if (
                    str_starts_with($normalizedName, '/')
                    || preg_match('/^[A-Za-z]:/', $normalizedName) === 1
                    || preg_match('/[\x00-\x1F]/', $normalizedName) === 1
                ) {
                    throw new RuntimeException('The framework archive contains an unsafe path.');
                }

                $segments = explode('/', $normalizedName);

                if (count($segments) < 2) {
                    throw new RuntimeException('The framework archive entry is outside its package directory.');
                }

                foreach ($segments as $segment) {
                    if (
                        $segment === ''
                        || $segment === '.'
                        || $segment === '..'
                        || preg_match('/[<>:"|?*\\\\]/', $segment) === 1
                        || str_ends_with($segment, '.')
                        || str_ends_with($segment, ' ')
                        || preg_match('/^(?:CON|PRN|AUX|NUL|COM[1-9]|LPT[1-9])(?:\..*)?$/iD', $segment) === 1
                    ) {
                        throw new RuntimeException('The framework archive contains an unsafe path segment.');
                    }
                }

                $root = strtolower($segments[0]);

                if ($archiveRoot === null) {
                    $archiveRoot = $root;
                } elseif ($archiveRoot !== $root) {
                    throw new RuntimeException('The framework archive contains more than one package root.');
                }

                $relativeName = implode('/', $segments);

                if (strlen($relativeName) > self::MAX_RELATIVE_PATH_LENGTH) {
                    throw new RuntimeException('The framework archive contains an excessively long path.');
                }

                $pathKey = strtolower($relativeName);

                if (isset($seenPaths[$pathKey]) || isset($seenDirectories[$pathKey])) {
                    throw new RuntimeException('The framework archive contains duplicate or conflicting paths.');
                }

                $parentSegments = [];

                foreach (array_slice($segments, 0, -1) as $segment) {
                    $parentSegments[] = $segment;
                    $parentKey = strtolower(implode('/', $parentSegments));

                    if (isset($seenPaths[$parentKey])) {
                        throw new RuntimeException('The framework archive contains a file used as a parent directory.');
                    }

                    $seenDirectories[$parentKey] = true;
                }

                $seenPaths[$pathKey] = true;

                $entrySize = $entry['size'] ?? null;

                if (!is_int($entrySize) || $entrySize < 0) {
                    throw new RuntimeException('The framework archive contains an invalid file size.');
                }

                if ($entrySize > 2147483648 - $totalUncompressedBytes) {
                    throw new RuntimeException('The framework archive exceeds the maximum uncompressed size.');
                }

                $totalUncompressedBytes += $entrySize;

                $operatingSystem = 0;
                $externalAttributes = 0;

                if (
                    $archive->getExternalAttributesIndex($index, $operatingSystem, $externalAttributes)
                    && $operatingSystem === \ZipArchive::OPSYS_UNIX
                ) {
                    $fileType = ($externalAttributes >> 16) & 0170000;

                    if (!in_array($fileType, [0, 0100000], true)) {
                        throw new RuntimeException('The framework archive contains a symbolic link or unsupported filesystem entry.');
                    }
                }
            }

            $extractionDirectory = $storageDirectory . DIRECTORY_SEPARATOR . 'framework-package-export';

            if (file_exists($extractionDirectory) || is_link($extractionDirectory)) {
                throw new RuntimeException('The framework package extraction directory already exists or is unsafe.');
            }

            if (!mkdir($extractionDirectory, 0700)) {
                throw new RuntimeException('The framework package extraction directory could not be created.');
            }

            if (!$archive->extractTo($extractionDirectory)) {
                throw new RuntimeException('The verified framework archive could not be extracted.');
            }
        } finally {
            $archive->close();
        }
    }

    /**
     * Removes the isolated Docker volume without masking an earlier
     * installation or export exception.
     */
    private function removeTemporaryVolume(string $volumeName): void
    {
        try {
            $this->processRunner->run(
                [
                    $this->dockerBinaryPath,
                    'volume',
                    'rm',
                    '--force',
                    $volumeName,
                ],
                30,
            );
        } catch (Throwable) {
            // Preserve the original operation result.
            // Docker volume cleanup failures should be visible in monitoring.
        }
    }

    /**
     * Locate the installed framework by its package manifest instead
     * of assuming a PlatformIO package directory name.
     */
    private function findInstalledFrameworkPackage(string $storageDirectory, string $expectedPackageName,): string {

        $realStorageDirectory = realpath($storageDirectory);

        if ($realStorageDirectory === false || !is_dir($realStorageDirectory) || is_link($storageDirectory)) {
            throw new RuntimeException('The temporary PlatformIO package storage is unsafe.',);
        }

        $matches = [];
        $entryCount = 0;

        try {

            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($realStorageDirectory, FilesystemIterator::SKIP_DOTS,), RecursiveIteratorIterator::SELF_FIRST,);

            foreach ($iterator as $entry) {

                ++$entryCount;

                if ($entryCount > self::MAX_PACKAGE_ENTRIES) {
                    throw new RuntimeException('The temporary PlatformIO storage contains too many entries.',);
                }

                if ($entry->isLink()) {
                    throw new RuntimeException('The temporary PlatformIO storage contains a symbolic link.',);
                }

                if (!$entry->isFile() || $entry->getFilename() !== 'package.json') {
                    continue;
                }

                $manifestPath = $entry->getPathname();
                $size = filesize($manifestPath);

                if ($size === false || $size < 2 || $size > self::MAX_MANIFEST_BYTES) {
                    continue;
                }

                $content = file_get_contents($manifestPath);

                if (!is_string($content)) {
                    continue;
                }

                try {
                    $manifest = json_decode($content, true, 64, JSON_THROW_ON_ERROR,);
                }
                catch (Throwable) {
                    continue;
                }

                if (is_array($manifest) && ($manifest['name'] ?? null) === $expectedPackageName) {
                    $matches[] = dirname($manifestPath);
                }
            }
        }
        catch (RuntimeException $exception) {
            throw $exception;
        }
        catch (Throwable $exception) {

            throw new RuntimeException('The installed PlatformIO framework package could not be located safely.', 0, $exception,);
        }

        if (count($matches) !== 1) {
            throw new RuntimeException(sprintf('Expected exactly one installed framework package named "%s"; found %d.', $expectedPackageName, count($matches),),);
        }

        return $matches[0];
    }

    /**
     * Read a bounded JSON manifest from a verified package directory.
     *
     * @return array<string, mixed>
     */
    private function readPackageManifest(string $packageDirectory, string $filename,): array {

        if (!is_dir($packageDirectory) || is_link($packageDirectory)) {
            throw new RuntimeException('The installed PlatformIO package directory is unsafe.',);
        }

        $manifestPath = $packageDirectory . DIRECTORY_SEPARATOR . $filename;

        if (!is_file($manifestPath) || is_link($manifestPath)) {
            throw new RuntimeException(sprintf('The installed PlatformIO package is missing %s.', $filename),);
        }

        $size = filesize($manifestPath);

        if ($size === false || $size < 2 || $size > self::MAX_MANIFEST_BYTES) {
            throw new RuntimeException(sprintf('The installed PlatformIO %s has an invalid size.', $filename),);
        }

        $content = file_get_contents($manifestPath);

        if (!is_string($content)) {
            throw new RuntimeException(sprintf('The installed PlatformIO %s could not be read.', $filename),);
        }

        try {

            $manifest = json_decode($content, true, 64, JSON_THROW_ON_ERROR,);
        }
        catch (Throwable $exception) {
            throw new RuntimeException(sprintf('The installed PlatformIO %s is invalid.', $filename), 0, $exception,);
        }

        if (!is_array($manifest) || array_is_list($manifest)) {
            throw new RuntimeException(sprintf('The installed PlatformIO %s has an invalid structure.', $filename),);
        }

        return $manifest;
    }

    /**
     * @throws RandomException|Throwable
     */
    private function installExactPlatform(string $storageDirectory, string $version, ?callable $onStage = null,): void {

        if (str_contains($storageDirectory, ',')) {
            throw new RuntimeException('The temporary PlatformIO path cannot contain commas.',);
        }

        $containerName = 'omni-pio-catalog-' . bin2hex(random_bytes(12));

        $command = [
            $this->dockerBinaryPath,
            'run',
            '--rm',
            '--name',
            $containerName,
            '--network',
            'bridge',
            '--cpus',
            (string) $this->cpuLimit,
            '--memory',
            $this->memoryLimit,
            '--pids-limit',
            (string) $this->processLimit,
            '--mount',
            'type=bind,source=' . $storageDirectory . ',target=/opt/platformio',
            '--env',
            'HOME=/opt/platformio',
            '--env',
            'PLATFORMIO_CORE_DIR=/opt/platformio',
            $this->image,
            'pio',
            'pkg',
            'install',
            '--global',
            '--platform',
            'platformio/espressif32@' . $version,
            '--storage-dir',
            '/opt/platformio',
            '--skip-dependencies',
        ];

        if ($onStage !== null) {
            $onStage('downloading');
        }

        try {
            $result = $this->processRunner->run($command, $this->installationTimeoutSeconds,);
        }
        catch (Throwable $exception) {

            $this->removeContainer($containerName);

            throw $exception;
        }

        if (!$result->isSuccessful()) {

            $this->removeContainer($containerName);

            $details = trim($result->standardError . "\n" . $result->standardOutput,);

            throw new RuntimeException('PlatformIO Core package installation failed: ' . $details,);
        }
    }

    private function assertVerifiedPlatform(string $platformDirectory, string $expectedVersion,): void {

        if (!is_dir($platformDirectory) || is_link($platformDirectory)) {
            throw new RuntimeException('PlatformIO did not install the requested platform package.',);
        }

        $realPlatformDirectory = realpath($platformDirectory);

        if ($realPlatformDirectory === false) {
            throw new RuntimeException('The installed PlatformIO platform path is invalid.',);
        }

        $manifestPath = $realPlatformDirectory . DIRECTORY_SEPARATOR . 'platform.json';

        if (!is_file($manifestPath) || is_link($manifestPath)) {
            throw new RuntimeException('The installed PlatformIO platform manifest is missing or unsafe.',);
        }

        $manifestSize = filesize($manifestPath);

        if ($manifestSize === false || $manifestSize < 2 || $manifestSize > self::MAX_MANIFEST_BYTES) {
            throw new RuntimeException('The installed PlatformIO platform manifest has an invalid size.',);
        }

        $manifestContent = file_get_contents($manifestPath);

        if (!is_string($manifestContent)) {
            throw new RuntimeException('The installed PlatformIO platform manifest could not be read.',);
        }

        try {
            $manifest = json_decode($manifestContent, true, 64, JSON_THROW_ON_ERROR,);
        }
        catch (Throwable $exception) {

            throw new RuntimeException('The installed PlatformIO platform manifest is invalid.', 0, $exception,);
        }

        if (!is_array($manifest) || ($manifest['name'] ?? null) !== 'espressif32' || ($manifest['version'] ?? null) !== $expectedVersion) {
            throw new RuntimeException('The installed PlatformIO platform does not match the exact requested version.',);
        }
    }

    private function assertSafeTemporaryDirectory(string $directory): void
    {
        if (is_link($directory)) {
            throw new RuntimeException('The temporary PlatformIO storage path is unsafe.',);
        }

        $realDirectory = realpath($directory);

        if ($realDirectory === false || !is_dir($realDirectory) || !is_writable($realDirectory)) {
            throw new RuntimeException('The temporary PlatformIO storage directory is unavailable.',);
        }
    }

    private function removeContainer(string $containerName): void
    {
        try {
            $this->processRunner->run([$this->dockerBinaryPath, 'rm', '--force', $containerName,], 15,);
        }
        catch (Throwable) {
            // Preserve the original installation failure.
            // Docker's --rm option also removes normally terminated containers.
        }
    }

    private function removeTemporaryDirectory(string $directory): void
    {
        if (!is_dir($directory) || is_link($directory)) {
            return;
        }

        try {

            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS,), RecursiveIteratorIterator::CHILD_FIRST,);

            foreach ($iterator as $entry) {

                $path = $entry->getPathname();

                if ($entry->isLink() || $entry->isFile()) {
                    @unlink($path);
                }
                elseif ($entry->isDir()) {
                    @rmdir($path);
                }
            }

            @rmdir($directory);
        }
        catch (Throwable) {
            // Do not hide the original operation result.
            // Failed cleanup should be visible in application monitoring.
        }
    }

    private function assertSafePlatformPackageTree(string $platformDirectory,): void {

        $realPlatformDirectory = realpath($platformDirectory);

        if ($realPlatformDirectory === false || !is_dir($realPlatformDirectory) || is_link($platformDirectory)) {
            throw new RuntimeException('The installed PlatformIO package directory is unsafe.',);
        }

        $prefix = rtrim($realPlatformDirectory, DIRECTORY_SEPARATOR,) . DIRECTORY_SEPARATOR;

        $entryCount = 0;

        try {

            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($realPlatformDirectory, FilesystemIterator::SKIP_DOTS,), RecursiveIteratorIterator::SELF_FIRST,);

            foreach ($iterator as $entry) {

                ++$entryCount;

                if ($entryCount > self::MAX_PACKAGE_ENTRIES) {
                    throw new RuntimeException('The installed PlatformIO package contains too many entries.',);
                }

                $path = $entry->getPathname();

                if ($entry->isLink()) {
                    throw new RuntimeException('The installed PlatformIO package contains a symbolic link.',);
                }

                $realPath = realpath($path);

                if ($realPath === false || !$this->isPathInsideRoot($realPath, $prefix)) {
                    throw new RuntimeException('The installed PlatformIO package contains an unsafe path.',);
                }

                $relativePath = substr($realPath, strlen($prefix),);

                // Windows realpath() uses backslashes. Normalize before
                // applying the portable relative-path validation.
                $relativePath = str_replace('\\', '/', $relativePath);

                if ($relativePath === '' || strlen($relativePath) > self::MAX_RELATIVE_PATH_LENGTH || str_contains($relativePath, "\0")) {
                    throw new RuntimeException('The installed PlatformIO package contains an invalid path.',);
                }

                if (!$entry->isDir() && !$entry->isFile()) {
                    throw new RuntimeException('The installed PlatformIO package contains an unsupported filesystem entry.',);
                }
            }
        }
        catch (RuntimeException $exception) {
            throw $exception;
        }
        catch (Throwable $exception) {
            throw new RuntimeException('The installed PlatformIO package could not be safely inspected.', 0, $exception,);
        }
    }

    private function isPathInsideRoot(string $path, string $rootPrefix,): bool {

        if (DIRECTORY_SEPARATOR === '\\') {
            return strncasecmp($path, $rootPrefix, strlen($rootPrefix),) === 0;
        }

        return str_starts_with($path, $rootPrefix);
    }
}
