# OmniESP Project Instructions

## 1. General Development Rules

- This is an existing Symfony project. Preserve its architecture.
- Never invent modules, classes, methods, services, routes, or file paths.
- Inspect the existing implementation before proposing changes.
- Verify exact namespaces, dependencies, and method signatures.
- Do not introduce duplicate implementations.
- Do not rename modules or reorganize directories without explicit approval.
- Provide complete, ready-to-paste file or method replacements when appropriate.
- Always identify the exact file path and explain where a replacement belongs.
- Avoid regenerating files that do not need changes.

## 2. Project Architecture

The project uses Symfony 7.4, PHP 8.2, Doctrine ORM 3, Twig, EasyAdmin, and Symfony Messenger.

The implemented modules are:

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

Use the actual module name `Hardware`, never `HardwareCatalog`.

Do not introduce separate Display, Navigation, or Communication modules without an approved architectural decision.

## 3. Symfony and Twig Rules

- Controllers must follow existing module conventions.
- Admin controllers must use the existing `#[AdminRoute]` conventions.
- Every controller-rendered Twig page must extend the layout for its application context.
- Regular application pages extend `base.html.twig`.
- Pages rendered within EasyAdmin extend `@EasyAdmin/page/content.html.twig` and use EasyAdmin's shared layout blocks.
- Do not extend both layout parents in the same template.
- Controllers themselves do not extend Twig templates.
- Preserve translations and the configured English, French, and Arabic locales.
- Follow existing security, validation, and authorization conventions.

## 4. Firmware Generation

Preserve the existing separation between Firmware generation and Build compilation.

The default ESP32 Arduino PlatformIO platform version is:

```ini
platform = espressif32@7.1.2
```

Keep `espressif32@7.1.2` as the default. The firmware UI must allow users to
select another supported PlatformIO platform version when needed. Preserve the
user's selected version through firmware generation and the subsequent build;
do not silently replace it with the default.

Preserve the existing firmware snapshot, artifact storage, generation attempt, and locking mechanisms.

Do not assume that firmware generation and compilation are the same operation.

### Firmware Build Configuration UI

- Present the settings in a dedicated Firmware Build Configuration card, following the approved ESP32 UI reference.
- Keep finite settings as clear grouped controls: platform version, flash size, flash mode, flash frequency, and serial monitor speed. Filter choices according to the selected platform, framework, and board.
- Use `espressif32@7.1.2` as the default platform version while allowing the user to select another supported version. Preserve the user's selection in generated firmware and its subsequent build.
- Provide partition choices for the platform default, Huge Application, uploading a custom CSV, and designing a partition table in the visual editor.
- Parse uploaded CSV files into the same partition model used by the visual editor. Validate and normalize both paths on the server, then generate a safe CSV artifact and reference that exact file from `platformio.ini`.
- The visual partition editor must support adding, editing, removing, and reordering rows; dependent type/subtype choices; automatic or manual offsets; understandable size units; calculated addresses; and clear validation feedback.
- Keep advanced build flags visually secondary or collapsed. Provide a searchable, categorized multi-select with descriptions and autocomplete, filtered to relevant flags for the selected target. Permit individual custom supported flags, such as `-DNAME=VALUE`, only through constrained validation.
- Do not provide an unrestricted raw `platformio.ini` editor or accept arbitrary INI text.
- Persist the validated effective settings and normalized partition definition in the immutable firmware-generation snapshot. Ensure the generated configuration and CSV are included in stored firmware artifacts so a later build uses those exact captured inputs.

### Firmware Action and Worker Progress

Use this explicit two-step firmware workflow:

- Creating a firmware draft only persists a `DRAFT`. It must not queue generation or compilation. After creation, show a Build environment control and a `Queue firmware build` action.
- When the user submits `Queue firmware build`, persist the chosen build environment and the complete generation configuration and project/device/selected-library snapshot, including its checksum, then dispatch source generation to Messenger. Show an accessible indeterminate request indicator while the request is submitted and an indeterminate worker indicator with truthful stage messages while the worker runs. Do not fabricate a percentage.
- After source generation succeeds, show `GENERATED` and expose a `Generate firmware` action. That action queues a distinct BuildJob for PlatformIO compilation using the build environment saved at the first step. Show the queue submission indicator, persisted BuildJob identifier, and `QUEUED` state. Keep source generation separate from compilation in services and worker stages.
- Show worker errors as safe, actionable messages. Keep internal exception details in protected logs.

Preserve generation attempt identifiers, worker locks and leases, heartbeats,
immutable snapshots, artifact checksums, failure cleanup, and stale-worker
recovery. Ensure only the current attempt can publish status, messages, or
artifacts. Status endpoints must verify project edit access and firmware
ownership and must not expose another project's firmware or worker details.

Keep progress accessible to assistive technology with named progress regions,
status announcements, and readable success/error messages. Support a usable
non-JavaScript form result where practical. Add controller, worker, persistence,
authorization, and UI regression tests for draft state, queued generation,
worker progress, terminal success/failure, and build queue submission together.

### Build Monitor, History, Downloads, and Free Limits

- Treat source generation and PlatformIO compilation as distinct stages and
  report their statuses independently. A firmware version is `Generated` only
  after a successful BuildJob has validated and stored its firmware `.bin`.
- During compilation, show a clearly approximate percentage with the current
  stage and live output. Keep the estimate below 100% until the validated `.bin`
  has been stored. Never present an estimate as compiler-reported precision.
- Show a persistent indicator beside the signed-in user's profile across
  authenticated pages for BuildJobs that user submitted. Its compact status
  panel may be closed and reopened without cancelling a job. Detailed monitor
  output is page-session-only, collapses after success, and is not restored
  after navigating away or refreshing.
- Per firmware version, offer the latest successful build's `firmware.bin` and
  a ZIP containing the requested files when PlatformIO produced them:
  `firmware.bin`, `firmware.elf`, `firmware.map`, `partitions.bin`, and
  `bootloader.bin`. Show the build environment and completion time, and retain
  the existing `.bin` validation before success.
- Firmware-version deletion is a soft delete: preserve database records and
  build/deployment history, mark the version as deleted, and remove its
  generated source and compiled artifact files with path-safe storage APIs.
  Block deletion while source generation or a related build/deployment is
  active. Ask for confirmation and offer `.bin` download, ZIP download, cancel,
  or delete anyway. Deleted versions do not count toward the Free quota.
- Enforce Free limits on the server: 2 projects per user, 3 devices per project,
  and 2 active firmware versions per device in each project. Enforce limits
  under database locking/transactions so concurrent requests cannot exceed
  them. Other plan tiers and limits remain future work.
- Present firmware and deployment navigation actions as buttons.

## 5. Custom Libraries

The user-uploaded custom library system is essential.

- Never replace selected custom libraries with PlatformIO registry dependencies.
- Never silently select the latest library version.
- Respect the exact version selected by the project.
- Preserve archive security validation.
- Preserve snapshot checksums, file validation, and storage isolation.
- Preserve collision detection during firmware generation.
- Never bypass library snapshot validation.
- Integrate ESP32-audioI2S through the selected custom-library mechanism.
### Planned User Library Deletion

The library workspace currently supports archiving and restoring a library, but no permanent user-initiated library deletion route was found. Treat permanent deletion as planned functionality:

- Provide an explicit, authorized, CSRF-protected delete action distinct from archive/restore.
- Define safe behavior when the library or one of its versions is selected by projects or referenced by firmware snapshots/builds. Block deletion with a clear explanation or require an explicit safe detach flow; never remove files needed by an existing project selection, immutable snapshot, or build.
- Remove associated database records and version storage transactionally or with recoverable cleanup, preserving filesystem isolation and avoiding orphaned or prematurely deleted files.
- Add related controller, service, repository, authorization, filesystem-cleanup, and regression tests together in the implementation phase.

### Planned Project Dependency Options

The project currently supports uploaded custom libraries selected by exact validated version. Registry, Git, direct archive URL, and automatic PlatformIO dependency resolution are not implemented yet. Treat the following as planned work, not as existing functionality:

- Show one project dependency list with the dependency source clearly labeled: automatic from a feature, automatic from hardware, user-managed Registry, user-managed Git, direct archive URL, or uploaded local library.
- Resolve automatic dependencies from selected features and required hardware, and show which feature or hardware selection requires each dependency. Inspect existing FeatureCatalog provider metadata and Hardware/ProjectConfiguration models before deciding where declarations belong. Do not treat feature-to-feature compatibility relationships as PlatformIO library dependencies.
- Allow users to search the PlatformIO Registry, inspect available versions, and add a deliberately selected version or supported version constraint. Do not silently choose the latest version.
- Allow users to enter a supported PlatformIO Registry identifier or Git URL as a manual dependency. Support branches, tags, and commits where PlatformIO supports them, and preserve the exact selected reference.
- Allow direct archive URLs only where the selected PlatformIO dependency format supports them. Validate the URL and supported scheme, handle redirects and download limits safely, and capture a content checksum so the resolved archive can be verified for reproducible builds.
- Keep uploaded local libraries on the existing secure upload, validation, exact-version selection, snapshot, and source-copy path. Do not replace them with Registry dependencies.
- Support user-managed dependencies separately from automatic requirements. Show why automatic dependencies are present and prevent users from accidentally removing a required dependency without resolving the feature or hardware requirement.
- Validate version constraints and source references server-side. Detect duplicate identities, incompatible constraints, conflicting versions of the same library, and generated-source path collisions before firmware generation.
- Preserve each dependency's source, identity, exact resolved version or Git reference, and integrity data in project configuration and the immutable firmware-generation snapshot. Regeneration must use that captured dependency configuration rather than re-resolving a moving branch, tag, constraint, or latest version.
- Keep two integration mechanisms distinct. For supported PlatformIO Registry, Git, and direct archive URL dependencies, generate deterministic `lib_deps` declarations in `platformio.ini`. These declarations ask PlatformIO to resolve and download dependencies during the build; they do not mean OmniESP included those source files in the generated firmware artifact.
- Preserve uploaded local libraries through their existing secure upload and validation flow: the archive is extracted into isolated library storage during upload, then the selected version is snapshot-validated and its source files are copied into the generated project during firmware generation. Persist those copied files in the generated firmware artifact. Do not silently convert uploaded libraries into external `lib_deps` entries.
- When a dependency must be packaged directly by OmniESP, implement that as a separate generation-time download/extract path instead of treating a `lib_deps` declaration as included source. Validate the source and supported URL scheme, enforce redirect, size, file-count, and timeout limits, verify a captured checksum, extract in isolated storage with the existing archive path protections, and include the validated source files in the generated firmware artifact and immutable snapshot. Do not fetch the same dependency again during regeneration when the snapshot already identifies its captured content.
- Verify that the Build module runs PlatformIO against the generated `platformio.ini`, and that its build container has the required network access and persistent PlatformIO cache for external dependency resolution. Keep PlatformIO-downloaded files and temporary workspace lifecycle separate from persisted generated firmware artifacts; document exactly what OmniESP retains.
- Add a distinct **Download dependencies** action to the generated-project workflow. It must use a controlled PlatformIO build environment and the captured generated project configuration to resolve and install external dependencies without compiling firmware. Inspect the supported PlatformIO CLI operation and its actual resolution behavior before implementation; do not assume the compile command can safely serve as a dependency-only action.
- Report dependency resolution separately from firmware generation and compilation. Users must be able to distinguish: project generated successfully, dependencies resolved successfully (or resolution failed with actionable missing/incompatible dependency details), and firmware compiled successfully. Persist or expose these states through the existing Build/Firmware architecture without conflating them.
- Associate dependency-resolution results with the exact firmware generation snapshot and dependency configuration. Re-run resolution when that input changes; do not report an earlier successful result as current for a different snapshot. Use an isolated workspace and preserve the generated firmware artifacts.
- Reuse the controlled build environment, network policy, and persistent PlatformIO cache where appropriate. Ensure dependency resolution and compilation have clear separate job outcomes, failure messages, retry behavior, and cleanup; dependency resolution must not be presented as a successful firmware build.
- For reproducible builds, capture resolved Registry versions, immutable Git commit IDs (including when users initially select a branch or tag), and archive checksums in the firmware snapshot. Regeneration and subsequent compilation must use the captured dependency inputs instead of resolving a moving branch, tag, version constraint, or latest release again.
- Keep resolved dependencies visible in the firmware manifest or equivalent generated metadata so build inputs can be reviewed and reproduced.
- Verify dependency syntax and compatibility against the selected PlatformIO platform, framework, board, features, and hardware configuration. Do not accept arbitrary `platformio.ini` text or bypass existing archive and snapshot protections.
## 6. ESP32 Audio Architecture

Preserve the existing shared audio engine and controller architecture.

Supported features include:

- `INTERNET_RADIO`
- `MP3_PLAYER`

Preserve the existing UART audio protocol and its generated runtime resources.

The architecture uses an ESP32 master and a separate ESP32 audio receiver, with PCM audio transmitted over UART.

Maintain the existing requirement for exactly one active UART connection where required by the audio transport.

Do not introduce a second independent audio engine or duplicate audio controllers.

Verify generated API compatibility with the actual selected custom library.

### Multi-Device Media System Architecture

The target MediaBox product consists of up to three separately generated ESP32
firmwares. Generate and store an independent firmware artifact for each
required project device role. Do not combine the three device programs into one
firmware or assume that generating the MediaBox also generates its peripherals.

The roles and responsibilities are:

- **MEDIA_BOX** is the master device. It connects to radio streams, handles the
  MediaBox web and TFT interfaces, and owns the shared audio playback and
  decoding runtime. It sends decoded PCM audio and supported control messages
  to the Audio Receiver over the existing UART audio protocol.
- **AUDIO_RECEIVER** receives PCM and control messages over UART and outputs
  audio to a Bluetooth speaker using Bluetooth A2DP. It is a separately
  generated and compiled firmware target.
- **SD_SERVER** mounts and manages the SD card and exposes the configured media
  listing and streaming services over Wi-Fi. Generate this role when
  `MP3_PLAYER` is selected; radio-only projects do not require an SD Server.

For MP3 playback, preserve the behavior confirmed in the USB projects: the SD
Server streams the compressed MP3 file over HTTP to the MediaBox; the MediaBox
decodes it and sends PCM to the Audio Receiver over UART. Do not change this to
PCM-over-Wi-Fi without an explicit architecture decision. Radio and MP3 playback
on the MediaBox must continue to use the existing shared audio engine and
controller.

Represent device roles explicitly in project configuration and firmware
snapshots. Validate role-specific device assignments, hardware, communication
links, and required peers before generation. Generate and track each role's
firmware, build status, manifest, and source snapshot independently while
retaining the project-level relationship between the artifacts. Preserve the
existing Firmware-generation and Build-compilation separation for each role.

Use the USB projects as editable role-profile defaults, not immutable
configuration. Users must be able to select supported boards, PlatformIO
platform versions, frameworks, flash settings, and partition files for each
role; persist the selected values in that role's generation snapshot. The
observed USB starting profiles are:

| Role | Board | Observed PlatformIO platform | Flash and partition notes |
| --- | --- | --- | --- |
| MEDIA_BOX | `esp-wrover-kit` | `espressif32@7.0.1` | 16 MB; `media_box_16MB.csv`; Arduino |
| AUDIO_RECEIVER | `heltec_wifi_lora_32_V2` | `espressif32` was unpinned | 8 MB; `partitions.csv`; Arduino |
| SD_SERVER | `esp-wrover-kit` | pioarduino release `55.03.37` ZIP URL | 16 MB; `media_box_16MB.csv`; Arduino |

Keep the existing generic ESP32 Arduino default platform version separately
available. These USB-derived role profiles are starting values that users can
edit; do not silently override an explicit project selection with either the
generic default or a profile value. Resolve and persist a concrete platform
version for the receiver when creating a reproducible build configuration;
the USB project does not pin one.

### MediaBox User Interfaces and Features

The MediaBox firmware requirements include both its embedded browser interface
and its TFT interface. The browser interface must be responsive and follow the
OmniESP visual style. It must support radio-station management, including adding
and removing station URLs, and configuration of the MediaBox and its connected
device roles. Preserve appropriate validation and authorization for settings
and network operations.

The TFT interface requirements include:

- A desktop screen with time and weather information and a status bar for
  network and active-function indicators.
- Settings, Media, Weather, and Tools desktop entries; the Media page exposes
  Radio and, when selected, MP3 Player.
- Detailed weather views and access to weather settings.
- Physical-button navigation as a supported input mode. Keep the four button
  GPIO assignments configurable for the selected hardware.
- Optional touch input for compatible TFT hardware. Let the project select
  touch or physical-button input, and capture the display dimensions and
  hardware-specific touch configuration needed by generated firmware.

Do not assume that a TFT has a connected touch controller merely because its
panel model can support touch. Generate touch handling only when the project
selects touch-capable hardware and touch input. Tools functionality remains an
unimplemented product feature until its behavior is specified.

These multi-device, SD Server, embedded web, TFT, touch, clock, and weather
requirements describe planned OmniESP work. Existing project device records,
feature assignments, generic communication configuration, MediaBox audio
generation, and master-side UART transport do not by themselves mean that
role-specific Receiver and SD Server generation or the MediaBox interfaces are
implemented. Inspect the current generators and project configuration before
each implementation phase; do not claim support based only on these
requirements.
## 7. Testing Requirements

Use PHPUnit 11.

- Run relevant module tests after changes.
- For each implementation phase, add or update the complete related regression tests together, then run that phase's relevant test set as one batch. Do not leave required coverage as a follow-up after the implementation phase.
- Run the complete regression suite at appropriate phase boundaries:

  ```powershell
  php bin/phpunit
  ```

- Run container validation when service configuration changes:

  ```powershell
  php bin/console lint:container
  ```

- Run Twig lint when templates change:

  ```powershell
  php bin/console lint:twig templates
  ```

- Whenever a style file imported by `app.js` changes, compile the assets:

  ```powershell
  php bin/console asset-map:compile
  ```

- Whenever an entity changes, apply the migrations in the test environment:

  ```powershell
  php bin/console doctrine:migrations:migrate --env=test
  ```

- For this Windows development setup, the `OmniESP Messenger Worker` Task Scheduler task runs under the signed-in account and consumes both firmware generation and compilation messages. It launches:

  ```powershell
  php bin/console messenger:consume async -vv --time-limit=4200 --memory-limit=256M
  ```

  The task restarts the consumer after each worker lifetime. This worker time limit is separate from the PlatformIO compilation timeout, which is currently 3600 seconds.

- Never claim tests passed without actually executing them.
- Report the exact number of tests, assertions, failures, and skipped tests when available.
- Combine related tests for a development phase rather than running tests individually without a reason.

## 8. Security and Quality

- Include security improvements in the same phase as related functional improvements.
- Preserve input validation, authorization, and filesystem protections.
- Never bypass existing security mechanisms to make a test pass.
- Avoid weakening tests merely to obtain a successful result.

## 9. Development Workflow

Every implementation phase must contain the following sections.

### Progress

- Completed steps.
- Remaining steps.
- Current implementation status.

### Before implementation

- Inspect exact existing files.
- Identify dependencies and affected modules.
- Explain the implementation approach.
- Identify security implications.

### Implementation

- Provide complete file replacements where appropriate.
- Give exact paths.
- Avoid unrelated modifications.

### Verification

- Run all relevant tests together.
- Report actual results.
- Identify regressions and remaining issues.

## 10. Current Known Investigation Items

These are outstanding investigations, not confirmed defects:

1. Generated audio directory paths versus the paths expected by `Esp32GeneratedAudioApiCompatibilityTest`.
2. Outdated architecture documentation and module descriptions.
3. Git repository availability.
4. The actual default partition table resulting from the selected PlatformIO board.
5. Current generated firmware compatibility with the selected uploaded ESP32-audioI2S library.
## 11. Post-Project Improvements

These are optional improvements to consider after the core project and dependency workflow are complete. They are not baseline implementation requirements:

- Reduce custom-library disk usage by reviewing whether the original uploaded ZIP can be removed after successful validation while retaining extracted content and sufficient checksums/manifests for integrity checks and future firmware regeneration. Do not delete the archive after one firmware build: library versions may be shared by multiple projects, and current generation validation relies on the stored archive. Change the validation and retention design before removing it.
- Consider a reference-aware retention policy for unused library versions and obsolete firmware generation artifacts. Never remove content still selected by a project or required by a stored firmware snapshot/build.
