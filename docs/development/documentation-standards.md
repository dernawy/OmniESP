# OmniESP — Documentation Standards

## 1. General Rule

Documentation is part of the implementation, not an optional activity.

Every created or modified code file must contain appropriate documentation.

Documentation must explain the actual behavior, responsibilities, and
constraints of the implementation.

## 2. PHP Documentation

### 2.1 Classes

Every PHP class must have a class-level PHPDoc describing:

- Its purpose.
- Its responsibilities.
- Its module ownership.
- Important dependencies or constraints.

### 2.2 Methods

Every public method and every non-trivial internal method must document:

- Its purpose and behavior.
- Parameters and their meaning.
- Return value.
- Exceptions that may be thrown.
- Important side effects.
- Relevant validation or security behavior.

Use PHPDoc annotations such as:

- @param
- @return
- @throws

Native PHP types must be used wherever appropriate.

### 2.3 Properties

Document properties when their purpose, constraints, lifecycle, or ownership
is not immediately clear.

Doctrine entities must document important relationships, constraints,
lifecycle callbacks, and persistence behavior.

## 3. JavaScript Documentation

Every JavaScript function must have detailed JSDoc.

Documentation must explain:

- Function purpose.
- Parameters and expected types.
- Return value and type.
- Asynchronous behavior.
- Browser APIs used.
- Events handled.
- Validation performed.
- Error handling.
- Important side effects.

Event handlers, callbacks, anonymous functions, and helper functions are
included.

## 4. Twig Documentation

Twig templates must document:

- Their purpose.
- Expected variables.
- Required routes.
- Important component relationships.
- Interactive behavior where applicable.

Complex macros and reusable template components must explain their inputs
and outputs.

## 5. CSS Documentation

CSS documentation must explain non-obvious layout decisions and the
components or pages affected.

Avoid comments that merely repeat CSS property names.

## 6. Configuration Documentation

Configuration files must document non-obvious settings and their effects.

Security-sensitive configuration must explain its purpose without exposing
secrets.

## 7. Database Documentation

Document:

- Entity responsibilities.
- Relationships.
- Unique constraints.
- Foreign keys.
- Indexes.
- Lifecycle callbacks.
- Migration effects.
- Data integrity requirements.

## 8. Tests

Tests must describe the behavior they verify.

Test names should express expected behavior rather than implementation details.

## 9. Documentation Quality

Documentation must be:

- Accurate.
- Maintained.
- Consistent with the source code.
- Understandable without reading the implementation first.

Do not document planned behavior as already implemented.
