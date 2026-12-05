# The driver status is an insert-only history, guarded by the row it replaces

The app keeps the full history of a driver's status: from time X, the driver was offline, online or busy. Each change adds a row to `driver_status_changes`; no row is changed or removed, and the newest row is the current status (`latestOfMany()`). A driver with no row is offline. To stop two parallel changes for one driver (an accept and a go-offline, or two accepts) from both reading "online" and both writing, each new row stores `previous_id`, the row it replaces, under a unique index; a driver's first row is guarded by a partial unique index on `user_id` where `previous_id` is null. The second insert fails with a unique violation and the app returns a clear conflict error. No lock is taken, so step 16 keeps "one statement decides".

## Considered Options

- **A current status row per driver, changed with a conditional update, plus a separate history table.** Rejected: two tables that must agree, and the history becomes a copy of what the current row already says.
- **History only, with a lock on the driver's `users` row before the read.** Rejected: parallel requests wait for the lock under load, against step 16's "no row lock with a wait".

## Consequences

- Every status change, in Drivers and later in Trips (mark busy, release to online), must read the newest row and insert with its id as `previous_id`. A write that skips this bypasses the race protection.
- A repeated request that changes nothing (go online when online) inserts no row, so it cannot conflict.
