# OmniESP — Platform Architecture Overview

## 1. Platform Vision

OmniESP is a universal embedded-system development platform.

It allows users to define embedded projects, configure hardware, select
functional features, assign responsibilities to devices, generate firmware,
build software, and deploy it to physical devices.

A project represents a complete embedded system and can contain multiple
devices using different hardware platforms.

## 2. Supported Platform Families

### 2.1 Microcontroller Platforms

Initial platform:

- ESP32.

Planned platforms:

- STM32.
- Raspberry Pi Pico (RP2040).
- Raspberry Pi Pico (RP2350).

AVR is explicitly excluded.

### 2.2 Linux Single-Board Computers

Raspberry Pi computers are classified as Linux SBC platforms.

They are distinct from Raspberry Pi Pico microcontrollers.

## 3. Core Concepts

### 3.1 Project

A project represents the complete embedded system.

It contains:

- Project metadata.
- Logical devices.
- Features.
- Feature responsibilities and assignments.
- Hardware configurations.
- Communication links.
- Build targets.
- Project revisions.

### 3.2 Device

A device represents an individual software and hardware target.

Each device has its own:

- Platform.
- Board.
- Hardware configuration.
- Assigned feature responsibilities.
- Software dependencies.
- Build configuration.
- Generated source code.
- Build artifacts.

A logical device does not necessarily represent an already connected physical
device.

### 3.3 Feature

A feature represents a functional capability of the embedded system.

Examples include:

- Internet radio.
- MP3 player.
- Sensor acquisition.
- Display management.
- Network connectivity.

A feature can have responsibilities assigned to one or multiple devices.

### 3.4 Communication Link

A communication link describes how devices exchange information.

It defines endpoints, direction, transport, protocol, data format, and
communication requirements.

## 4. Architectural Principles

### 4.1 Modular Monolith

The initial platform is a modular monolith.

Modules have clear responsibilities and controlled dependencies.

They are not independent microservices in the initial release.

### 4.2 Hybrid Architecture

OmniESP combines:

- Database-driven catalogs and configuration.
- PHP providers and adapters.
- Shared application services.
- Platform-specific implementations.
- Versioned schemas and templates.

### 4.3 Separation of Responsibilities

The platform separates:

- Project management.
- Hardware catalog management.
- Feature catalog management.
- Project configuration.
- Communication management.
- Firmware generation.
- Build execution.
- Deployment.
- Device monitoring.

### 4.4 Generated Firmware

OmniESP generates complete source code for each device.

Generated firmware source is not editable through the OmniESP application.

Generation must be deterministic for identical inputs and pinned dependencies.

### 4.5 Free-of-Charge Requirement

All tools, libraries, dependencies, and services adopted by the platform must
be free of charge.

Licenses and operational costs must be checked before adoption.

Self-hosted open-source solutions are preferred.

No mandatory paid cloud services or paid APIs are permitted.

## 5. Project and Device Lifecycle

Project lifecycle and device lifecycle are independent.

A project can contain multiple devices with different deployment and
connection states.

A project revision is an immutable snapshot.

Restoring an older revision creates a new working draft rather than modifying
historical data.

Builds reference the exact project revision and device configuration used.

## 6. Initial Technology Stack

| Area | Technology |
|---|---|
| Backend | Symfony 7.4 |
| Language | PHP 8.2+ |
| Persistence | Doctrine ORM |
| Database | MariaDB |
| Administration | EasyAdmin |
| User interface | Twig |
| Asynchronous processing | Symfony Messenger |
| Development environment | Windows / XAMPP |
| Build isolation | Docker containers |
| Production baseline | Linux / Nginx |

The database and infrastructure choices may evolve through documented
architecture decisions.

## 7. Architecture Evolution

New capabilities must preserve the separation of responsibilities.

Any architectural change must document:

- The reason for the change.
- The affected modules.
- Compatibility implications.
- Migration requirements.
- Testing requirements.
