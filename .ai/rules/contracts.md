---
paths:
  - '**/Contracts/**'
  - '**/Models/**'
---

# Contracts

## A capability is an interface in the module that consumes it
When a module needs something from other modules' models (audit values, search fields), it defines an interface in its own `Contracts/` folder, and each model implements it. Type the consumer's parameters with the interface, intersected with `Model` when it needs Eloquent: `Model&Auditable $record`.

## Name it the Laravel way
Name the method after Laravel's own pattern, `to{Purpose}Array()` like `toArray()` and Scout's `toSearchableArray()`: `toAuditableArray()`. Use Laravel's words for model state where they fit: `original` and `changes`, like `getOriginal()` and `getChanges()`.
