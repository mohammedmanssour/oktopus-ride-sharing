# The audit log is our own table, not spatie/laravel-activitylog

ADR 0002 prefers an established package over building from scratch, yet the audit log is our own `AuditEntry` model, migration and listener. spatie/laravel-activitylog v5 was the candidate: its columns match an audit entry and its inserts join the open transaction, which step 05 needs. But none of our admin actions fits its `LogsActivity` trait: `GrantRole` writes with `insertOrIgnore` (no model events), and a city update saves a city and creates a tariff, which the trait would log as two entries for one admin action. That leaves only its manual `activity()` builder — one insert — while we would still have to edit its migration (no `updated_at`), forbid its `activitylog:clean` command (a delete path that bypasses model guards), and check its causer resolver under Octane. Our own table is one migration, one append-only model and one listener.

## Considered Options

- **spatie/laravel-activitylog v5 with a custom model.** Rejected: we would use only its builder and work around it in three places.
- **The after-response activity log from an earlier project.** Rejected: it logs in `terminate()`, so it can never move inside the transaction in step 05, and it treats a 2xx status as proof that a change happened.
