# ProjectConfiguration Module

## 1. Purpose

The ProjectConfiguration module manages the configuration of features selected
for individual projects.

It coordinates:

- Feature selection for projects.
- Feature parameter values.
- Feature assignments to logical devices.
- Feature dependency and compatibility validation.
- Configuration lifecycle and readiness.
- Reusable configuration templates and presets.
- Project configuration wizard application operations.

The module does not own project identity, feature definitions, device entities,
hardware entities, firmware generation, or build execution.

## 2. Architectural boundaries

ProjectConfiguration follows the modular monolith architecture and respects
strict module boundaries.

| Module | Responsibility |
|---|---|
| Project | Project identity, structure, lifecycle and immutable project revisions |
| FeatureCatalog | Reusable feature definitions, parameters, dependencies and providers |
| ProjectConfiguration | Project-specific feature selections, values, assignments and validation |
| Device | Logical and physical device identity and lifecycle |
| Hardware | Physical hardware components, capabilities and resources |
| Firmware | Firmware generation |
| Build | Firmware compilation and build execution |

ProjectConfiguration references entities owned by other modules through
identifiers and application contracts. It does not create cross-module Doctrine
associations.

## 3. Domain model

### ProjectFeatureConfiguration

Aggregate root representing one selected feature in a project.

It stores:

- Project identifier.
- Feature definition identifier.
- Configuration schema version.
- Configuration lifecycle status.
- Display position.
- Parameter values.
- Device assignments.
- Creation and modification timestamps.

A project can contain multiple feature configurations.

A feature definition cannot be selected more than once in the same project.

### FeatureParameterValue

Stores a parameter value belonging to a project feature configuration.

The parameter definition remains owned by FeatureCatalog. The configuration
stores its identifier and the project-specific value.

Values are checked against the current parameter definition before they are
saved.

### FeatureDeviceAssignment

Associates a selected feature configuration with a logical device.

It stores:

- Device identifier.
- Assignment role.
- Active state.
- Creation and modification timestamps.

Device existence and project membership are checked through
DeviceReferenceValidatorInterface.

### ConfigurationTemplate

Aggregate root representing a reusable configuration preset.

A template stores:

- Unique template code.
- Name and description.
- Lifecycle status.
- Version number.
- Included feature entries.

Templates do not store project-specific device assignments.

### ConfigurationTemplateFeature

Represents a feature included in a template.

It stores the FeatureCatalog definition identifier, parameter values keyed by
parameter code, and display position.

Parameter codes are used instead of parameter database identifiers so that
templates can resolve parameters against the current FeatureCatalog definitions.

## 4. Configuration lifecycle

Feature configurations use the following statuses:

- DRAFT: editable working configuration.
- VALID: configuration passes validation.
- INVALID: configuration contains blocking validation issues.
- READY: configuration has explicitly been marked ready.

DRAFT and INVALID configurations can be edited.

VALID configurations can be marked READY.

READY configurations must be explicitly reopened before editing.

A configuration must not be marked READY without first passing validation.

Project lifecycle and device lifecycle remain independent.

## 5. Feature selection

FeatureSelectionManagementService coordinates feature selection and removal.

Before selecting a feature, it:

1. Verifies the project reference.
2. Resolves the FeatureCatalog definition.
3. Checks that the feature is selectable.
4. Prevents duplicate selection within the project.
5. Creates and persists ProjectFeatureConfiguration.
6. Copies the current configuration schema version.

Feature definitions are never duplicated in this module.

## 6. Parameter management

FeatureParameterValueManagementService manages project-specific parameter values.

Before saving a value, it:

1. Retrieves the project feature configuration.
2. Checks that the configuration is editable.
3. Resolves the feature definition.
4. Checks the configuration schema version.
5. Resolves the parameter definition.
6. Verifies that the parameter belongs to the selected feature.
7. Validates the supplied value against the parameter definition.
8. Creates or updates the stored parameter value.

Required parameters without explicit values are checked during full
configuration validation. A valid default value may satisfy a required
parameter.

FeatureParameterValidationRules provides reusable validation for supported
parameter data types and validation constraints.

## 7. Compatibility and configuration validation

ProjectFeatureCompatibilityService coordinates feature dependency validation.

FeatureSetCompatibilityValidator checks:

- Missing required features.
- Incompatible feature combinations.
- Missing recommended features.
- Required dependency cycles.

ProjectConfigurationValidationService performs whole-project configuration
validation.

It checks:

- Feature compatibility.
- Configuration schema version consistency.
- Required parameter values.
- Parameter defaults.
- Parameter data type and validation rules.
- Obsolete parameter references.
- Device assignment project membership.

ProjectConfigurationValidationResult contains compatibility and configuration
issues.

Blocking issues prevent a configuration from being considered valid.

## 8. Configuration lifecycle service

ProjectConfigurationLifecycleService coordinates validation and lifecycle
transitions.

It provides:

- Validation and lifecycle synchronization.
- Explicit transition to READY.
- Reopening a configuration.

READY configurations are not automatically modified during validation.

Lifecycle transitions are enforced by the domain aggregate.

## 9. Wizard application layer

ProjectConfigurationWizardService provides a unified application entry point
for the configuration wizard.

It delegates operations to the dedicated management services.

Supported operations include:

- Loading wizard state.
- Selecting and removing features.
- Setting and removing parameter values.
- Assigning and removing devices.
- Changing device assignment roles.
- Activating and deactivating assignments.
- Validating project configuration.
- Marking configurations READY.
- Reopening configurations.

ProjectConfigurationWizardState is a read-only DTO used to provide the
wizard's current configuration state and optional validation result.

The wizard application layer does not own the Project or Device user
interfaces. Integration with those modules is completed through their
application contracts when the modules are implemented.

## 10. Templates and presets

ConfigurationTemplateManagementService manages reusable templates.

Template lifecycle:

- DRAFT: editable.
- ACTIVE: available for application.
- ARCHIVED: no longer selectable.

Only active templates can be applied.

Before activation or application, the service resolves every feature and
parameter reference against FeatureCatalog.

Applying a template:

1. Checks that the template is active.
2. Resolves and validates every feature.
3. Resolves and validates every supplied parameter value.
4. Creates ordinary project feature configurations.
5. Applies parameter values through the existing parameter management service.
6. Returns the created configuration identifiers.

Device assignments are intentionally excluded because devices are specific
to individual projects.

Template application uses a Doctrine transaction so that a failed application
does not leave a partially applied template.

A new template version is created as a separate editable draft. The active
template remains unchanged.

## 11. Persistence

ProjectConfiguration entities are mapped using Doctrine attributes.

The module uses the Doctrine repository implementation for
ProjectFeatureConfiguration and ConfigurationTemplate.

The database tables include:

- project_feature_configuration
- feature_parameter_value
- feature_device_assignment
- configuration_template
- configuration_template_feature

Internal relationships use Doctrine foreign keys.

References to Project, FeatureCatalog and Device entities remain external
identifiers. Cross-module foreign keys are not introduced.

## 12. External integration contracts

The module defines:

- ProjectReferenceValidatorInterface
- DeviceReferenceValidatorInterface

These contracts isolate ProjectConfiguration from the internal implementation
of the Project and Device modules.

Their concrete adapters must be implemented when the owning modules exist.

No placeholder implementations should be registered.

## 13. Security and reliability

Application services enforce domain operations through dedicated management
services and aggregate methods.

Parameter values are validated before persistence.

Template feature and parameter references are revalidated before activation
and application.

Template application is transactional.

Cross-module ownership is preserved through application contracts rather than
direct entity dependencies.

## 14. Testing

Automated tests are maintained under:

tests/Modules/ProjectConfiguration/

The module test suite covers domain entities, validation rules and application
behavior.

The test suite was executed successfully with PHPUnit 11.

## 15. Future integration

The following integrations remain dependent on modules that have not yet been
implemented:

- ProjectReferenceValidatorInterface adapter.
- DeviceReferenceValidatorInterface adapter.
- Project creation and editing wizard integration.
- Device selection integration.

These integrations must be completed after the Project and Device modules
are implemented.

## 16. Maintenance rules

- Do not duplicate FeatureCatalog definitions.
- Do not introduce Doctrine associations to entities owned by other modules.
- Do not make device lifecycle dependent on project lifecycle.
- Do not store project-specific device assignments in reusable templates.
- Do not modify READY configurations without reopening them.
- Do not apply templates without validating their current FeatureCatalog
  references.
- Preserve strict module boundaries.
