# OmniESP — Development Workflow

## 1. Purpose

This document defines the implementation workflow used to develop OmniESP.

The goal is to maintain a consistent, documented, testable, and incremental
development process.

## 2. Implementation Principles

- Implement one coherent step at a time.
- Preserve the approved architecture.
- Avoid unnecessary dependencies.
- Prefer free-of-charge and self-hosted tools.
- Do not introduce features outside the agreed scope without discussion.
- Avoid unnecessary refactoring of already validated code.
- Do not create unused classes, services, or directories.

## 3. Implementation Sequence

For each feature:

1. Explain the objective.
2. Identify the owning module.
3. Explain dependencies and integration points.
4. Identify files to create or modify.
5. Document architecture or data-model changes.
6. Implement the complete functionality.
7. Document the code.
8. Add or update automated tests.
9. Execute relevant validation commands.
10. Explain expected results.
11. Update the documentation.

## 4. Code Delivery Requirements

Every implementation instruction must identify:

- Exact file path.
- Whether the file is new or modified.
- Complete code or precise modifications.
- Required imports.
- Dependencies and configuration.
- Commands to execute.
- Tests to run.

Code must not be delivered as disconnected fragments without explaining
where and how they integrate.

## 5. PHP Quality

Use:

- Strict types where appropriate.
- Explicit types for parameters and return values.
- Dependency injection.
- Small, cohesive classes.
- Clear exception handling.
- Appropriate PHPDoc.
- Symfony and Doctrine conventions.

Avoid unnecessary static service access and hidden dependencies.

## 6. JavaScript Quality

JavaScript functions must be documented with detailed JSDoc.

Use clear separation between:

- Initialization.
- User interactions.
- Data validation.
- HTTP requests.
- Rendering.
- Error handling.

Avoid unnecessary global variables.

Asynchronous operations must handle failures explicitly.

## 7. Database Changes

Every database change must include:

- Entity or mapping documentation.
- Migration.
- Relationship and constraint explanation.
- Migration execution command.
- Verification procedure.
- Relevant tests.

Never modify an existing production schema manually without a migration.

## 8. Testing

Use PHPUnit for automated tests.

Add tests according to the behavior being implemented.

Where applicable, test:

- Normal behavior.
- Invalid input.
- Boundary conditions.
- Authorization.
- Data integrity.
- Failure handling.

## 9. Validation Commands

Use the relevant commands during development:

    php bin/console lint:container
    php bin/console lint:yaml config
    php bin/console debug:router
    php bin/console doctrine:schema:validate
    php bin/phpunit

Not every command applies to every implementation step.

## 10. Completion Criteria

A feature is complete only when:

- Its agreed behavior is implemented.
- Its code is documented.
- Its tests pass.
- Relevant configuration is validated.
- Documentation reflects actual behavior.
- No known integration issue remains unexplained.
