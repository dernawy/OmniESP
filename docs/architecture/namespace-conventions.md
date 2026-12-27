# OmniESP — PHP Namespace and Autoloading Conventions

## 1. Purpose

This document defines the PHP namespace and autoloading conventions used
throughout OmniESP.

## 2. Composer Autoloading

The project uses the existing Composer PSR-4 mapping:

    App\ => src/

This means that the namespace prefix App\ corresponds to the src/ directory.

The existing mapping must be preserved unless an explicit architecture
decision requires a change.

## 3. Shared Namespaces

Shared code uses the following namespace structure:

| Directory | Namespace |
|---|---|
| src/Shared/Domain/ | App\Shared\Domain |
| src/Shared/Application/ | App\Shared\Application |
| src/Shared/Infrastructure/ | App\Shared\Infrastructure |

## 4. Module Namespaces

Every module uses the namespace prefix:

    App\Modules\ModuleName\

For example, the User module uses:

| Directory | Namespace |
|---|---|
| Domain/ | App\Modules\User\Domain |
| Application/ | App\Modules\User\Application |
| Infrastructure/ | App\Modules\User\Infrastructure |
| Presentation/ | App\Modules\User\Presentation |

Other modules follow the same convention.

## 5. PHP File Naming

- PHP class names use PascalCase.
- PHP filenames match their class names.
- One primary class per PHP file is preferred.
- Namespace declarations must match the directory structure.
- Use strict_types=1 in newly created PHP files where appropriate.

Example:

    <?php

    declare(strict_types=1);

    namespace App\Modules\User\Domain;

    /**
     * Represents a domain concept owned by the User module.
     */
    final class Example
    {
    }

The example is illustrative and is not a class that should be created
without a concrete requirement.

## 6. Module Internal Layers

### Domain

Contains business concepts, rules, value objects, and domain contracts.

It must not depend on Symfony HTTP or infrastructure implementations.

### Application

Contains use cases and application-level orchestration.

It may depend on domain contracts and explicitly permitted shared contracts.

### Infrastructure

Contains technical implementations such as Doctrine persistence,
filesystem access, and external adapters.

### Presentation

Contains HTTP-facing components such as controllers and forms when they
belong to the module.

## 7. Shared Code Restrictions

Shared code must be genuinely reusable and independent of one module's
business rules.

Do not move module-specific functionality into Shared merely to make it
accessible from another module.

## 8. Autoloading and Service Discovery

The existing Symfony service configuration discovers classes under src/.

Module classes must use the App\ namespace.

A class must be registered as a Symfony service only when it is intended
to participate in the service container.

Do not register domain entities as services.

## 9. Doctrine Mapping

The current Doctrine mapping covers src/Entity/.

Module-owned Doctrine entities will require explicit mapping configuration
when the first persistent module is implemented.

Doctrine mapping changes must be tested and documented.

## 10. Changes

Changes to namespace prefixes or module directory conventions require
documentation updates and verification of Composer autoloading.
