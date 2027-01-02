**Last updated: 2027-01-02 04:29 (Europe/Paris) --- AGENTS.md version 31**

# OmniESP Project Instructions

## 1. General Development Rules

-   This is an existing Symfony project. Preserve its architecture.
-   Never invent modules, classes, methods, services, routes, or file
    paths.
-   Inspect the existing implementation before proposing changes.
-   Verify exact namespaces, dependencies, and method signatures.
-   Do not introduce duplicate implementations.
-   Do not rename modules or reorganize directories without explicit
    approval.
-   Provide complete, ready-to-paste file or method replacements when
    appropriate.
-   Always identify the exact file path and explain where a replacement
    belongs.
-   Avoid regenerating files that do not need changes.
-   The assistant is responsible for authoring and updating all tests required by an implementation. Never ask the user to create, write, or modify tests. Provide complete test code or exact complete test-file/method replacements alongside implementation changes. The user runs the supplied test commands and reports the results; the assistant handles test design, coverage, and corrections.

## 2. Project Architecture

The project uses Symfony 7.4, PHP 8.2, Doctrine ORM 3, Twig, EasyAdmin,
and Symfony Messenger.

The implemented modules are:

-   Admin
-   Build
-   Deployment
-   Device
-   FeatureCatalog
-   Firmware
-   Hardware
-   Library
-   Monitoring
-   PlatformCatalog
-   Project
-   ProjectConfiguration
-   ProjectType
-   Security
-   User

Use the actual module name `Hardware`, never `HardwareCatalog`.

Do not introduce separate Display, Navigation, or Communication modules
without an approved architectural decision.

## 3. Symfony and Twig Rules

-   Controllers must follow existing module conventions.
-   Admin controllers must use the existing `#[AdminRoute]` conventions.
-   Every controller-rendered Twig page must extend the layout for its
    application context.
-   Regular application pages extend `base.html.twig`.
-   Pages rendered within EasyAdmin extend
    `@EasyAdmin/page/content.html.twig` and use EasyAdmin's shared
    layout blocks.
-   Do not extend both layout parents in the same template.
-   Controllers themselves do not extend Twig templates.
-   Preserve translations and the configured English, French, and Arabic
    locales.
-   Follow existing security, validation, and authorization conventions.

## 4. Firmware Generation

Preserve the existing separation between Firmware generation and Build
compilation.

For ESP32 Arduino projects, initialize the platform-version
selector to `espressif32@7.1.2` as the product's default selection.
This is a user-interface default only, not a hardcoded platform version
in the generator, build services, or generated configuration logic.
Discover supported versions dynamically from the authoritative
PlatformIO Registry. Allow the user to select any supported version,
and preserve that exact selection through firmware generation and the
subsequent build. Every generated `platformio.ini` must use the
version captured in the immutable configuration snapshot; never
silently substitute the default or another version.

Preserve the existing firmware snapshot, artifact storage, generation
attempt, and locking mechanisms.

Do not assume that firmware generation and compilation are the same
operation.

### Firmware Build Configuration UI

-   Present the settings in a dedicated Firmware Build Configuration
    card, following the approved ESP32 UI reference.
-   Keep finite settings as clear grouped controls: platform version,
    flash size, flash mode, flash frequency, and serial monitor speed.
    Filter choices according to the selected platform, framework, and
    board.
-   Do not hardcode board-dependent build settings in the firmware
    generator or build services. Let the user select flash size, flash
    mode, flash frequency, partition layout, and serial monitor speed.
    Use verified board/platform metadata to initialize sensible defaults
    and populate supported choices, while allowing valid user overrides.
-   Validate each setting against the selected platform version,
    framework, and board, then validate interactions between settings.
    Re-run dependent validation whenever the platform version, board,
    flash capacity, framework, or partition layout changes.
-   Present compatibility findings as actionable UI notifications.
    Distinguish non-blocking warnings (for example, a supported user
    override that differs from a board default) from blocking errors
    (for example, an unsupported flash mode or a partition layout that
    exceeds available flash). Explain the affected setting and the
    reason; never silently replace a user's selection.
-   Perform the same authoritative validation on the server before
    saving or queuing generation. Do not trust browser-provided board
    metadata or compatibility results.
-   Calculate derived values such as the application maximum size from
    the effective flash capacity, normalized partition layout, and
    applicable platform/board rules. Do not expose derived values as
    arbitrary editable settings or ask the user to enter them manually.
-   Initialize the platform-version selector to
    `espressif32@7.1.2`, but treat this strictly as a configurable UI
    default. Discover the available versions dynamically; do not
    hardcode the version in application logic, generators, or build
    services. Allow selection of another supported version and preserve
    the exact selected version in generated firmware and its subsequent
    build.
-   Provide partition choices for the platform default, Huge
    Application, uploading a custom CSV, and designing a partition table
    in the visual editor.
-   Parse uploaded CSV files into the same partition model used by the
    visual editor. Validate and normalize both paths on the server, then
    generate a safe CSV artifact and reference that exact file from
    `platformio.ini`.
-   The visual partition editor must support adding, editing, removing,
    and reordering rows; dependent type/subtype choices; automatic or
    manual offsets; understandable size units; calculated addresses; and
    clear validation feedback.
-   Keep advanced build flags visually secondary or collapsed. Provide a
    searchable, categorized multi-select with descriptions and
    autocomplete, filtered to relevant flags for the selected target.
    Permit individual custom supported flags, such as `-DNAME=VALUE`,
    only through constrained validation.
-   Do not provide an unrestricted raw `platformio.ini` editor or accept
    arbitrary INI text.
-   Persist the validated effective settings and normalized partition
    definition in the immutable firmware-generation snapshot. Ensure the
    generated configuration and CSV are included in stored firmware
    artifacts so a later build uses those exact captured inputs.

### Firmware Action and Worker Progress

Use this explicit two-step firmware workflow:

-   Creating a firmware draft only persists a `DRAFT`. It must not queue
    generation or compilation. After creation, show a Build environment
    control and a `Queue firmware build` action.
-   When the user submits `Queue firmware build`, persist the chosen
    build environment and the complete generation configuration and
    project/device/selected-library snapshot, including its checksum,
    then dispatch source generation to Messenger. Show an accessible
    indeterminate request indicator while the request is submitted and
    an indeterminate worker indicator with truthful stage messages while
    the worker runs. Do not fabricate a percentage.
-   After source generation succeeds, show `GENERATED` and expose a
    `Generate firmware` action. That action queues a distinct BuildJob
    for PlatformIO compilation using the build environment saved at the
    first step. Show the queue submission indicator, persisted BuildJob
    identifier, and `QUEUED` state. Keep source generation separate from
    compilation in services and worker stages.
-   Show worker errors as safe, actionable messages. Keep internal
    exception details in protected logs.

Preserve generation attempt identifiers, worker locks and leases,
heartbeats, immutable snapshots, artifact checksums, failure cleanup,
and stale-worker recovery. Ensure only the current attempt can publish
status, messages, or artifacts. Status endpoints must verify project
edit access and firmware ownership and must not expose another project's
firmware or worker details.

Keep progress accessible to assistive technology with named progress
regions, status announcements, and readable success/error messages.
Support a usable non-JavaScript form result where practical. Add
controller, worker, persistence, authorization, and UI regression tests
for draft state, queued generation, worker progress, terminal
success/failure, and build queue submission together.

### PlatformIO Runtime, Cache, and Build Preparation

-   Keep the PlatformIO Docker image as the stable, isolated build
    runtime. Do not bake every ESP32 platform version, framework, or
    toolchain into the image.
-   Store the persistent PlatformIO Core build cache in the named Docker
    volume configured by `BUILD_PLATFORMIO_CACHE_VOLUME`, defaulting to
    `omniesp-platformio-cache`. Every firmware build container must mount
    that same volume at `/opt/platformio` and set both
    `HOME=/opt/platformio` and `PLATFORMIO_CORE_DIR=/opt/platformio`.
    Do not use a Windows/host bind mount for the persistent build package
    cache.
-   Preserve the named build-cache volume across normal build-container
    removal and recreation. Reuse installed exact platform versions,
    frameworks, and toolchains. Never silently substitute another
    platform or package version.
-   The former host-side cache at
    `%kernel.project_dir%/var/build/platformio-cache` is migration
    material only. Do not mount it for builds after the named-volume
    migration. Retain it until the named volume has been verified through
    successful builds and subsequent cache reuse; remove it only through
    an explicit maintenance operation.
-   PlatformIO configuration discovery is not a firmware build and must
    not use direct PlatformIO Registry archive downloads. Use the existing
    isolated PlatformIO Docker runtime and PlatformIO Core to install the
    exact selected `platformio/espressif32@<version>` package into a
    dedicated temporary Core/package-storage directory on a cache miss.
    Never mount or write to the persistent firmware-build volume for
    discovery.
-   Store normalized PlatformIO discovery data in a dedicated persistent,
    versioned host directory shared by all users:
    `var/build/platform-catalog/espressif32/<exact-version>/`.
    Keep it independent of the named Docker build-cache volume.
-   Cache verified platform metadata, board JSON definitions, supported
    framework metadata, and discovered default partition-table data.
    Key every entry by the exact platform identifier and version. Never
    reuse data from another version or silently substitute a version.
-   On a cache miss, tell the user that platform data is being downloaded
    for the first time. Show a loading/download indicator and truthful
    progress stages until the data has been verified and stored.
-   On a cache hit, show a distinct cache/retrieval indicator and message,
    such as `Platform data found in cache. Retrieving...`. Do not show a
    first-time download message or repeat the package download.
-   Expose distinct accessible progress stages for checking, downloading,
    downloaded, retrieving, cached retrieval, success, and error. Use
    status announcements and readable messages; do not fabricate a
    percentage when reliable byte-level progress is unavailable.
-   Verify the installed platform manifest identifies the exact requested
    platform and version before reading package data. Resolve supported
    framework package metadata from that exact platform version and
    discover its default partition-table data using the exact compatible
    framework package; do not infer defaults from another version.
-   Validate cached manifests, exact versions, file paths, file sizes,
    JSON, and checksums before using cached data. Enforce package and
    catalog file-count, size, path, JSON, and duplicate-identifier limits.
    Write cache entries atomically and coordinate concurrent requests so
    no user can observe a partially populated entry.
-   If cache data is missing, corrupt, or incompatible, never report it as
    a cache hit or ready. Rebuild it from the exact requested version or
    fail safely with an actionable error. Never silently substitute a
    different version; keep diagnostic command output in protected logs.
-   Remove temporary Core/package-storage directories after processing,
    including on timeout, command failure, malformed package, or cache
    population failure. Do not retain downloaded package archives or
    dependencies in the discovery cache; retain only verified normalized
    discovery data.
-   Install the exact platform version selected in the immutable firmware
    configuration into the persistent Docker build volume only when a
    firmware compilation job requires it. Reuse an already installed exact
    version and its dependencies. Never silently substitute another
    version.
-   Keep PlatformIO's package cache shared across build containers.
    Protect concurrent package installation and cache operations using
    PlatformIO Core's package locking/coordination; do not delete or prune
    packages that an active build may be using.
-   Report build preparation as distinct truthful stages: checking the
    persistent volume cache, downloading the selected platform when
    missing, installing platform/framework/toolchain dependencies,
    compiling, and validating/storing the firmware artifacts.
-   Show the selected platform version and current package or operation
    in the build monitor when available. Use a determinate download
    percentage only when reliable byte-level progress is available.
    Otherwise show an accessible indeterminate progress indicator and
    the current stage; never invent a download percentage or imply that
    dependency installation is compilation.
-   Keep download/dependency preparation progress separate from the
    approximate compilation progress. Do not report the build as
    complete until the firmware binary has been validated and stored.
-   Preserve the named Docker volume across normal container lifecycle.
    Any cache cleanup or pruning must be a controlled maintenance
    operation that checks active builds and never removes packages
    required by retained build inputs.

### Build Monitor, History, Downloads, and Free Limits

-   Treat source generation and PlatformIO compilation as distinct
    stages and report their statuses independently. A firmware version
    is `Generated` only after a successful BuildJob has validated and
    stored its firmware `.bin`.
-   During compilation, show a clearly approximate percentage with the
    current stage and live output. Keep the estimate below 100% until
    the validated `.bin` has been stored. Never present an estimate as
    compiler-reported precision.
-   Show a persistent indicator beside the signed-in user's profile
    across authenticated pages for BuildJobs that user submitted. Its
    compact status panel may be closed and reopened without cancelling a
    job. Detailed monitor output is page-session-only, collapses after
    success, and is not restored after navigating away or refreshing.
-   Per firmware version, offer the latest successful build's
    `firmware.bin` and a ZIP containing the requested files when
    PlatformIO produced them: `firmware.bin`, `firmware.elf`,
    `firmware.map`, `partitions.bin`, and `bootloader.bin`. Show the
    build environment and completion time, and retain the existing
    `.bin` validation before success.
-   Distinguish corrupted firmware deletion from normal firmware
    deletion. Determine corruption using authoritative persisted
    generation/build integrity checks; do not classify a firmware as
    corrupted solely from an assumed status label or fabricate missing
    generation attempts, revisions, or artifact metadata.
-   When deleting a corrupted firmware version:
    -   Before deleting or cleaning up its BuildJob artifacts, archive
        every `.bin` artifact belonging only to that firmware's
        BuildJobs. Never include artifacts from another firmware version
        or project.
    -   Verify each archived file against its recorded integrity
        metadata (including SHA-256 where available) and verify the
        completed archive before allowing deletion to continue. If
        copying, verification, or archive creation fails, abort deletion
        and leave the original artifacts intact.
    -   Preserve the verified archive in dedicated storage independent
        of the normal Build artifact cleanup. Keep it available after the
        firmware version is soft-deleted, with authorized download
        access for `firmware.bin` (the latest successful binary, when
        available) and `firmware-binaries.zip` (all archived `.bin`
        files).
    -   Do not automatically delete the preserved archive when deleting
        the firmware or when cleaning ordinary BuildJob artifacts. Give
        the user a separate, explicit, authorized action to permanently
        delete the archived files later. Scope that action to this
        firmware's archive only and protect it against accidental
        activation.
    -   If no eligible `.bin` artifacts exist, explain that no binary
        archive can be created and do not invent an archive.
-   When deleting a normal (non-corrupted) firmware version:
    -   Ask for confirmation and offer the user the choice to download
        the latest successful `firmware.bin`, download all eligible
        `.bin` files as a ZIP, or continue deletion without downloading.
    -   Downloads must be completed through separate download requests
        before the user confirms deletion; do not start a download and
        delete the source artifacts in the same response.
    -   Do not automatically create or retain a permanent binary archive
        for normal firmware deletion.
-   For both deletion workflows, preserve database records and
    build/deployment history as a soft delete, mark the firmware version
    as deleted, and remove its generated source and compiled artifact
    files only through path-safe storage APIs after required preservation
    or download steps. Block deletion while source generation or a
    related build/deployment is active. Deleted versions do not count
    toward the Free quota.
-   Keep archive and download authorization scoped to the owning project
    and firmware, including after soft deletion. Prevent path traversal,
    symlink escape, cross-firmware access, and archive-name collisions.
    Keep archive creation and cleanup recoverable; never delete original
    artifacts before successful archive verification.
-   Serialize the complete archive creation and verification workflow,
    and permanent archive removal, with an exclusive per-firmware
    filesystem lock. Use a stable lock identity separate from the archive
    directory so removing an archive cannot remove its lock while another
    request is waiting. Lock contention must fail safely and be retryable;
    never continue without the lock. Release locks in `finally` blocks
    after success or exceptions. Keep lock-file creation and access
    path-safe, reject symlinked lock paths, and add regression coverage
    for contention, competing create/remove operations, exception release,
    and independent firmware IDs.
-   Enforce Free limits on the server: 2 projects per user, 3 devices
    per project, and 2 active firmware versions per device in each
    project. Enforce limits under database locking/transactions so
    concurrent requests cannot exceed them. Other plan tiers and limits
    remain future work.
-   Present firmware and deployment navigation actions as buttons.

## 5. Custom Libraries

The user-uploaded custom library system is essential.

-   Never replace selected custom libraries with PlatformIO registry
    dependencies.
-   Never silently select the latest library version.
-   Respect the exact version selected by the project.
-   Preserve archive security validation.
-   Preserve snapshot checksums, file validation, and storage isolation.
-   Preserve collision detection during firmware generation.
-   Never bypass library snapshot validation.
-   Integrate ESP32-audioI2S through the selected custom-library
    mechanism. \### Planned User Library Deletion

The library workspace currently supports archiving and restoring a
library, but no permanent user-initiated library deletion route was
found. Treat permanent deletion as planned functionality:

-   Provide an explicit, authorized, CSRF-protected delete action
    distinct from archive/restore.
-   Define safe behavior when the library or one of its versions is
    selected by projects or referenced by firmware snapshots/builds.
    Block deletion with a clear explanation or require an explicit safe
    detach flow; never remove files needed by an existing project
    selection, immutable snapshot, or build.
-   Remove associated database records and version storage
    transactionally or with recoverable cleanup, preserving filesystem
    isolation and avoiding orphaned or prematurely deleted files.
-   Add related controller, service, repository, authorization,
    filesystem-cleanup, and regression tests together in the
    implementation phase.

### Planned Project Dependency Options

The project currently supports uploaded custom libraries selected by
exact validated version. Registry, Git, direct archive URL, and
automatic PlatformIO dependency resolution are not implemented yet.
Treat the following as planned work, not as existing functionality:

-   Show one project dependency list with the dependency source clearly
    labeled: automatic from a feature, automatic from hardware,
    user-managed Registry, user-managed Git, direct archive URL, or
    uploaded local library.
-   Resolve automatic dependencies from selected features and required
    hardware, and show which feature or hardware selection requires each
    dependency. Inspect existing FeatureCatalog provider metadata and
    Hardware/ProjectConfiguration models before deciding where
    declarations belong. Do not treat feature-to-feature compatibility
    relationships as PlatformIO library dependencies.
-   Allow users to search the PlatformIO Registry, inspect available
    versions, and add a deliberately selected version or supported
    version constraint. Do not silently choose the latest version.
-   Allow users to enter a supported PlatformIO Registry identifier or
    Git URL as a manual dependency. Support branches, tags, and commits
    where PlatformIO supports them, and preserve the exact selected
    reference.
-   Allow direct archive URLs only where the selected PlatformIO    dependency format supports them. Validate the URL and supported
    scheme, handle redirects and download limits safely, and capture a
    content checksum so the resolved archive can be verified for
    reproducible builds.
-   Keep uploaded local libraries on the existing secure upload,
    validation, exact-version selection, snapshot, and source-copy path.
    Do not replace them with Registry dependencies.
-   Support user-managed dependencies separately from automatic
    requirements. Show why automatic dependencies are present and
    prevent users from accidentally removing a required dependency
    without resolving the feature or hardware requirement.
-   Validate version constraints and source references server-side.
    Detect duplicate identities, incompatible constraints, conflicting
    versions of the same library, and generated-source path collisions
    before firmware generation.
-   Preserve each dependency's source, identity, exact resolved version
    or Git reference, and integrity data in project configuration and
    the immutable firmware-generation snapshot. Regeneration must use
    that captured dependency configuration rather than re-resolving a
    moving branch, tag, constraint, or latest version.
-   Keep two integration mechanisms distinct. For supported PlatformIO
    Registry, Git, and direct archive URL dependencies, generate
    deterministic `lib_deps` declarations in `platformio.ini`. These
    declarations ask PlatformIO to resolve and download dependencies
    during the build; they do not mean OmniESP included those source
    files in the generated firmware artifact.
-   Preserve uploaded local libraries through their existing secure
    upload and validation flow: the archive is extracted into isolated
    library storage during upload, then the selected version is
    snapshot-validated and its source files are copied into the
    generated project during firmware generation. Persist those copied
    files in the generated firmware artifact. Do not silently convert
    uploaded libraries into external `lib_deps` entries.
-   When a dependency must be packaged directly by OmniESP, implement
    that as a separate generation-time download/extract path instead of
    treating a `lib_deps` declaration as included source. Validate the
    source and supported URL scheme, enforce redirect, size, file-count,
    and timeout limits, verify a captured checksum, extract in isolated
    storage with the existing archive path protections, and include the
    validated source files in the generated firmware artifact and
    immutable snapshot. Do not fetch the same dependency again during
    regeneration when the snapshot already identifies its captured
    content.
-   Verify that the Build module runs PlatformIO against the generated
    `platformio.ini`, and that its build container has the required
    network access and persistent PlatformIO cache for external
    dependency resolution. Keep PlatformIO-downloaded files and
    temporary workspace lifecycle separate from persisted generated
    firmware artifacts; document exactly what OmniESP retains.
-   Add a distinct **Download dependencies** action to the
    generated-project workflow. It must use a controlled PlatformIO
    build environment and the captured generated project configuration
    to resolve and install external dependencies without compiling
    firmware. Inspect the supported PlatformIO CLI operation and its
    actual resolution behavior before implementation; do not assume the
    compile command can safely serve as a dependency-only action.
-   Report dependency resolution separately from firmware generation and
    compilation. Users must be able to distinguish: project generated
    successfully, dependencies resolved successfully (or resolution
    failed with actionable missing/incompatible dependency details), and
    firmware compiled successfully. Persist or expose these states
    through the existing Build/Firmware architecture without conflating
    them.
-   Associate dependency-resolution results with the exact firmware
    generation snapshot and dependency configuration. Re-run resolution
    when that input changes; do not report an earlier successful result
    as current for a different snapshot. Use an isolated workspace and
    preserve the generated firmware artifacts.
-   Reuse the controlled build environment, network policy, and
    persistent PlatformIO cache where appropriate. Ensure dependency
    resolution and compilation have clear separate job outcomes, failure
    messages, retry behavior, and cleanup; dependency resolution must
    not be presented as a successful firmware build.
-   For reproducible builds, capture resolved Registry versions,
    immutable Git commit IDs (including when users initially select a
    branch or tag), and archive checksums in the firmware snapshot.
    Regeneration and subsequent compilation must use the captured
    dependency inputs instead of resolving a moving branch, tag, version
    constraint, or latest release again.
-   Keep resolved dependencies visible in the firmware manifest or
    equivalent generated metadata so build inputs can be reviewed and
    reproduced.
-   Verify dependency syntax and compatibility against the selected
    PlatformIO platform, framework, board, features, and hardware
    configuration. Do not accept arbitrary `platformio.ini` text or
    bypass existing archive and snapshot protections. \## 6. ESP32 Audio
    Architecture

Preserve the existing shared audio engine and controller architecture.

Supported features include:

-   `INTERNET_RADIO`
-   `MP3_PLAYER`

Preserve the existing UART audio protocol and its generated runtime
resources.

The architecture uses an ESP32 master and a separate ESP32 audio
receiver, with PCM audio transmitted over UART.

Maintain the existing requirement for exactly one active UART connection
where required by the audio transport.

Do not introduce a second independent audio engine or duplicate audio
controllers.

Verify generated API compatibility with the actual selected custom
library.

### Multi-Device Media System Architecture

The target MediaBox product consists of up to three separately generated
ESP32 firmwares. Generate and store an independent firmware artifact for
each required project device role. Do not combine the three device
programs into one firmware or assume that generating the MediaBox also
generates its peripherals.

The roles and responsibilities are:

-   **MEDIA_BOX** is the master device. It connects to radio streams,
    handles the MediaBox web and TFT interfaces, and owns the shared
    audio playback and decoding runtime. It sends decoded PCM audio and
    supported control messages to the Audio Receiver over the existing
    UART audio protocol.
-   **AUDIO_RECEIVER** receives PCM and control messages over UART and
    outputs audio to a Bluetooth speaker using Bluetooth A2DP. It is a
    separately generated and compiled firmware target.
-   **SD_SERVER** mounts and manages the SD card and exposes the
    configured media listing and streaming services over Wi-Fi. Generate
    this role when `MP3_PLAYER` is selected; radio-only projects do not
    require an SD Server.

For MP3 playback, preserve the behavior confirmed in the USB projects:
the SD Server streams the compressed MP3 file over HTTP to the MediaBox;
the MediaBox decodes it and sends PCM to the Audio Receiver over UART.
Do not change this to PCM-over-Wi-Fi without an explicit architecture
decision. Radio and MP3 playback on the MediaBox must continue to use
the existing shared audio engine and controller.

Represent device roles explicitly in project configuration and firmware
snapshots. Validate role-specific device assignments, hardware,
communication links, and required peers before generation. Generate and
track each role's firmware, build status, manifest, and source snapshot
independently while retaining the project-level relationship between the
artifacts. Preserve the existing Firmware-generation and
Build-compilation separation for each role.

Use the USB projects as editable role-profile defaults, not immutable
configuration. Users must be able to select supported boards, PlatformIO
platform versions, frameworks, flash settings, and partition files for
each role; persist the selected values in that role's generation
snapshot. The observed USB starting profiles are:

  ------------------------------------------------------------------------------------------
Role              Board                      Observed PlatformIO   Flash and partition
platform              notes
  ----------------- -------------------------- --------------------- -----------------------
MEDIA_BOX         `esp-wrover-kit`           `espressif32@7.0.1`   16 MB;
`media_box_16MB.csv`;
Arduino

AUDIO_RECEIVER    `heltec_wifi_lora_32_V2`   `espressif32` was     8 MB; `partitions.csv`;
unpinned              Arduino

SD_SERVER         `esp-wrover-kit`           pioarduino release    16 MB;
`55.03.37` ZIP URL    `media_box_16MB.csv`;
Arduino
  ------------------------------------------------------------------------------------------

Keep the existing generic ESP32 Arduino default platform version
separately available. These USB-derived role profiles are starting
values that users can edit; do not silently override an explicit project
selection with either the generic default or a profile value. Resolve
and persist a concrete platform version for the receiver when creating a
reproducible build configuration; the USB project does not pin one.

### MediaBox User Interfaces and Features

The MediaBox firmware requirements include both its embedded browser
interface and its TFT interface. The browser interface must be
responsive and follow the OmniESP visual style. It must support
radio-station management, including adding and removing station URLs,
and configuration of the MediaBox and its connected device roles.
Preserve appropriate validation and authorization for settings and
network operations.

The TFT interface requirements include:

-   A desktop screen with time and weather information and a status bar
    for network and active-function indicators.
-   Settings, Media, Weather, and Tools desktop entries; the Media page
    exposes Radio and, when selected, MP3 Player.
-   Detailed weather views and access to weather settings.
-   Physical-button navigation as a supported input mode. Keep the four
    button GPIO assignments configurable for the selected hardware.
-   Optional touch input for compatible TFT hardware. Let the project
    select touch or physical-button input, and capture the display
    dimensions and hardware-specific touch configuration needed by
    generated firmware.

Do not assume that a TFT has a connected touch controller merely because
its panel model can support touch. Generate touch handling only when the
project selects touch-capable hardware and touch input. Tools
functionality remains an unimplemented product feature until its
behavior is specified.

These multi-device, SD Server, embedded web, TFT, touch, clock, and
weather requirements describe planned OmniESP work. Existing project
device records, feature assignments, generic communication
configuration, MediaBox audio generation, and master-side UART transport
do not by themselves mean that role-specific Receiver and SD Server
generation or the MediaBox interfaces are implemented. Inspect the
current generators and project configuration before each implementation
phase; do not claim support based only on these requirements. \## 7.
Testing Requirements

Use PHPUnit 11.

-   Run relevant module tests after changes.

-   For each implementation phase, add or update the complete related
    regression tests together, then run that phase's relevant test set
    as one batch. Do not leave required coverage as a follow-up after
    the implementation phase.

-   Run the complete regression suite at appropriate phase boundaries:

    ``` powershell
    php bin/phpunit
    ```

-   Run container validation when service configuration changes:

    ``` powershell
    php bin/console lint:container
    ```

-   Run Twig lint when templates change:

    ``` powershell
    php bin/console lint:twig templates
    ```

-   Whenever a style file imported by `app.js` changes, compile the
    assets:

    ``` powershell
    php bin/console asset-map:compile
    ```
-   Whenever an entity changes, apply the migrations in the test
    environment:

    ``` powershell
    php bin/console doctrine:migrations:migrate --env=test
    ```

-   For this Windows development setup, the `OmniESP Messenger Worker`
    Task Scheduler task runs under the signed-in account and consumes
    both firmware generation and compilation messages. It launches:

    ``` powershell
    php bin/console messenger:consume async -vv --time-limit=4200 --memory-limit=256M
    ```

    The task restarts the consumer after each worker lifetime. This
    worker time limit is separate from the PlatformIO compilation
    timeout, which is currently 3600 seconds.

-   Never claim tests passed without actually executing them.

-   Report the exact number of tests, assertions, failures, and skipped
    tests when available.

-   Combine related tests for a development phase rather than running
    tests individually without a reason.

## 8. Security and Quality

-   Include security improvements in the same phase as related
    functional improvements.
-   Preserve input validation, authorization, and filesystem
    protections.
-   Never bypass existing security mechanisms to make a test pass.
-   Avoid weakening tests merely to obtain a successful result.

## 9. Development Workflow

Every implementation phase must contain the following sections.

### Progress

-   Completed steps.
-   Remaining steps.
-   Current implementation status.

### Before implementation

-   Inspect exact existing files.
-   Identify dependencies and affected modules.
-   Explain the implementation approach.
-   Identify security implications.

### Implementation

-   Provide complete file replacements where appropriate.
-   Give exact paths.
-   Avoid unrelated modifications.

### Verification

-   Run all relevant tests together.
-   Report actual results.
-   Identify regressions and remaining issues.

## 10. Current Known Investigation Items

These are outstanding investigations, not confirmed defects:

1.  Generated audio directory paths versus the paths expected by
    `Esp32GeneratedAudioApiCompatibilityTest`.
2.  Outdated architecture documentation and module descriptions.
3.  Git repository availability.
4.  The actual default partition table resulting from the selected
    PlatformIO board.
5.  Current generated firmware compatibility with the selected uploaded
    ESP32-audioI2S library. \## 11. Post-Project Improvements

These are optional improvements to consider after the core project and
dependency workflow are complete. They are not baseline implementation
requirements:

-   Reduce custom-library disk usage by reviewing whether the original
    uploaded ZIP can be removed after successful validation while
    retaining extracted content and sufficient checksums/manifests for
    integrity checks and future firmware regeneration. Do not delete the
    archive after one firmware build: library versions may be shared by
    multiple projects, and current generation validation relies on the
    stored archive. Change the validation and retention design before
    removing it.
-   Consider a reference-aware retention policy for unused library
    versions and obsolete firmware generation artifacts. Never remove
    content still selected by a project or required by a stored firmware
    snapshot/build.

## 12. Source Archive, Approved Plans, and Implementation Progress

### 12.1 GitHub Repository Inspection and Direct Editing

-   Before each OmniESP development task, fetch and inspect the latest
    root `AGENTS.md` directly from
    `https://github.com/dernawy/OmniESP`, using the `master` branch.
    The GitHub repository is the sole source of truth for project
    instructions, approved decisions, roadmap, progress, and repository
    files. Do not inspect or use a separate ChatGPT Library copy of
    `AGENTS.md`.
-   Inspect the relevant current source files directly from the GitHub
    repository before proposing or implementing changes.
-   When an `AGENTS.md` change is required, fetch the current GitHub
    file again immediately before editing and apply the authorized change
    directly to the existing root `AGENTS.md`. Do not create alternate
    copies or replacement files in the repository.
-   Every time `AGENTS.md` is edited, update its top-level
    `Last updated` timestamp with the exact date and time in the
    `Europe/Paris` timezone. In the response, report that exact date
    and time, the section/rule changed, and the resulting commit.
-   Preserve all unrelated content. If GitHub cannot be accessed or its
    current contents cannot be fetched, explain the access problem and
    ask how to proceed. Do not use an outdated source archive as a
    substitute for current source files.
-   Respect newer explicit decisions made by the user in the
    conversation.

### 12.2 Authorization and Scope for AGENTS.md Changes

-   A direct user request to change a specific rule or section is
    explicit authorization to make that requested change.
-   Progress and status updates may be made directly in the existing
    GitHub `AGENTS.md` without separate approval. Report each such
    update to the user afterward.
-   Changes to the project plan, architecture, technical design,
    requirements, or substantive project instructions still require
    the user's explicit approval before editing.
-   Apply only the authorized changes. Do not silently rewrite
    unrelated sections.

### 12.3 Numbered Plans and Persistent Progress

-   Every implementation plan agreed with the user must be recorded in
    this file using numbered phases, steps, and substeps.
-   Track each step using one of these statuses: `Pending`,
    `In Progress`, `Completed`, or `Blocked`.
-   Update the progress record after each implementation step has been
    implemented and validated. A step is `Completed` only after its
    acceptance checks have passed; do not mark a step complete merely
    because files were inspected or changed.
-   Record the relevant implementation decisions, affected
    modules/files, tests executed, exact test results, and outstanding
    issues at phase completion.

## 13. Phase 1 --- Firmware Build Configuration

**Phase objective:** Provide an editable, revisioned firmware build
configuration while preserving immutable generation attempts and
ensuring compilation uses exactly the generated project associated with
the selected attempt.

### 13.1 Configuration Model and Revision Management

-   [x] **Step 1.1 --- Inspect the current implementation and source
    archive.** Inspect the latest `OmniESP.zip` and identify the
    existing configuration, snapshot, generation, build, and workspace
    mechanisms. Inspection is complete; implementation acceptance
    remains separate.
-   [ ] **Step 1.2 --- Design and implement editable configuration
    revisions.** A firmware draft must have an editable build
    configuration. Saving changes creates a new revision. Preserve prior
    revisions and generation attempts. Queueing generation captures an
    immutable snapshot of the selected revision. Require a new
    generation when a change affects generated source or PlatformIO
    configuration.
-   [ ] **Step 1.3 --- Protect active operations.** Prevent
    configuration edits while generation or compilation is active.
    Preserve attempt IDs, locks, leases, checksums, worker protections,
    and the rule that an older worker cannot publish over a newer
    attempt.

### 13.2 Build Configuration Interface

-   [ ] **Step 2.1 --- Platform and board settings.** **Status:
    In Progress (approved implementation scope).** Implement the
    following behavior:
    -   Discover supported PlatformIO platform versions dynamically
        from the authoritative PlatformIO Registry package metadata.
        Initialize the selector to `espressif32@7.1.2` as a configurable
        UI default only. Never hardcode this version in generators,
        application services, or build logic. Allow the user to select
        any supported discovered version and preserve that exact version
        through the immutable configuration revision, generated
        `platformio.ini`, and subsequent build. The Registry means
        the official public PlatformIO Registry, not an OmniESP-owned
        registry. Query the official package
        `platformio/platform/espressif32` and show the user the
        currently available versions returned by its Registry metadata.
        If the configured default is not present, do not silently select
        another version: explain that the default is unavailable and
        present the available Registry versions for the user to choose
        from. If the Registry cannot be reached, show a clear retrieval
        error and do not invent or silently substitute a version.
    -   Obtain the board catalog from the exact selected platform
        package version, not from a global board list and not from a
        hardcoded short list. For ESP32, use the Registry package
        `platformio/platform/espressif32`, resolve the exact selected
        version, and obtain its board definitions from that version's
        package archive.
    -   Parse every valid board definition in that package's
        `boards/` directory. Expose each board's stable identifier and
        readable name in a searchable selector. Do not silently
        substitute a different board or platform version.
    -   Filter board choices and available framework choices using
        verified compatibility metadata from the selected platform
        version and board definition. Do not offer a framework merely
        because it is supported by another platform version.
    -   Load verified board metadata and use it to initialize
        board-specific defaults, including physical flash capacity,
        flash mode, flash frequency, and other supported settings.
        Preserve the existing Flash Size override behavior and the
        distinction between physical flash capacity and the derived
        application partition limit described in Step 2.2.
    -   Persist the selected platform identifier, exact platform
        version, framework, board identifier, and validated effective
        board settings in the immutable firmware configuration revision
        and generation snapshot. Ensure the source generator and
        subsequent BuildJob use those captured values rather than
        hardcoded or current mutable defaults.
    -   Validate the selected platform/version/framework/board
        combination on the server against the same version-specific
        catalog used by the selector. Reject unknown, incompatible, or
        malformed identifiers; never trust client-supplied board
        metadata.
    -   Cache version-specific board catalogs using the platform
        identifier and exact version as the cache identity. Handle
        unavailable Registry metadata, missing versions, invalid
        archives, and missing board definitions as explicit actionable
        errors; do not silently fall back to another version or a
        global catalog.
    -   Apply bounded HTTP timeouts and download sizes. Accept only
        HTTPS downloads from approved PlatformIO Registry/package
        hosts, verify the Registry-provided SHA-256 checksum when
        present, and safely inspect/extract package archives. Reject
        path traversal, unsafe links, excessive file counts, oversized
        files, and excessive total uncompressed size. Parse only board
        JSON files from the expected package directory.
    -   Add combined regression and security coverage for version
        discovery, exact-version board extraction, complete catalog
        parsing, readable names and identifiers, framework filtering,
        metadata defaults, caching, server-side compatibility
        validation, immutable revision/snapshot preservation, generator
        and build use of saved values, Registry failures, checksum
        handling, and malicious or oversized archives.
-   [ ] **Step 2.2 --- Flash capacity and derived values.** The user
    selects physical flash capacity in MB, not bytes. Initialize the
    existing Flash Size UI field from the selected board JSON
    `upload.flash_size` metadata, while allowing an explicit user
    override for custom boards whose physical flash differs from the
    board definition. Convert the effective MB value to bytes using
    `MB * 1,048,576` for generated flash-size settings.
    `board_upload.maximum_size` is a system-calculated PlatformIO build
    value, not a user setting: never expose it as a manually editable
    field or ask the user to enter it. Recalculate it automatically from
    the effective physical flash capacity, selected application
    partition, and applicable board/platform rules whenever the board,    flash capacity, or partition layout changes. Generate the calculated
    value in `platformio.ini` so PlatformIO's compilation memory report
    uses the correct application-size limit. Do not equate
    `upload.maximum_size` with total physical flash capacity.
    Validate that the partition layout fits the selected physical
    capacity.

### 13.3 Partition Table Management

-   [x] **Step 3.1 --- Partition selection.** Support the platform/board
    default, Huge Application preset, custom CSV upload, and visual
    partition editor.

-   [x] **Step 3.2 --- Visual partition editor.** Support partition
    name, type, subtype, offset, size, and flags.

-   [x] **Step 3.3 --- Shared parser and validation.** Uploaded CSV and
    visual editor must use the same underlying partition model, parser,
    and validator. Validate types/subtypes, offsets, sizes, alignment,
    overlaps, application partition requirements, and bounds against
    selected physical flash capacity.

-   [x] **Step 3.4 --- Snapshot and artifact integration.** Include the
    effective partition definition and normalized CSV in the immutable
    generation snapshot and generated firmware artifacts.

-   [x] **Step 3.5 --- Partition CSV placement in build workspace.**
    Whenever `platformio.ini` contains
    `board_build.partitions = <filename>.csv`, the referenced CSV must
    exist in the generated PlatformIO project root, at the same
    directory level as `platformio.ini`. Preserve that relative path
    through firmware artifact storage, source materialization, and build
    workspace preparation. Before invoking PlatformIO, validate that the
    referenced CSV exists as a regular file inside the build workspace
    root. Never rely on a CSV outside the generated project/build
    workspace. Add regression coverage for the complete
    generation-artifact-to-build-workspace path. The expected workspace
    shape is:

        ``` text
        var/build/workspaces/<build-workspace>/
        ├── platformio.ini
        ├── <referenced-partition-file>.csv
        ├── src/
        ├── include/
        └── lib/
        ```

    The workspace is temporary and may be empty when no build is
    currently queued or running. Its emptiness while idle is not itself
    a defect; verify the contents during an actual workspace
    preparation/build attempt.

### 13.8 Phase 3 Progress — Partition Table Management

**Phase 3 status: Completed (Sections 3.1–3.5).** The implementation,
regression coverage, and user-reported test verification for partition
selection, the visual editor, shared parsing/validation, immutable
snapshot/artifact integration, and build-workspace CSV placement are
complete.

-   [x] Step 3.1 — Partition selection, including board default, Huge
    Application, custom CSV upload, and visual-editor mode.
-   [x] Step 3.2 — Visual partition editor with partition name, type,
    subtype, offset, size, and flags.
-   [x] Step 3.3 — Shared partition parser and server-side validation,
    including alignment, overlap, application partition requirements,
    and physical flash-capacity bounds.
-   [x] Step 3.4 — Immutable generation snapshot and generated artifact
    integration, including the normalized partition CSV and integrity
    metadata.
-   [x] Step 3.5 — Preserve the referenced partition CSV beside
    `platformio.ini` through artifact storage, source materialization,
    and build workspace preparation; validate the file before invoking
    PlatformIO.

**User-reported final regression verification (2026-12-31):**

| Test suite | Tests | Assertions | Result |
| --- | ---: | ---: | --- |
| `FilesystemBuildWorkspaceTest` and `PlatformIoCompilerTest` | 17 | 31 | Passed; 1 skipped |
| Complete `tests/Modules/Build` suite | 82 | 263 | Passed; 1 skipped |
| Complete `tests/Modules/Firmware` suite | 292 | 1,613 | Passed; 2 skipped |

All three reported runs completed with no failures or errors. Skipped tests
remain recorded as skipped; they are not represented as executed or passed.
These are user-reported local PHPUnit results.

**Phase 4 progress — Advanced Build Flags (2026-12-31):**

-   **Step 4.1 — Categories and search: completed.** The categorized
    catalogue, compatibility filtering, searchable multi-selection,
    immutable configuration persistence, and generated compiler arguments
    are implemented.
-   User-reported verification: focused build-flag configuration test
    passed with 5 tests and 13 assertions. The combined Firmware and Build
    regression suites passed with 392 tests, 1,921 assertions, and 3
    skipped; no failures or errors.
-   **Next implementation step:** Step 4.2 — Flags with and without values.
    Preserve the exact distinction between a macro defined without an
    explicit value (for example,
    `-DCONFIG_ESPTOOLPY_FLASHSIZE_16MB`) and a macro defined with a value
    (for example, `-DCONFIG_LWIP_IP_FORWARD=1`). Never append `=1` to a
    no-value flag. Inspect the existing catalogue, immutable
    configuration, generated `platformio.ini`, and regression tests
    before changing the implementation. Keep custom flag authoring
    (Step 4.3) and automatically managed flag conflict handling
    (Step 4.4) out of Step 4.2.

### 13.4 Advanced Build Flags

-   [x] **Step 4.1 --- Categories and search.** Provide categorized,
    searchable build flags with descriptions and compatibility
    information.
-   [ ] **Step 4.2 --- Flags with and without values.** Support both
    `-DCONFIG_LWIP_IP_FORWARD=1` and
    `-DCONFIG_ESPTOOLPY_FLASHSIZE_16MB`. Preserve whether a value was
    supplied; never append `=1` automatically to a flag without a value.
-   [ ] **Step 4.3 --- Custom flags.** Allow validated custom flags with
    a name and optional value. Validate syntax, duplicates, and
    conflicts.
-   [ ] **Step 4.4 --- Automatically managed flags.** Generate
    flash-size and other configuration-controlled flags from the
    effective build configuration. Prevent conflicting manually selected
    values from silently overriding generated settings.

### 13.5 Generation and Compilation Integration

-   [ ] **Step 5.1 --- Snapshot selected revision.** Queueing generation
    captures the complete validated revision, including board/platform,
    flash settings, partition definition, flags, monitor settings, and
    other supported options.
-   [ ] **Step 5.2 --- Generate project configuration.** Generate
    `platformio.ini`, partition CSV, and required files from the
    immutable snapshot.
-   [ ] **Step 5.3 --- Compile exact generated project.** Compilation
    uses the generated project associated with that generation attempt,
    not mutable current configuration.
-   [ ] **Step 5.4 --- Correct and retry.** If compilation fails and
    configuration is unchanged, allow compilation retry using the same
    snapshot. If configuration changes, create a new revision and
    require a new generation.
-   [ ] **Step 5.5 --- Separate generation and build statuses.** Track
    source generation and binary compilation independently. `Generated`
    means source generation succeeded; `Successful` build means
    compilation produced the expected firmware artifact.

### 13.6 Testing and Acceptance

-   [ ] **Step 6.1 --- Configuration tests.** Cover revision
    creation/update, revision preservation, active-job edit protection,
    snapshot contents, and checksums.
-   [ ] **Step 6.2 --- Flash and partition tests.** Cover MB-to-byte
    conversion, supported capacities, alignment, overlap, capacity
    bounds, and equivalence of uploaded CSV and visual editor output.
-   [ ] **Step 6.3 --- Build flag tests.** Cover flags with values,
    flags without values, custom flags, duplicate/conflict validation,
    and exact generated syntax.
-   [ ] **Step 6.4 --- Generation/build regression tests.** Cover
    revision binding, exact project compilation, retry behavior,
    regeneration after configuration changes, stale-worker protection,
    and partition CSV placement in the actual build workspace.
-   [ ] **Step 6.5 --- UI and integration tests.** Cover form
    validation, authorization, CSRF, Twig shared layout, and related
    Firmware/Build module regressions.

**Phase 6 progress — Firmware and Build Test Hardening (2026-12-31):**

**Phase 6 status: Completed.** All six-stage acceptance coverage has been
implemented and verified by the user's local PHPUnit runs.

-   [x] Step 6.1 — Configuration revision tests.
-   [x] Step 6.2 — Flash and partition tests.
-   [x] Step 6.3 — Build flag tests.
-   [x] Step 6.4 — Generation/build regression tests.
-   [x] Step 6.5 — UI and integration tests.

**User-reported final verification:**

| Test suite | Tests | Assertions | Result |
| --- | ---: | ---: | --- |
| Step 6.5 focused UI/integration batch | 48 | 311 | Passed |
| Complete Firmware and Build suites | **446** | **2,273** | **Passed; 3 skipped** |

The complete Firmware and Build regression run reported no failures or
errors. The three skipped tests remain skipped and are not represented as
executed. These are user-reported local PHPUnit results.

### 13.7 Current Phase 1 Progress

-   **Current status:** Step 1.2 remains In Progress pending recorded
    validation of substeps 1.2.1, 1.2.2, and 1.2.3. Step 1.3 is
    Completed. Step 2.1 is the next user-requested implementation step;
    it may proceed independently while those earlier validation records
    remain outstanding.

#### Step 1.2 --- Configuration Revision Management

  -----------------------------------------------------------------------
Substep                 Description             Status
  ----------------------- ----------------------- -----------------------
1.2.1                   Revision and            Validation Pending
generation-attempt      
domain records

1.2.2                   Doctrine repositories   Validation Pending
and migration

1.2.3                   Firmware aggregate      Validation Pending
integration

1.2.4                   Configuration revision  Completed
application service

1.2.5.1                 Persist generation      Completed
attempt during          
submission

1.2.5.2                 Worker consumes         Completed
persisted attempt and   
immutable revision

1.2.5.3                 Synchronize heartbeat,  Completed
completion, failure and
recovery

1.2.6                   BuildJob revision       Completed
binding
  -----------------------------------------------------------------------

#### Step 1.3 --- Protect Active Operations

**Status: Completed.** The configuration revision service rejects edits
unless the firmware aggregate is editable. Firmware reopen/archive
operations reject active build or deployment operations.

**Verification reported by the user:**

Test suite                                   Result
  -------------------------------------------- -------------------------
`FirmwareConfigurationRevisionServiceTest`   5 tests / 34 assertions
`FirmwareLifecycleServiceTest`               5 tests / 36 assertions
`FirmwareDeletionServiceTest`                1 test / 6 assertions
`FirmwareGenerationSubmissionServiceTest`    2 tests / 34 assertions
`BuildJobSubmissionServiceTest`              6 tests / 44 assertions
`BuildJobProcessorTest`                      4 tests / 43 assertions
`FirmwareGenerationServiceTest`              2 tests / 49 assertions

All reported tests passed: **25 tests, 246 assertions, 0 failures, 0
errors, 0 skipped**. The user also confirmed the GitHub repository was
updated after validation.

#### Step 1.2.6 --- BuildJob Revision Binding

-   BuildJob stores the configuration revision ID, generation attempt
    ID, and immutable generation snapshot checksum.
-   Submission validates that the firmware, attempt, revision, snapshot,
    and source manifest all refer to the same generated attempt.
-   The build source provider materializes source files from the exact
    persisted generation attempt.
-   The processor rejects unbound or stale jobs before compilation.
-   User-reported validation: `BuildJobGenerationBindingValidatorTest`
    (4 tests / 17 assertions), `BuildJobProcessorTest` (4 tests / 43
    assertions), `BuildJobSubmissionServiceTest` (6 tests / 44
    assertions), `FirmwareBuildSourceProviderTest` (7 tests / 31
    assertions), and `BuildJobTest` (13 tests / 37 assertions); 34 tests
    / 172 assertions passed.

**Outstanding validation:** Steps 1.2.1, 1.2.2, and 1.2.3 remain marked
Validation Pending because their complete validation results have not
been recorded here. Do not mark them Completed until the user supplies
or confirms the relevant test results.

**Current implementation step:** Step 2.1 --- Platform and board
settings. The user approved the dynamic, exact-version PlatformIO board
catalog design on 2026-12-28. The scope is recorded in Section 13.2.
Initial source inspection is complete; implementation is In Progress.
Preserve the selected platform version, framework, board, and validated
board settings in the immutable configuration revision and generation
snapshot. Do not mark Step 2.1 Completed until the combined functional,
integration, and security acceptance tests have passed.


#### Firmware Generator Regression Validation — 2026-12-30

The user reported the following successful PHPUnit validation after aligning
regression-test expectations with the current named PlatformIO library
layout and explicitly configuring `lib_dir = lib`:

- Generator suite: **106 tests, 422 assertions, 0 failures, 0 errors**.
- Full Firmware suite: **204 tests, 1,046 assertions, 0 failures, 0 errors,
  1 skipped**.

This confirms the PHP firmware-generation regression suites only. It does
not establish that a generated ESP32 project compiles successfully with
PlatformIO. The next verification is an actual BuildJob compilation using
the immutable generated source attempt and its exact selected custom-library
snapshot.

## 14. Phase 2 --- Firmware Deletion, Binary Preservation, and Archive Security

**Phase objective:** Implement safe normal and corrupted firmware deletion, preserve eligible binaries for corrupted firmware, provide authorized archive downloads and explicit archive removal, and protect archive operations against integrity failures and concurrency races.

**Phase status: Implementation Completed; final acceptance checks remain.**

### 14.1 Completed implementation steps

-   [x] **Step 2.1 --- Persisted integrity assessment.** Determine whether a firmware is corrupted using persisted generation attempts, configuration revisions, immutable snapshot checksums, and successful BuildJob bindings. Never invent missing attempt/revision records or classify corruption from a status label alone.
-   [x] **Step 2.2 --- Firmware-scoped binary inventory.** Enumerate only .bin artifacts belonging to the selected firmware's BuildJobs. Validate project/firmware associations, recorded metadata, physical inventory, safe paths, file sizes, and SHA-256 checksums.
-   [x] **Step 2.3 --- Verified binary archive.** Preserve eligible binaries in a dedicated archive independent of ordinary Build artifact storage. Verify each archived entry, the manifest, ZIP size and checksum, and the completed archive before allowing corrupted-firmware deletion to proceed. Abort safely and retain original artifacts on any failure.
-   [x] **Step 2.4 --- Preserved downloads.** Retain the latest successful firmware.bin when available and a firmware-binaries.zip containing all eligible .bin files. Keep the archive after firmware soft deletion; do not remove it during ordinary source/build cleanup.
-   [x] **Step 2.5 --- Recoverable deletion and cleanup.** Soft-delete firmware while retaining database/build/deployment history. Remove generated source and BuildJob files only through path-safe storage APIs after required preservation. Track incomplete cleanup and provide a retry operation without affecting the preserved archive.
-   [x] **Step 2.6 --- Normal firmware deletion.** Provide separate pre-deletion download requests for the latest successful binary and all eligible .bin files as a ZIP, while allowing deletion without downloading. Do not create a permanent archive for normal firmware deletion.
-   [x] **Step 2.7 --- Authorized archive actions.** Provide project-scoped archived binary/ZIP downloads after soft deletion and a separate CSRF-protected, explicitly confirmed permanent archive deletion action. Require file cleanup to be complete before permanent archive removal.
-   [x] **Step 2.8 --- Concurrency and filesystem hardening.** Serialize the complete archive creation/verification workflow and permanent archive removal with a stable per-firmware lock outside the archive directory. Reject unsafe or symlinked lock paths, fail safely on lock contention, and release locks in finally blocks.

### 14.2 User-reported regression verification

The user reported the following successful PHPUnit results on 2026-12-30:

| Test suite | Tests | Assertions | Result |
| --- | ---: | ---: | --- |
| FirmwareDeletionServiceTest | 4 | 92 | Passed |
| FirmwareBinaryArchiveServiceTest | 7 | 73 | Passed |
| FilesystemFirmwareBinaryArchiveStorageTest | 11 | 23 | Passed; 1 skipped |
| ProjectFirmwareArchiveHttpTest | 13 | 68 | Passed |
| ProjectFirmwareControllerTest | 18 | 118 | Passed |
| Complete tests/Modules/Firmware suite | **243** | **1,364** | **Passed; 2 skipped** |

The filesystem storage suite's symlink test is skipped on Windows when the operating system does not permit creating the required symbolic link. The reported complete Firmware suite has no failures. These are user-reported local test results; they do not establish that the full application test suite has passed or replace browser-based acceptance testing.

Additional cleanup-retry regression verification reported by the user:

-   `FirmwareDeletionServiceTest --filter testItCanRetryDeletionCleanupAfterSourceAndBuildArtifactRemovalFailures`: **1 test, 26 assertions, 0 failures**.
-   `ProjectFirmwareArchiveHttpTest` now passes **13 tests, 68 assertions, 0 failures**. Added HTTP coverage verifies that users without project edit access cannot retry cleanup, firmware from another project cannot be targeted through the route, and invalid CSRF tokens are rejected.

These results establish automated service and HTTP coverage. They do not replace the remaining browser-level retry and authorization checks.

### 14.3 Remaining acceptance checks

-   [x] **Step 2.9 --- Full application regression.** The user reported the complete PHPUnit suite passing across all modules: **1,055 tests, 4,232 assertions, 0 failures, 0 errors, 6 skipped** (PHPUnit 11.5.58; PHP 8.2.12; runtime 41.332 seconds).
-   [ ] **Step 2.10 --- Browser end-to-end verification.** The user confirmed normal firmware deletion, deleted-history display, corrupted firmware deletion with binary preservation, successful `firmware.bin` and ZIP downloads, repeat ZIP download persistence, and explicit permanent archive deletion. The user also confirmed that the `View firmware` and `View deployments` buttons are hidden for deleted firmware. **Browser retry of incomplete cleanup — Pending / pinned:** no suitable firmware currently exists in the incomplete-cleanup state; do not manufacture a failure or alter real firmware files merely to create this condition. **Browser authorization-failure check — Pending / pinned:** the user currently has no second account available to perform this check. Automated HTTP coverage for project ownership and CSRF rejection is recorded above; it does not replace these browser checks.
-   [x] **Step 2.11 --- Symlink security verification.** The user ran `testItRejectsASymbolicLinkAsTheFirmwareLockFile` from an elevated PowerShell session after the ordinary Windows run was skipped because symbolic-link creation was not permitted. The elevated run executed successfully: **1 test, 3 assertions, 0 skipped, 0 failures**. This confirms rejection of the symlinked firmware lock-file path. Keep the ordinary Windows skip documented as an environment permission limitation.

**Step 2.9 verification:** Completed based on the user's full-suite output on 2026-12-30: **1,056 tests, 4,236 assertions, 0 failures, 0 errors, 6 skipped**, runtime 42.531 seconds. The six skipped tests remain documented; the run reported no failures or errors.

**Phase completion rule:** Do not mark Phase 2 fully accepted until Steps 2.9–2.11 have been verified and their results recorded here.

## 15. Exact File Editing Instructions and Chat Code Formatting

### 14.1 Exact File Editing Instructions

-   Whenever asking the user to edit, add, replace, or remove a file,
    function, method, or other content, provide the exact file path and
    precise location.
-   Specify the exact line number when it is known. Also provide a
    nearby class, method, function, section heading, or code fragment
    that the user can search for to locate the change reliably.
-   Clearly state whether the user must replace existing content, insert
    content before or after a specific section, or create a new file.
-   Include the complete replacement or addition whenever practical. Do
    not leave the user guessing where code belongs.

### 14.2 Code Formatting in Chat Responses

-   When providing code in chat responses, avoid unnecessary line
    breaks.
-   Keep related expressions and statements together where doing so
    preserves readability, correctness, and the project's existing
    coding conventions.
-   Do not split code across lines merely for presentation.

## 16. Feature Selection and Conditional Generation Roadmap

**Phase objective:** Ensure that firmware source generation is driven by the
features explicitly selected and configured in an individual project. Feature
Catalog activation makes a feature available for selection; it must never, by
itself, cause that feature's source code, configuration, dependencies, or
runtime to be generated for a project.

### 16.1 Shared feature lifecycle and generation rules

-   **Catalog availability:** An active Feature Catalog definition may be
    offered to projects. Activation is an availability decision only.
-   **Project selection:** A feature is part of a project's effective feature
    set only after it has been explicitly selected and persisted in that
    project's configuration, subject to the application's existing
    compatibility and dependency rules.
-   **Generation input:** Firmware generation must consume the immutable
    project configuration snapshot. It must not enumerate all active catalog
    definitions and treat them as selected.
-   **Conditional output:** Generate a feature's source files, configuration,
    includes, initialization, runtime, libraries, and build dependencies only
    when that feature is present in the effective snapshot and the relevant
    target supports it.
-   **Removal:** When a feature is removed from project configuration, the
    next generated revision must not retain that feature's generated output.
    Previously generated immutable revisions and their artifacts remain
    governed by the existing revision-retention rules.
-   **Combination coverage:** Verify each feature independently, unrelated
    feature combinations, supported combinations, and dependency/conflict
    behavior. Do not generate one feature merely because another feature is
    selected unless an explicit, validated dependency requires it.
-   **Consistency:** The generated manifest, source tree, configuration,
    selected-library set, and build inputs must agree with the effective
    feature set captured in the same immutable snapshot.
-   **No premature implementation:** Do not design or implement a feature
    marked Planned until its design phase is explicitly started and approved.

### 16.2 Implemented features — conditional-generation verification

These features already have implementation work in the repository. The task
here is to audit and prove that their output is conditional on project
selection, not to rewrite working generators without evidence of a defect.

-   **MP3 Player — Implemented / verification in progress.** Verify that
    catalog activation alone does not generate MP3 Player output; explicit
    project selection does. Cover its generated configuration, runtime,
    controller integration, library requirements, manifest representation,
    removal, and re-selection.
-   **Network Connectivity — Implemented / verification pending.** Apply the
    same selection-only rule. Audit every generator and integration that
    contributes Network Connectivity output, including source files,
    configuration, initialization, runtime, library/build dependencies, and
    manifest entries. Add regression tests proving that catalog activation
    without project selection produces no Network Connectivity output.
-   **Cross-feature regression matrix — Planned within this verification
    phase.** Test no selected features, unrelated features, each implemented
    feature individually, supported combinations, feature removal, and
    re-selection. Include generated-project integration coverage rather than
    relying only on isolated generator unit tests.

### 16.3 Planned features — design phases only

These features are not implemented. Record them as future design work; do
not represent them as available functionality or begin implementation during
the conditional-generation verification phase.

-   **Display Management — Planned / design not started.** In a separate
    approved design phase, define supported display types and interfaces,
    hardware/device configuration, resolution and orientation, buses and
    pins, driver/library selection, rendering/runtime responsibilities,
    configuration validation, compatibility/dependency rules, and generated
    project structure. Implementation and tests follow only after design
    approval.
-   **Sensor Acquisition — Planned / design not started.** In a separate
    approved design phase, define sensor/device models, supported interfaces
    and buses, pin/address configuration, sampling and timing model,
    calibration and units, data representation, runtime/API responsibilities,
    driver/library selection, validation, compatibility/dependency rules,
    and generated project structure. Implementation and tests follow only
    after design approval.

### 16.4 Roadmap order and completion gates

1.  **Step 1 — Shared selection-to-snapshot audit.** Trace Feature Catalog
    availability, persisted project selections, compatibility/dependency
    handling, and immutable snapshot creation. Confirm that only the
    project's effective selected feature set enters the snapshot.
2.  **Step 2 — MP3 Player conditional-generation verification.** Add or
    correct regression coverage across snapshot creation and the real
    generation pipeline. Change production code only when the audit or tests
    demonstrate a defect.
3.  **Step 3 — Network Connectivity conditional-generation verification.**
    Identify its exact existing implementation and apply the same end-to-end
    selection matrix. Do not assume its generator structure matches MP3
    Player.
4.  **Step 4 — Shared feature regression matrix and manifest consistency.**
    Verify selected combinations, removal/re-selection, generated files,
    dependencies, and manifest/snapshot consistency for both implemented
    features.
5.  **Step 5 — Display Management design.** Start only as a separate task
    after the user requests and approves its design scope.
6.  **Step 6 — Sensor Acquisition design.** Start only as a separate task
    after the user requests and approves its design scope.

**Current focus:** Step 1, followed by Steps 2–4. Display Management and
Sensor Acquisition remain future design work and are explicitly out of the
current implementation scope.

**Completion rule:** Do not mark the implemented-feature verification phase
complete until the consolidated regression suite demonstrates that catalog
activation alone generates neither MP3 Player nor Network Connectivity
output, while explicit project selection generates the correct output and
removal excludes it from the next revision. Do not mark either planned
feature as implemented before its separate design and implementation phases
are approved and completed.

## 17. Future Improvements

-   **Build section improvement — Planned / not yet scoped.** The
    Build section will be reviewed and improved in a future task. The
    scope, design, priorities, and implementation approach are not yet
    defined; do not begin this work or make assumptions about the desired
    changes until the user provides the next instructions. Preserve
    existing Build and Firmware behavior, validation, security, and
    regression coverage when this future work is scoped and approved.
