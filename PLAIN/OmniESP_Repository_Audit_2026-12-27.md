# OmniESP Repository Audit

**Audit date:** 2026-12-27  
**Archive inspected:** `OmniESP.zip` uploaded 2026-12-27  
**Archive size:** 7,936,144 bytes  
**Archive entries:** 1,645  
**Instructions:** Uploaded `../AGENTS_1.md` (26,404 bytes); the copy inside `OmniESP.zip` has the same SHA-256 checksum.  
**Scope:** Read-only inspection of the supplied archive and comparison with the latest project instructions and available development history. No project files were modified and no tests were executed.

## 1. Audit limitations

This archive contains the application source, configuration, templates, migrations, assets, and tests. It does not contain `composer.json`, `vendor/`, or `.git/`. Therefore:

- PHPUnit, Symfony console commands, Composer dependency validation, and runtime checks cannot be executed from this archive alone.
- Git branch, commit, and working-tree state cannot be established from the ZIP.
- The archive may not represent the user's current local working tree if changes were made after it was created.
- Status labels below distinguish code found in the archive from test results previously reported by the user.

The archive contains 15 application modules, 139 PHPUnit test files, and 24 Doctrine migration files.

## 2. Executive summary

The archive shows that OmniESP has a substantial working foundation. Project/device management, the custom ZIP library workflow, ESP32 master firmware generation, Docker-based PlatformIO compilation, generation/build job processing, build monitoring, artifact downloads, firmware soft deletion, and Free-tier resource limits are present in source.

The largest confirmed gaps are:

1. The Firmware Build Configuration UI is not implemented. The ESP32 generator still hardcodes PlatformIO settings and contains a comment explicitly calling the partition CSV a temporary fixture until UI configuration exists.
2. OTA and USB/Serial deployment transports are placeholders that return “not configured”; real deployment is not implemented.
3. Multi-device firmware roles (`MEDIA_BOX`, `AUDIO_RECEIVER`, `SD_SERVER`) are not modeled as explicit project/device roles, and separate Receiver and SD Server generators are absent.
4. MediaBox embedded web and TFT interfaces are not present in the firmware generator.
5. External PlatformIO dependency management and permanent custom-library deletion are absent.
6. One controller-rendered deployment page is still a standalone HTML document and does not extend the shared Twig layout.

Some items previously described as future work are already implemented in this newer archive: the two-stage firmware workflow, build monitor endpoints/UI, artifact downloads, firmware soft deletion, and the Free limits.

## 3. Module inventory

The archive contains these modules:

- Admin
- Build
- Deployment
- Device
- FeatureCatalog
- Firmware
- Hardware
- Library
- Monitoring
- PlatformCatalog
- Project
- ProjectConfiguration
- ProjectType
- Security
- User

The actual hardware module is correctly named `Hardware`.

## 4. Implemented functionality found in source

### 4.1 Project and device management — implemented

Evidence:

- `src/Modules/Project/Application/Service/ProjectCreationService.php`
- `src/Modules/Device/Application/Service/DeviceManagementService.php`
- `src/Modules/Project/Domain/Entity/Project.php`
- `src/Modules/Device/Domain/Entity/Device.php`

The Free limits are enforced in the application services:

- Maximum 2 projects per user. Project creation locks the owner before counting and creating.
- Maximum 3 devices per project. Device creation locks the project before counting and creating.

### 4.2 Firmware-version quota — implemented

Evidence:

- `src/Modules/Firmware/Presentation/Controller/ProjectFirmwareController.php`
- `src/Modules/Firmware/Domain/Repository/FirmwareRepositoryInterface.php`
- `src/Modules/Firmware/Infrastructure/Persistence/Doctrine/Repository/DoctrineFirmwareRepository.php`

Firmware creation checks the active count for the selected project/device and rejects a third active firmware version. The device is locked in the transaction before the count/create operation.

### 4.3 Custom ZIP library management — implemented

Evidence:

- `src/Modules/Library/Presentation/Controller/LibraryWorkspaceController.php`
- `src/Modules/Library/Application/Service/UserLibraryArchiveUploadService.php`
- `src/Modules/Library/Application/Service/UserLibraryManagementService.php`
- `src/Modules/Library/Application/Service/UserLibraryVersionManagementService.php`
- `src/Modules/Library/Application/Service/ProjectLibrarySelectionService.php`
- `src/Modules/Library/Infrastructure/Archive/SecureZipLibraryArchiveProcessor.php` (or the corresponding archive processor path in this source tree)

Found capabilities include library creation, rename, description, archive/restore, ZIP upload, version registration, validation retry, and project selection/removal of an exact uploaded version. The secure archive-processing and snapshot protections remain part of the implementation.

The controller exposes archive, restore, upload-version, and retry-validation routes. No permanent library deletion route/service was found.

### 4.4 ESP32 master firmware generation — implemented

Evidence:

- `src/Modules/Firmware/Infrastructure/Generation/Generator/Esp32ArduinoSourceGenerator.php`
- `src/Modules/Firmware/Infrastructure/Generation/Generator/Esp32FeatureRuntimeSourceGenerator.php`
- `src/Modules/Firmware/Infrastructure/Generation/Generator/Esp32AudioFeatureRuntimeSourceGenerator.php`
- `src/Modules/Firmware/Infrastructure/Generation/Generator/Esp32AudioFeatureControllerSourceGenerator.php`
- `src/Modules/Firmware/Infrastructure/Generation/Generator/Esp32AudioOutputSourceGenerator.php`
- `src/Modules/Firmware/Infrastructure/Generation/Generator/InternetRadioFeatureSourceGenerator.php`
- `src/Modules/Firmware/Infrastructure/Generation/Generator/Mp3PlayerFeatureSourceGenerator.php`

The generator supports the ESP32 Arduino/PlatformIO target and the `INTERNET_RADIO` and `MP3_PLAYER` features. It generates the master-side audio runtime/controller and UART transport resources and validates the selected custom audio library from the immutable snapshot.

The default PlatformIO platform in the generator is `espressif32@7.1.2`, matching the latest `../AGENTS_1.md` and the successful manual build previously reported by the user.

### 4.5 Firmware source-generation workflow — implemented

Evidence:

- `src/Modules/Firmware/Presentation/Controller/ProjectFirmwareController.php`
- `src/Modules/Firmware/Application/Service/FirmwareGenerationSubmissionService.php`
- `src/Modules/Firmware/Application/Service/FirmwareGenerationService.php`
- `src/Modules/Firmware/Application/Service/FirmwareGenerationRecoveryService.php`
- `src/Modules/Firmware/Domain/Entity/Firmware.php`

Creating a firmware draft is separate from queueing source generation. The `build` POST endpoint queues source generation for a draft/invalid firmware; once source generation has completed and the firmware is `GENERATED`, the same workflow submits a separate BuildJob for compilation. The saved build environment is reused for the compilation step.

Generation status has a project-authorized endpoint. The implementation includes generation snapshots, attempt identifiers, heartbeats/leases, and recovery services.

### 4.6 Docker-based PlatformIO build — implemented in source

Evidence:

- `src/Modules/Build/Infrastructure/Compiler/PlatformIoCompiler.php`
- `src/Modules/Build/Infrastructure/Workspace/FilesystemBuildWorkspace.php`
- `src/Modules/Build/Application/Service/BuildJobProcessor.php`
- `src/Modules/Build/Application/Service/BuildJobSubmissionService.php`

The compiler invokes Docker using an argument array, isolated workspace/cache bind mounts, CPU/memory/PID limits, a per-job container name, and a build timeout. It discovers build artifacts and reports progress stages. The BuildJob processor validates artifact paths/extensions and requires a firmware `.bin` before marking the build successful.

The user previously confirmed a successful manual Docker/PlatformIO build with `espressif32@7.1.2`, producing `firmware.bin`. That historical confirmation is not a new test execution during this audit.

### 4.7 Build monitor and downloads — implemented in source

Evidence:

- `src/Modules/Build/Presentation/Controller/BuildMonitorController.php`
- `assets/controllers/modules/build/build-monitor.js`
- `templates/base.html.twig`
- `src/Modules/Firmware/Presentation/Controller/ProjectFirmwareController.php`
- `templates/firmware/project_index.html.twig`

The build monitor exposes authenticated-user job summaries and per-job details. It filters jobs by the submitting user. The base layout includes a persistent build-monitor panel. The JavaScript displays approximate progress capped below 100%, current stages, and detailed output during the page session.

Firmware pages include successful `.bin` download and ZIP download routes. The ZIP includes available approved build outputs such as `firmware.bin`, `.elf`, `.map`, `partitions.bin`, and `bootloader.bin`.

### 4.8 Firmware soft deletion — implemented

Evidence:

- `src/Modules/Firmware/Application/Service/FirmwareDeletionService.php`
- `src/Modules/Firmware/Domain/Entity/Firmware.php`
- `src/Modules/Firmware/Presentation/Controller/ProjectFirmwareController.php`

Deletion marks the firmware record deleted while retaining its database history. It blocks deletion during active source generation, active build, or active deployment. It removes generated source and associated build artifact files through storage services. The controller requires CSRF validation and project edit authorization.

### 4.9 Deployment job framework — implemented; physical transports unavailable

Evidence:

- `src/Modules/Deployment/Application/Service/DeploymentJobProcessor.php`
- `src/Modules/Deployment/Application/Service/DeploymentSubmissionService.php`
- `src/Modules/Deployment/Application/Service/DeploymentRecoveryService.php`
- `src/Modules/Deployment/Infrastructure/Executor/OtaDeploymentExecutor.php`
- `src/Modules/Deployment/Infrastructure/Executor/UsbSerialDeploymentExecutor.php`
- `src/Modules/Deployment/Infrastructure/Transport/UnavailableOtaDeploymentTransport.php`
- `src/Modules/Deployment/Infrastructure/Transport/UnavailableUsbSerialDeploymentTransport.php`

The job, executor, queue, heartbeat, and recovery framework exists. However, the registered unavailable transports return failure messages stating OTA is not configured and USB Serial is not configured. Therefore actual OTA upload and USB flashing are not complete.

### 4.10 Twig layout work — mostly correct, one confirmed page issue

All five project workspace pages extend `base.html.twig`:

- `templates/project_workspace/index.html.twig`
- `templates/project_workspace/new.html.twig`
- `templates/project_workspace/show.html.twig`
- `templates/project_workspace/feature_parameters.html.twig`
- `templates/project_workspace/feature_devices.html.twig`

The EasyAdmin page templates inspected extend `@EasyAdmin/page/content.html.twig`.

**Confirmed exception:** `templates/deployment/project_firmware.html.twig` is a controller-rendered page but is a standalone `<!DOCTYPE html>` document. It does not extend `base.html.twig`. This conflicts with the latest AGENTS.md requirement for regular application pages. It should be corrected in a dedicated UI cleanup step.

Other templates without `extends` include email bodies and action/partial templates; those are not automatically layout defects and should be assessed by how they are rendered.

## 5. Confirmed incomplete functionality

### 5.1 Firmware Build Configuration UI — not implemented

Evidence:

- `src/Modules/Firmware/Infrastructure/Generation/Generator/Esp32ArduinoSourceGenerator.php`
- `templates/firmware/project_index.html.twig`

The generator currently hardcodes:

- `platform = espressif32@7.1.2`
- board from `resolveBoard()`
- flash mode `dio`
- flash frequency `40000000L`
- flash size `16MB`
- maximum size `16777216`
- partition file `media_box_16MB.csv`
- monitor speed `115200`
- a fixed set of build flags

It also yields a hardcoded `media_box_16MB.csv`. The source contains the explicit comment:

`TEMPORARY test fixture until partition configuration is implemented in the UI.`

No partition editor, CSV upload form, partition parser/model/validator, or structured build-configuration form was found. No partition-specific test files were found.

Required future work: platform/board/framework-aware settings, flash controls, monitor speed, platform default/Huge Application/custom CSV/visual editor choices, shared server-side CSV parsing/validation, deterministic CSV generation, constrained advanced flags, and persistence in the immutable generation snapshot.

### 5.2 External PlatformIO dependencies — not implemented

No Registry/Git/archive dependency-management workflow or dependency-resolution job/action was found in the inspected source. Existing feature dependencies are feature compatibility relationships, not PlatformIO library dependency declarations.

Required future work includes Registry version selection, Git refs, supported archive URL sources, automatic requirements from features/hardware, conflict detection, reproducible resolved dependency snapshots, `lib_deps` generation, and a distinct dependency-download/resolution action.

Do not change the existing uploaded custom-library path into Registry dependencies.

### 5.3 Permanent user library deletion — not implemented

The Library controller has archive and restore routes but no permanent delete route. The management service has archive/restore methods but no permanent delete method. This matches the explicit planned item in `../AGENTS_1.md`.

### 5.4 Explicit multi-device roles and separate firmware targets — not implemented

The source search found no explicit `MEDIA_BOX`, `AUDIO_RECEIVER`, or `SD_SERVER` role model/property in Project, Device, ProjectConfiguration, or Firmware. There is one ESP32 Arduino source generator, not separate role-specific Receiver and SD Server generators.

Existing `SD_SERVER_IP` and `SD_SERVER_PORT` feature parameters configure the MediaBox's MP3 network client; they do not implement an SD Server firmware target.

Required future work: role-aware configuration and validation, independent snapshots/manifests/build jobs per role, Receiver firmware (UART PCM input and Bluetooth A2DP), and SD Server firmware (SD mount/list/HTTP MP3 streaming).

### 5.5 MediaBox embedded web and TFT UI — not implemented in the inspected firmware generator

The current generated `main.cpp` initializes Serial, optional audio transport, and the audio controller, then runs the controller and delay in `loop()`. No generated TFT desktop, browser UI, weather/clock screens, station management web API/UI, button navigation, or touch UI was found in the firmware generation sources.

### 5.6 Real deployment transports — not implemented

The OTA and USB Serial transport implementations are explicitly unavailable placeholders. Job orchestration is present, but actual device transfer is not.

## 6. Test inventory and previously reported results

The archive contains **139 PHPUnit test files**. Counts by module:

| Test directory | Test files |
|---|---:|
| Build | 10 |
| Deployment | 20 |
| Device | 6 |
| FeatureCatalog | 1 |
| Firmware | 27 |
| Hardware | 9 |
| Library | 6 |
| Monitoring | 11 |
| PlatformCatalog | 3 |
| Project | 25 |
| ProjectConfiguration | 12 |
| ProjectType | 1 |
| Security | 1 |
| User | 7 |
| **Total** | **139** |

Previously reported by the user in earlier conversations (not rerun during this audit):

- Hardware: 66 tests, 179 assertions, passed.
- Library: 22 tests, 160 assertions, 3 skipped.
- PlatformCatalog: 23 tests, 63 assertions, passed.
- Build: 60 tests, 153 assertions, 1 skipped.
- PlatformIoCompiler focused tests: 9 tests, 13 assertions, passed.
- Esp32GeneratedAudioApiCompatibilityTest: 4 tests, 33 assertions, passed.
- Full Firmware suite: user explicitly confirmed passed; exact final count was not available in the conversation history.
- Focused firmware generator content/router/Internet Radio integration tests: user confirmed passed.

A complete `php bin/phpunit` run for the current archive has not been confirmed. The ZIP does not include Composer metadata or vendor dependencies, so tests were not run as part of this archive-only audit.

## 7. Migrations and operational configuration

The archive contains 24 migration files, latest:

- `Version20261226100000.php`
- `Version20261226130000.php`

The archive contains `config/services.yaml` and `config/services_test.yaml`. It does not include `.git/`, so repository status cannot be established. The Messenger worker and Windows Task Scheduler setup are documented in AGENTS.md; actual scheduler configuration on the user's machine was not inspected.

The stale deployment recovery command exists. Automatic scheduling remains intentionally deferred until the installation/operations phase, as previously decided. That later documentation should cover Windows Task Scheduler and Linux cron/system scheduling.

## 8. AGENTS.md consistency findings

The current AGENTS.md is broadly aligned with the architecture found in source. Important clarifications from the audit:

- Build configuration UI and partition editor remain outstanding, confirmed by the generator's temporary hardcoded CSV comment.
- The two-step draft → source generation → separate BuildJob compilation workflow is already present in source.
- Build monitor and artifact downloads are already present in source.
- Project/device/firmware Free limits are already enforced in source.
- Firmware soft deletion is already implemented, including active generation/build/deployment guards.
- Permanent library deletion and external dependency management remain planned.
- Multi-device roles, Receiver/SD Server generators, and MediaBox web/TFT UI remain planned.
- Actual OTA and USB Serial transport execution remains unavailable.
- The deployment page template is a concrete Twig layout exception to fix.

## 9. Recommended next implementation order

1. Correct `templates/deployment/project_firmware.html.twig` to use the shared application layout and blocks, after inspecting its controller data and styling.
2. Implement the structured Firmware Build Configuration domain/persistence and UI, beginning with exact platform/board settings and the partition model/parser/validator/editor/upload path.
3. Integrate the validated build settings and generated partition CSV into the immutable firmware snapshot, manifest, and generated project.
4. Add board/platform/framework-filtered advanced build flags with constrained validation.
5. Complete end-to-end generation/build monitoring and test it on the current local working tree.
6. Implement real OTA and USB Serial transports.
7. Implement explicit multi-device roles and separate Audio Receiver / SD Server firmware targets.
8. Implement MediaBox embedded web and TFT interfaces.
9. Implement external dependency resolution and permanent library deletion.
10. Run the full regression suite and installation/operations checks at phase boundaries.

## 10. Progress

- [x] Inspected the latest `OmniESP.zip` archive structure and source tree.
- [x] Compared the archive's AGENTS.md with the separately uploaded AGENTS.md; SHA-256 checksums match.
- [x] Inventoried modules, tests, and migrations.
- [x] Inspected firmware generation, Docker compilation, build monitor, deletion, quotas, library routes, deployment transports, and Twig layout inheritance.
- [ ] Execute tests and runtime commands against the actual local working tree (not possible from this ZIP alone).
- [ ] Implement outstanding features in separate approved phases.
