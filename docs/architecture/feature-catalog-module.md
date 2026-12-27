# OmniESP — FeatureCatalog Module

## 1. Purpose

The FeatureCatalog module owns the platform-wide catalog of software features that can be included in OmniESP projects.

It defines what a feature is, its configuration parameters, its dependencies, its compatibility constraints, and the providers that can implement it on supported platforms.

The module is independent of individual projects and devices. It describes reusable feature definitions rather than project-specific configurations.

## 2. Architectural Responsibilities

### The FeatureCatalog module is responsible for:

Feature categories and their hierarchy.

- Feature definitions and their lifecycle.

- Feature configuration parameter definitions.

- Parameter data types and validation rules.

- Feature dependencies and incompatibilities.

- Feature-set compatibility validation.

- Feature provider metadata.

- Provider support levels and implementation classifications.

### The module does not own:

- Project-specific feature selections or configurations.

- Device assignments.

- Hardware component definitions.

- Hardware resource allocation.

- Firmware source-code generation.

- Firmware compilation or deployment.

These responsibilities belong to their respective modules.

## 3. Module Structure

The module follows the OmniESP modular architecture:

    src/Modules/FeatureCatalog/
    ├── Domain/
    │   ├── Entity/
    │   ├── Enum/
    │   ├── Repository/
    │   ├── Service/
    │   └── ValueObject/
    ├── Application/
    │   ├── DTO/
    │   ├── Service/
    │   └── Validator/
    ├── Infrastructure/
    │   └── Persistence/
    │       └── Doctrine/
    │           └── Repository/
    └── Presentation/
    ├── Controller/
    │   └── Admin/
    └── Form/
    └── Admin/

Directories are created as implementation requirements arise. The structure separates domain rules, application services, infrastructure, and presentation.

# 4. Domain Model

## 4.1 FeatureCategory

FeatureCategory organizes feature definitions into a hierarchical catalog.

### Its responsibilities include:

- Maintaining a unique category code.

- Maintaining the category name and description.

- Supporting parent and child categories.

- Maintaining display order.

- Enabling and disabling categories.

- Preventing invalid hierarchy changes.

Preventing deactivation when active children or feature definitions make deactivation invalid.

Category hierarchy changes must not introduce cycles.

## 4.2 FeatureDefinition

FeatureDefinition represents a reusable software feature.

### Its principal information includes:

- Unique feature code.

- Display name and description.

- Associated category.

- Lifecycle status.

- Configuration schema version.

- JSON metadata.

- Creation and update timestamps.

### The feature lifecycle statuses are:

- DRAFT

- ACTIVE

- DEPRECATED

ARCHIVED

Only selectable features may be offered for new project configurations. Historical availability is distinct from current selectability.

Lifecycle changes are controlled by domain methods rather than unrestricted database-field editing.

## 4.3 FeatureParameterDefinition

FeatureParameterDefinition describes a configurable property of a feature.

Each parameter belongs to one feature definition and has a unique code within that feature.

### Supported data types:

- STRING

- INTEGER

- DECIMAL

- BOOLEAN

- URL

- ENUM

- JSON

### Parameter metadata includes:

- Name and description.

- Required or optional status.

- Default value.

- Validation rules.

- Allowed values for enumerations.

- Unit.

- Display position.

- Advanced-setting indicator.

The parameter definition validates values according to its declared data type and validation rules.

The data type and parameter code are immutable through the ordinary domain mutation methods.

## 4.4 FeatureDependency

FeatureDependency describes a relationship between two feature definitions.

### Supported dependency types:

- REQUIRED

- INCOMPATIBLE

- RECOMMENDED

The dependency graph validator detects cycles in required dependencies.

The feature-set compatibility validator checks selected features for:

Missing required features.

Selected incompatible features.

Missing recommended features.

Required dependency cycles.

### Compatibility validation reports issues with an explicit severity:

- ERROR

- WARNING

Recommendations do not have the same enforcement meaning as required dependencies.

## 4.5 FeatureProvider

FeatureProvider describes an implementation provider for a feature on a platform.

### Provider information includes:

- Owning feature definition.

- Provider code and name.

- Provider type.

- Platform code.

- Framework and toolchain names.

- Version constraint.

- Support level.

- JSON metadata.

- Enabled or disabled status.

- Creation and update timestamps.

### Provider types:

- NATIVE

- LIBRARY

- FRAMEWORK

- CUSTOM

### Support levels:

- CATALOGUED

- SUPPORTED

- EXPERIMENTAL

A provider's support level is independent of the lifecycle status of its feature definition.

Platform codes are stored as identifiers. This avoids introducing a direct persistence dependency on the PlatformCatalog module.

# 5. Parameter Validation

FeatureParameterValidationRules is a domain value object responsible for normalizing and validating supported parameter constraints.

The supported constraints depend on the parameter data type.

### Examples include:

- Minimum and maximum values for numeric parameters.

- Minimum and maximum lengths for string parameters.

- Regular-expression patterns for strings.

- Minimum and maximum item counts for JSON arrays.

- HTTP and HTTPS URL validation.

- Enumeration membership and boolean type validation are enforced by the parameter definition.

- Invalid or incompatible validation rules are rejected.

- URL syntax validation does not establish that a remote destination is safe to access. Any future network operation involving configured URLs must apply independent network security controls.

- JSON metadata is checked for JSON compatibility before persistence.

# 6. Persistence

FeatureCatalog uses Doctrine ORM with PHP attribute mappings.

The module persists the following entities:

- Entity

- Database table

FeatureCategory

    feature_category

FeatureDefinition

    feature_definition

FeatureParameterDefinition

    feature_parameter_definition

FeatureDependency

    feature_dependency

FeatureProvider

    feature_provider

The initial persistence schema was introduced by:

    Version20261121134245

The migration establishes the tables, indexes, unique constraints, and foreign-key relationships for these entities.

Important database constraints include:

Unique category codes.

Unique feature definition codes.

Unique parameter codes within a feature.

Unique dependency source-target pairs.

Unique provider codes within a feature.

Foreign-key restrictions that protect referenced domain records.

The database mapping and schema were validated after the migration was applied.

# 7. Repository Architecture

Repository interfaces are defined in:

    Domain/Repository/

Doctrine implementations are defined in:

    Infrastructure/Persistence/Doctrine/Repository/

The module uses repository interfaces to keep application and domain-facing services independent of Doctrine implementation details.

The interfaces cover category, feature definition, parameter definition, dependency, and provider persistence and retrieval.

Symfony service aliases connect the interfaces to their Doctrine implementations.

# 8. Administration

FeatureCatalog administration is integrated into the existing OmniESP administration area.

The administration dashboard is available through:

    /admin/feature-catalog

- The dashboard is protected by ROLE_ADMIN and uses the EasyAdmin administration layout.

- Administration workflows cover:

### Category management.

- Feature definition management.

- Feature lifecycle management.

- Parameter definition management.

- Dependency management.

- Provider management.

Symfony forms and dedicated controllers handle the domain-specific operations. Domain entities and application services remain responsible for enforcing business rules.

State-changing operations must use POST requests and CSRF protection.

Records must be checked against their owning feature before modification or deletion.

# 9. Security Requirements

The administration layer must enforce the following controls:

- Require ROLE_ADMIN for administrative operations.

- Validate CSRF tokens for state-changing operations.

- Use POST requests for deletion and lifecycle changes.

- Verify ownership relationships before modifying child records.

- Validate submitted JSON before passing it to domain services.

- Preserve domain-level validation when processing administrative forms.

- Avoid exposing stack traces or internal exception details to administrators.

- The domain model must not rely exclusively on presentation-layer validation.

# 10. Module Boundaries and Integration

### ProjectConfiguration

- ProjectConfiguration owns the selection of features for a particular project and the values supplied for their parameters.

- FeatureCatalog provides reusable definitions and validation metadata.

### Hardware

- Hardware owns physical hardware definitions, capabilities, connections, pins, resources, and hardware compatibility.

- FeatureCatalog must not duplicate hardware persistence entities or resource-allocation logic.

### PlatformCatalog

- PlatformCatalog owns platform definitions and platform metadata.

- FeatureProvider stores a platform code as an identifier rather than directly owning platform persistence.

### Firmware

- Firmware is responsible for translating project configurations and feature selections into firmware source code.

- FeatureCatalog provides feature and provider metadata but does not generate firmware.

### Build

- Build is responsible for compilation and build execution.

- FeatureCatalog does not execute compilation or manage build workers.

# 11. Initial Feature Scope

The catalog architecture supports the following initial feature concepts:

- Internet Radio.

- MP3 Player.

- Sensor Acquisition, including one or more sensors.

- Display Management.

- Network Connectivity.

These are supported catalog concepts. Their actual availability depends on the feature definitions and providers registered in the database.

The existence of an example in this document does not imply that a corresponding database record has already been seeded.

# 12. Validation Status

The FeatureCatalog implementation has undergone the following consolidated validation:

- PHP syntax validation.

- Symfony service-container validation.

- Doctrine mapping validation.

- Doctrine database-schema synchronization validation.

- Doctrine migration-status verification.

- Twig template validation.

- Administration route inspection.

Browser functional validation.

The project owner confirmed that the consolidated validations passed.

# 13. Future Extensions

The architecture allows future extensions such as:

- More detailed provider capability descriptions.

- Platform-specific provider selection.

- Additional configuration data types.

- More advanced compatibility constraints.

- Feature-specific validation strategies.

- Integration with project configuration and firmware generation.

Such extensions must preserve the module boundaries and avoid placing project-specific or hardware-specific business logic inside FeatureCatalog.
