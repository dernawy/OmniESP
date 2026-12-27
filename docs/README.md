# OmniESP Documentation

## 1. Purpose

This directory contains the technical documentation for the OmniESP platform.

It documents the approved architecture, implementation decisions, development
conventions, database design, firmware generation, and security requirements.

The documentation must evolve alongside the implementation and accurately
describe the behavior currently present in the source code.

## 2. Documentation Structure

| File or Directory | Responsibility |
|---|---|
| architecture/ | Overall platform architecture and module boundaries |
| architecture/overview.md | Platform vision, core concepts, technology stack, and architectural principles |
| architecture/application-architecture.md | Application structure, module responsibilities, persistence, and infrastructure |
| architecture/hardware-module.md | Hardware module responsibilities, catalog model, administration, and constraints |
| development/ | Coding standards and development workflow |
| development/documentation-standards.md | Documentation requirements for source code and configuration |
| database/ | Database architecture and persistence conventions |
| firmware/ | Firmware generation and integration |
| security/ | Authentication, authorization, credentials, and security |
| architecture/module-boundaries.md | Module ownership and integration rules |
| development/development-workflow.md | Implementation and testing workflow |

Directories and documents may be added progressively as their corresponding
modules and capabilities are implemented.

## 3. Architecture Reference

The architecture documentation describes the intended platform design.

Implementation must respect the approved architecture unless a change is
explicitly reviewed, justified, and documented.

Module-specific architecture documents provide additional detail without
replacing the platform-wide architecture documents.

- [FeatureCatalog Module](architecture/feature-catalog-module.md)
- [ProjectConfiguration Module](architecture/project-configuration-module.md)
- [Device Module](architecture/device-module.md)

## 4. Documentation Maintenance

Every significant implementation change must update the relevant documentation.

Documentation must describe actual behavior and must not claim that a feature
has been implemented when it is only planned.

Documentation must remain consistent with:

- The source code.
- The database schema and migrations.
- The configured Symfony services and routes.
- The actual administration and user interfaces.
- The approved architecture decisions.

## 5. Project Principles

- Modular monolith for the initial application.
- Symfony 7.4 LTS.
- Doctrine ORM for persistence.
- Symfony Messenger for asynchronous processing.
- EasyAdmin for platform administration.
- Twig for user-facing interfaces.
- Self-hosted and free-of-charge tools and services.
- Versioned configuration and immutable project revisions.
- Documented and testable module boundaries.
- No firmware compilation inside web requests.
