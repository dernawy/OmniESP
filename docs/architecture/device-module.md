# Device Module

## 1. Purpose

The Device module manages logical devices belonging to an OmniESP project.

It provides the application with a consistent way to create, identify, rename, activate, deactivate, and archive project devices.

The module is designed for projects containing multiple logical devices.

## 2. Responsibilities

The Device module owns:

- Device identity.
- Device name.
- Device-to-project association.
- Device lifecycle status.
- Device persistence and repository operations.
- Device administration workflows.
- Validation of device references used by other modules.

The Device module does not own:

- Project identity or project lifecycle.
- Feature definitions and reusable feature metadata.
- Project feature configuration and parameter values.
- Physical hardware catalog definitions.
- Hardware resource allocation.
- Firmware generation.
- Build execution.
- Deployment operations.

These responsibilities remain within their respective modules.

## 3. Domain Model

### 3.1 Device entity

Namespace:

`App\Modules\Device\Domain\Entity`

Entity:

`Device`

Database table:

`devices`

The entity contains:

| Property | Description |
|---|---|
| id | UUID identifier |
| projectId | UUID of the owning project |
| name | Device name |
| status | Device lifecycle status |
| createdAt | Creation timestamp |
| updatedAt | Last modification timestamp |

A device is created through:

`Device::create(string $projectId, DeviceName $name)`

The factory validates the project identifier and creates a new UUIDv7 identifier.

### 3.2 DeviceName value object

Namespace:

`App\Modules\Device\Domain\ValueObject`

The `DeviceName` value object:

- Trims surrounding whitespace.
- Rejects empty names.
- Validates UTF-8.
- Limits names to 120 characters.
- Provides value comparison and string conversion.

### 3.3 Device lifecycle

Namespace:

`App\Modules\Device\Domain\Enum`

Enum:

`DeviceStatus`

Supported statuses:

| Status | Meaning |
|---|---|
| DRAFT | Newly created device |
| ACTIVE | Device can receive project configuration assignments |
| INACTIVE | Temporarily inactive device |
| ARCHIVED | Permanently archived device |

Supported transitions:

- DRAFT → ACTIVE
- DRAFT → ARCHIVED
- ACTIVE → INACTIVE
- ACTIVE → ARCHIVED
- INACTIVE → ACTIVE
- INACTIVE → ARCHIVED

Archived devices cannot be reactivated or edited.

Only ACTIVE devices can receive ProjectConfiguration device assignments.

## 4. Application Layer

### 4.1 DeviceRepositoryInterface

Namespace:

`App\Modules\Device\Domain\Repository`

The repository contract provides:

- `findById()`
- `findByIdAndProject()`
- `findByProject()`
- `findActiveByProject()`
- `findAllOrderedByCreatedAt()`
- `save()`
- `remove()`

### 4.2 DeviceManagementService

Namespace:

`App\Modules\Device\Application\Service`

The application service provides:

- Device creation.
- Device retrieval.
- Project-scoped device retrieval.
- Project device listing.
- Active device listing.
- Device renaming.
- Device activation.
- Device deactivation.
- Device archiving.

The service validates project identifiers and uses the project reference validator before creating devices.

## 5. Cross-Module Integration

The Device module integrates with Project and ProjectConfiguration through application contracts and infrastructure adapters.

### 5.1 Device → Project

Contract:

`Device\Application\Contract\ProjectReferenceValidatorInterface`

Adapter:

`Device\Infrastructure\Integration\Project\ProjectReferenceValidator`

The adapter uses `ProjectRepositoryInterface` to verify that the referenced project exists.

The Device module does not directly own or modify Project entities.

### 5.2 ProjectConfiguration → Device

Contract:

`ProjectConfiguration\Application\Contract\DeviceReferenceValidatorInterface`

Adapter:

`Device\Infrastructure\Integration\ProjectConfiguration\DeviceReferenceValidator`

The adapter verifies that:

1. The device exists.
2. The device belongs to the requested project.
3. The device is ACTIVE.

This prevents invalid or inactive devices from receiving feature configuration assignments.

### 5.3 ProjectConfiguration ownership

ProjectConfiguration remains responsible for:

- Feature-to-device assignments.
- Assignment roles.
- Assignment activation.
- Configuration validation.

Device provides the device reference and lifecycle validation required by ProjectConfiguration.

## 6. Persistence

Doctrine ORM attribute mapping is used directly on the Device entity.

Mapping directory:

`src/Modules/Device/Domain/Entity`

Repository implementation:

`src/Modules/Device/Infrastructure/Persistence/Doctrine/Repository/DoctrineDeviceRepository.php`

Database table:

`devices`

The table contains the device identifier, project identifier, name, status, and timestamps.

The repository supports project-scoped retrieval and global administration listing.

## 7. Administration Interface

Device administration is integrated into the central Admin module.

Controller:

`src/Modules/Admin/Presentation/Controller/DeviceAdminController.php`

Templates:

`templates/modules/admin/device/`

Stylesheets:

`assets/styles/modules/admin/device/`

JavaScript:

`assets/controllers/device-admin-actions.js`

Administration capabilities include:

- Listing devices.
- Viewing device details.
- Creating devices for existing projects.
- Renaming devices.
- Activating devices.
- Deactivating devices.
- Archiving devices.

Administrative routes are protected by `ROLE_ADMIN`.

State-changing operations use CSRF protection.

Destructive actions use external JavaScript confirmation handling rather than inline JavaScript in Twig templates.

## 8. Security and Validation

The module applies the following protections:

- UUID validation for project and device identifiers.
- Project existence validation before device creation.
- Project ownership validation when retrieving a device by project.
- Lifecycle transition validation in the domain entity.
- ACTIVE status validation before configuration assignment.
- CSRF validation for administrative mutations.
- `ROLE_ADMIN` protection for administrative routes.
- Expected domain and validation exceptions are handled without exposing internal implementation details.

## 9. Testing

The Device module tests cover:

- Device entity behavior.
- DeviceName validation.
- DeviceManagementService operations.
- Project reference validation.
- ProjectConfiguration device reference validation.
- Doctrine repository operations.

The module must continue to be tested alongside Project and ProjectConfiguration whenever cross-module contracts or lifecycle behavior change.

## 10. Architectural Boundaries

The Device module is responsible for logical device identity and lifecycle.

It does not replace the Hardware module or ProjectConfiguration module.

The separation is intentional:

- Project owns the project.
- Device owns logical devices within a project.
- ProjectConfiguration owns feature assignments to devices.
- Hardware owns hardware definitions and resources.
- Firmware owns firmware generation.
- Build owns compilation.
- Deployment owns deployment operations.

This separation preserves the modular monolith architecture and allows each module to evolve independently.
