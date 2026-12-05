# Admin actions are audited inside their transaction, in a savepoint

The admin change matters more than its audit entry, but an entry must never describe a change that did not commit, and a committed change should not lose its entry to a crash between two writes. So `Modules/Audit/Support/AuditAdminAction` wraps each admin action (an Execute Around wrapper, set up through `setOriginalUsing()`, `setChangesUsing()` and `makeEventUsing()`): in one transaction it locks the record, reads the values before, runs the Action, reads the values after, and dispatches the `AdminAction` event. The event no longer waits for the commit, so the sync `RecordAdminAction` listener writes the entry inside the transaction, in a nested `DB::transaction` (a savepoint) whose failure is reported and swallowed: a failed insert leaves the change and no entry. A bug that stops the values from being read is not swallowed: it rolls the change back, so a developer sees it. The Actions stay free of audit code, and `GrantAdminCommand` keeps calling `GrantRole` with no entry. The row lock means two admins acting at once leave one entry per real change.

## Considered Options

- **The after-commit listener from step 04.** Rejected: a crash or failure between the commit and the listener leaves a change with no entry.
- **One transaction with no savepoint, so a failed audit write rolls the change back.** Rejected: the audit log is not worth blocking an admin for; this system is not sensitive enough.
- **A recorder interface called from inside each Action.** Rejected: an Action does its change and nothing else; audit is the caller's concern.
- **A transaction carried in Laravel `Context`, as Go carries one in `ctx`.** Rejected: the database connection already holds the open transaction, and every query on it joins; `Context` is for log and job data.

## Consequences

Every listener on an `AdminAction` event runs inside the transaction unless it says otherwise. A listener that sends email, calls an outside service or queues a job must wait for the commit, or it acts on a change that can still roll back. A sync listener implements `ShouldHandleEventsAfterCommit`. A queued listener implements `ShouldQueueAfterCommit` instead: Laravel queues a `ShouldQueue` listener at once and ignores `ShouldHandleEventsAfterCommit` on it.
