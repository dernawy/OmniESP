# OmniESP — Application Architecture

## 1. Architecture Style

OmniESP initially uses a modular monolithic Symfony application.

The application is deployed as one platform but internally organized into
modules with explicit responsibilities.

Modules own their business rules, application services, and persistence
responsibilities where applicable.

# FeatureCatalog Module

The FeatureCatalog module manages reusable software feature definitions independently of individual projects and devices.

### Its responsibilities include:

- Feature categories and definitions.

- Feature lifecycle management.

- Feature configuration parameter definitions and validation rules.

- Feature dependencies and compatibility validation.

- Feature provider metadata and support levels.

FeatureCatalog provides the reusable definitions consumed by ProjectConfiguration. Project-specific feature selections and parameter values remain owned by ProjectConfiguration.

Hardware remains responsible for physical capabilities and hardware compatibility. Firmware remains responsible for firmware generation, while Build manages compilation and build execution.

The module's detailed architecture, domain model, persistence structure, administration workflows, and security requirements are documented in  [FeatureCatalog Module](architecture/feature-catalog-module.md).

## Device Module

The Device module manages logical devices belonging to projects.

It owns device identity, naming, project association, and lifecycle management.

ProjectConfiguration uses Device contracts to validate device existence, project association, and assignment eligibility. Only ACTIVE devices can receive configuration assignments.

The Device module does not own feature configuration, physical hardware definitions, hardware resource allocation, firmware generation, builds, or deployment.

These responsibilities remain in ProjectConfiguration, Hardware, Firmware, Build, and Deployment respectively.

See [Device Module](device-module.md) for the detailed implementation and integration boundaries.

### ProjectConfiguration Module

Owns project-specific feature selections, parameter values, device assignments,
configuration validation, lifecycle management, wizard application services,
and reusable configuration templates.

It references Project, FeatureCatalog and Device through identifiers and
application contracts. It does not own their entities or lifecycles.

## 2. Source Organization

The planned source organization is:

    src/
    ├── Kernel.php
    ├── Shared/
    │   ├── Domain/
    │   ├── Application/
    │   └── Infrastructure/
    └── Modules/
        ├── User/
        ├── Project/
        ├── ProjectType/
        ├── PlatformCatalog/
        ├── Hardware/
        ├── FeatureCatalog/
        ├── ProjectConfiguration/
        ├── Display/
        ├── Navigation/
        ├── Communication/
        ├── Firmware/
        ├── Build/
        ├── Device/
        ├── Deployment/
        ├── Monitoring/
        ├── Security/
        └── Administration/

Directories will be created progressively when their modules are implemented.

Unnecessary empty directories must not be created.

The source organization describes the intended module boundaries. It does not
require every planned module to exist before its implementation begins.

## 3. Shared Foundation

Shared contains functionality genuinely reused by multiple modules.

### 3.1 Domain

Contains shared domain primitives and contracts.

### 3.2 Application

Contains shared application-level abstractions and coordination contracts.

### 3.3 Infrastructure

Contains shared technical implementations where reuse is justified.

Shared must not become a general-purpose location for unrelated business logic.

## 4. Module Responsibilities

Each module owns its business rules, application services, and persistence
model where applicable.

The principal module responsibilities include:

| Module | Responsibility |
|---|---|
| User | User accounts and account lifecycle |
| Project | Project identity, metadata, and lifecycle |
| ProjectType | Project type definitions and templates |
| PlatformCatalog | Supported execution platform catalog |
| Hardware | Hardware families, manufacturers, models, specifications, components, interfaces, pins, connections, and resources |
| FeatureCatalog | Functional feature definitions |
| ProjectConfiguration | Project-level configuration and feature assignments |
| Display | Display-related capabilities and configuration |
| Navigation | User and device navigation behavior |
| Communication | Communication links, transports, and protocols |
| Firmware | Device firmware source generation |
| Build | Isolated firmware build execution and artifacts |
| Device | Logical and physical device management |
| Deployment | Firmware deployment operations |
| Monitoring | Device and platform monitoring |
| Security | Security policies and application security services |
| Administration | Platform-wide administrative workflows |

A module must not directly modify another module's internal data.

Interactions between modules must use documented interfaces, application
services, messages, or explicit integration contracts.

The Hardware module is documented separately in
`architecture/hardware-module.md`.

## 5. Symfony Integration

The existing Composer namespace mapping is:

    App\ => src/

The existing Symfony service configuration automatically discovers classes
under src/.

This mapping will initially be preserved.

Module namespaces follow the structure:

    App\Modules\Project\...
    App\Modules\Hardware\...
    App\Modules\FeatureCatalog\...

Module-specific namespaces must reflect the actual implemented module names.

## 6. Persistence

Doctrine ORM is used for persistence.

Entities belong to the module responsible for their business rules.

Doctrine mappings must explicitly include the relevant module entity
directories when modules are introduced.

Repositories must remain associated with their owning modules.

Database relationships must not bypass module ownership or introduce
uncontrolled dependencies between modules.

## 7. Administration

EasyAdmin is the administration interface for the platform.

It is intended for:

- User administration.
- Role and permission administration.
- Platform catalog management.
- Hardware catalog management.
- Feature catalog management.
- Project type management.
- Operational administration.
- Platform settings.

Module-specific administration workflows may use Symfony controllers and
Twig templates where custom interactions are required.

The project configuration wizard remains a user-facing Symfony/Twig interface.

## 8. Asynchronous Processing

Symfony Messenger is used for asynchronous application operations.

The initial architecture uses database-backed transports.

Long-running or resource-intensive operations must not execute inside
ordinary HTTP requests.

Firmware compilation is delegated to isolated build workers.

## 9. Storage

The application initially uses server-side filesystem storage.

Logical storage areas include:

- var/projects/
- var/builds/
- var/firmware/
- var/logs/

Storage access should be abstracted where practical to allow future storage
implementations.

## 10. Architectural Constraints

- Do not introduce microservices prematurely.
- Do not compile firmware in HTTP controllers.
- Do not allow features to bypass their owning modules.
- Do not create circular module dependencies.
- Do not duplicate shared business rules.
- Do not introduce paid mandatory services.
- Do not use module names in documentation that contradict implemented namespaces.
