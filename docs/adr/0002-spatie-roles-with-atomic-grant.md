# Roles use spatie/laravel-permission, but grants bypass `assignRole()`

We store and read roles with spatie/laravel-permission (its tables, `hasRole()`, its `role:` middleware) and use none of its permission features. A role grant must be one atomic statement, and granting a role twice must not be an error, even when two grants race. Spatie's `assignRole()` reads the current roles and then attaches the missing ones, so two parallel grants of the same role throw a unique-constraint exception. Our `GrantRole` action therefore writes with a single `insertOrIgnore` on the `model_has_roles` primary key, and app code never calls `assignRole()`.

## Considered Options

- **A hand-rolled `user_roles` table.** About as small, with no dependency. Rejected: the project prefers an established package over building from scratch.
- **laratrust.** Its cross-request role cache is on by default in production, which breaks "a role change takes effect on the next request" unless the cache is shared or disabled.
- **bouncer.** Its singleton cache keeps roles across requests in one Octane worker, and its assignment table has no unique index.
