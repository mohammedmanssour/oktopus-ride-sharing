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

## An outside service is an interface in the module that uses it
When a module calls an outside service (a maps provider, a payment provider), it defines the interface in its own `Contracts/` folder and puts the adapters in a folder named for the job: `Modules/Trips/Contracts/MapsProvider` with `Modules/Trips/Maps/OsrmMapsProvider`, `GoogleMapsProvider` and `FakeMapsProvider`. The module's service provider binds the interface to the adapter that configuration names, and fails on an unknown name. When the interface has a cache, the binding wraps that adapter in it, as `Modules/Trips/Maps/CachedMapsProvider` wraps the maps provider. Tests put the fake in the container behind the same wrapper, as `Modules/Trips/Tests/Support/FakesMapsProvider` does.
