# OmniESP — Module Boundaries and Integration Rules

## 1. Purpose

This document defines module ownership, dependencies, and communication
rules within the OmniESP modular monolith.

Its purpose is to prevent business logic duplication, circular dependencies,
and uncontrolled access to internal module implementation.

## 2. Module Ownership

Each module owns its business capabilities and rules.

| Module | Main responsibility |
|---|---|
| User | User accounts and account lifecycle |
| Project | Projects, project drafts and revisions |
| ProjectType | Project type definitions and templates |
| PlatformCatalog | MCU and Linux SBC platform definitions |
| HardwareCatalog | Boards, components and compatibility |
| FeatureCatalog | Functional feature definitions |
| ProjectConfiguration | Universal configuration and validation coordination |
| Display | Display abstraction and drivers |
| Navigation | Input events and navigation management |
| Communication | Device communication and transport integration |
| Firmware | Firmware source generation |
| Build | Build requests, execution and artifacts |
| Device | Logical and physical device identity |
| Deployment | Firmware deployment and update operations |
| Monitoring | Device health and operational status |
| Security | Security policies and credential management |
| Administration | Platform administration and operational interfaces |

## 3. Module Internal Organization

Modules may use the following internal layers when justified:

    ModuleName/
    ├── Domain/
    ├── Application/
    ├── Infrastructure/
    └── Presentation/

Not every module must contain all four directories.

Directories must be created when actual implementation requires them.

### Domain

Contains business concepts, rules, invariants, and domain contracts.

### Application

Contains use cases, application services, commands, queries, and coordination.

### Infrastructure

Contains Doctrine repositories, persistence implementations, filesystem
access, external integrations, and technical adapters.

### Presentation

Contains HTTP controllers, forms, request handling, and presentation-specific
components where module ownership is appropriate.

## 4. Dependency Rules

1. A module must own its business rules.
2. A module must not directly modify another module's internal entities.
3. Cross-module interactions must use documented contracts or application
   interfaces.
4. Infrastructure implementations must not become public business contracts.
5. Domain logic must not depend on Symfony HTTP request objects.
6. Controllers must not contain complex business logic.
7. Modules must not depend on each other in circular dependency chains.

## 5. Cross-Module Communication

Communication mechanisms may include:

- Public application services.
- Explicit interfaces.
- Symfony Messenger messages.
- Domain events where justified.
- Coordinators for operations involving multiple modules.

The selected mechanism must match the required consistency and execution
behavior.

Asynchronous messages must not be used when immediate transactional
consistency is required.

## 6. Shared Foundation Rules

Shared code is permitted only when it represents genuinely common behavior.

Shared must not become a dumping ground for module-specific code.

When functionality belongs to one module, it remains in that module even
when another module uses it.

## 7. Persistence Ownership

Entities belong to their owning modules.

Doctrine mapping must be configured to discover the relevant module entity
directories.

Cross-module relationships must respect module boundaries and documented
ownership rules.

## 8. Administration Boundary

EasyAdmin provides administration interfaces.

Administrative controllers and dashboards must call module-owned application
services rather than bypassing module business rules.

Administration does not own the underlying business entities merely because
it manages them.

## 9. Changes to Module Boundaries

Any change to module ownership or dependencies must document:

- Reason for the change.
- Modules affected.
- New dependencies.
- Migration requirements.
- Tests required.
