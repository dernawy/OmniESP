# OmniESP — Hardware Module Architecture

## 1. Purpose

The Hardware module owns the platform's hardware catalog and the administration
of hardware capabilities and resources.

It provides structured hardware information that other OmniESP modules can
use when configuring embedded devices and validating hardware assignments.

The initial implementation focuses on ESP hardware while keeping the architecture
open to additional supported microcontroller families and Linux SBC platforms.

This document describes the Hardware module's responsibilities and current
administrative scope. It does not imply that every planned hardware integration
with project configuration or firmware generation is already implemented.

## 2. Module Ownership

The module namespace is:

    App\Modules\Hardware\

The module owns:

- Hardware platform and family records.
- Hardware manufacturers.
- Hardware models.
- Model technical specifications.
- Hardware components.
- Component connections.
- Hardware interfaces.
- Model pins.
- Hardware resources.
- Hardware-specific validation and administration workflows.
- Persistence contracts and implementations for its domain records.

The module is responsible for maintaining the integrity and consistency of
these hardware records.

Other modules must not directly modify Hardware module entities or bypass
its application-level rules.

Interactions with other modules must use documented application services,
interfaces, messages, or explicit integration contracts.

## 3. Supported Hardware Categories

### 3.1 Microcontroller Platforms

The initial microcontroller platform is ESP32.

The architecture is intended to accommodate additional microcontroller
families, including:

- STM32.
- Raspberry Pi Pico based on RP2040.
- Raspberry Pi Pico based on RP2350.

AVR is explicitly excluded from the planned platform scope.

### 3.2 Linux Single-Board Computers

Raspberry Pi computers are classified as Linux SBC platforms.

They must remain distinct from Raspberry Pi Pico microcontrollers.

The hardware catalog must preserve this distinction when classifying hardware
platforms and families.

## 4. Hardware Catalog Model

The catalog is organized around related hardware records.

### 4.1 Platforms and Families

Platform and family records classify hardware according to its execution
environment and hardware family.

They provide the classification used when browsing and selecting hardware.

### 4.2 Manufacturers

Manufacturer records identify the organizations responsible for hardware
products.

A manufacturer can be associated with multiple hardware models.

### 4.3 Hardware Models

A hardware model represents a specific board or hardware product in the catalog.

A model is associated with its manufacturer and hardware family.

Model records provide the central reference for model-specific specifications,
interfaces, pins, and hardware resources.

### 4.4 Technical Specifications

Technical specifications describe the capabilities and operating constraints
of a hardware model.

The specification data includes, where applicable:

- Architecture and processor.
- CPU frequency.
- Flash memory.
- RAM and ROM.
- Connectivity capabilities.
- GPIO count.
- ADC, DAC, and PWM channel counts.
- Operating temperature limits.
- Operating and logic voltage limits.
- Supported features.
- Additional technical notes.

Voltage information must preserve its minimum and maximum values where a
range is applicable.

Specification values must not be interpreted as proof of compatibility
without the relevant validation rules.

### 4.5 Hardware Components

Hardware component records describe components that can be considered when
configuring a device.

Component records are distinct from hardware model records: a model describes
a board, while a component describes a hardware element that may participate
in a configuration.

### 4.6 Component Connections

Component connection records describe supported connection relationships
between hardware components.

Connection information must be interpreted together with the relevant
interface, pin, electrical, and compatibility constraints.

A connection record alone does not establish that every possible assignment
is electrically or functionally valid.

### 4.7 Interfaces and Pins

Interfaces describe the connection capabilities exposed by hardware.

Pins represent individual connection points associated with the relevant
hardware model or interface.

Pin administration must preserve model-specific context so that users can
manage and inspect the correct hardware model's interfaces and pins.

Pin assignments must be validated against the capabilities and constraints
of the selected hardware.

### 4.8 Hardware Resources

Hardware resources represent model-specific resources that may need to be
allocated or shared when configuring a device.

Resource management must account for resource availability and compatibility
rather than treating every resource as independently assignable.

## 5. Support Classification

Hardware catalog records may distinguish between different support levels:

- Catalogued.
- Supported.
- Experimental.

These classifications communicate the platform's support status for a
hardware record.

A catalogued record must not automatically be treated as fully supported
by every project workflow or firmware provider.

Experimental hardware must be distinguishable from hardware with established
platform support.

## 6. Validation Responsibilities

The Hardware module is responsible for hardware-specific validation.

Validation concerns include:

- Hardware family and platform consistency.
- Model-specific capabilities.
- Interface and pin compatibility.
- Component connection compatibility.
- Resource availability and allocation constraints.
- Electrical characteristics and voltage constraints.
- Supported hardware features.

Validation should be layered so that basic record integrity, hardware
compatibility, electrical constraints, and configuration-level constraints
can be handled at the appropriate boundaries.

A successful catalog-record validation does not, by itself, guarantee that
a complete embedded project is valid.

Project-level validation belongs to the project configuration workflow and
must consume hardware capabilities through an explicit module contract.

## 7. Administration

Hardware administration is available through the platform's administrative
area.

The hardware dashboard provides navigation to the catalog administration
areas, including:

- Hardware families.
- Manufacturers.
- Hardware models.
- Hardware components.
- Component connections.
- Interfaces.
- Pins.
- Hardware resources.
- Technical specifications.

Model-specific administration must preserve the selected model context
when navigating to its pins, interfaces, and technical specifications.

Administrative operations must enforce the platform's authorization rules
and the validation constraints of the Hardware module.

## 8. Internal Architecture

The module follows the platform's layered modular architecture.

Its internal responsibilities are organized around:

### 8.1 Domain

Contains hardware business concepts, entities, enumerations, value objects,
and repository contracts.

The Domain layer owns hardware invariants and must not depend on Symfony
controllers, Twig templates, or Doctrine-specific persistence implementations.

### 8.2 Application

Contains application services, data-transfer objects, and workflows that
coordinate hardware operations.

Application services are responsible for applying the relevant business
rules and coordinating persistence through repository contracts.

### 8.3 Infrastructure

Contains technical implementations, including Doctrine persistence and
repository implementations.

Persistence implementations must satisfy the contracts defined by the
Domain layer.

### 8.4 Presentation

Contains administrative controllers, forms, and Twig interfaces.

Presentation code must delegate business operations to the Application layer
rather than implementing domain rules inside controllers or templates.

Stylesheets and JavaScript must remain in separate asset files.

Every JavaScript function must follow the project's detailed JSDoc
documentation standards.

## 9. Persistence and Data Integrity

Hardware records are persisted using Doctrine ORM.

Persistence responsibilities remain inside the Hardware module.

Database relationships must preserve the ownership and integrity of
hardware records.

Important integrity requirements include:

- Manufacturer and hardware model relationships must remain consistent.
- Hardware models must retain their hardware family classification.
- Model-specific specifications must remain associated with the correct model.
- Interfaces and pins must retain their model-specific context.
- Component connections must reference valid hardware records.
- Resource records must preserve their owning hardware context.
- Validation must prevent invalid combinations from being accepted.

Schema changes must be represented by Doctrine migrations.

Entity and repository changes must be reflected in the relevant database
documentation when they affect persistence behavior or data integrity.

## 10. Security

Hardware administration is restricted to authorized administrative users.

Controllers and application workflows must enforce authorization at the
appropriate application boundary.

Input validation must not rely exclusively on browser-side or Twig form
constraints.

The module must not expose internal persistence details or permit users to
bypass hardware validation through direct requests.

## 11. Integration Boundaries

The Hardware module provides hardware catalog information to other modules.

Expected consumers include:

- Project configuration.
- Device configuration.
- Hardware compatibility validation.
- Firmware generation providers.
- Build configuration workflows.

Consumers must not depend on the internal structure of Hardware entities
or Doctrine repositories.

Integration must use explicit contracts that expose the information required
by the consuming module.

The Hardware module must not take ownership of project lifecycle, feature
responsibility assignment, firmware generation, build execution, or device
deployment.

## 12. Architectural Constraints

- Keep hardware business rules inside the Hardware module.
- Do not place hardware entities in the Shared namespace.
- Do not allow other modules to modify Hardware persistence directly.
- Keep microcontroller platforms distinct from Linux SBC platforms.
- Keep Raspberry Pi Pico classified as a microcontroller platform.
- Do not introduce AVR support.
- Preserve model-specific context for interfaces, pins, and specifications.
- Validate electrical and resource constraints at the appropriate layer.
- Do not treat catalog presence as proof of complete firmware support.
- Keep CSS and JavaScript outside Twig templates.
- Document implementation changes and database migrations.
- Do not introduce mandatory paid hardware services or external APIs.
