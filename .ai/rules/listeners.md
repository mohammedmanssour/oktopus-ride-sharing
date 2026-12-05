---
paths:
  - '**/Listeners/**'
---

# Listeners

## A listener is a thin adapter around an Action
A listener reads the event and calls an Action with plain values; the business logic lives in the Action. The listener keeps only what belongs to being a listener: picking values off the event, and listener-only failure handling such as reporting and swallowing an error.

```php
public function handle(AdminAction $event): void
{
    RecordAuditEntry::make()->handle($event->admin, $event->action(), $event->record, $event->changes, $event->original);
}
```

Exception — one notification: a listener whose whole job is to send one notification sends it directly, with no Action: `$application->user->notify(new DriverApplicationDecidedNotification($application));`. See `NotifyApplicantOfDecision`.

The Action uses only `AsObject` and `AsFake`; the listener is its own class in `Modules/{Module}/Listeners/`. `tests/Unit/Architecture/ActionsUseOnlyObjectAndFakeTest.php` enforces the trait half.

## A listener on an admin action event runs after the commit when it reaches outside
`AdminAction` events are dispatched inside the admin change's transaction (docs/adr/0005-admin-actions-audited-inside-the-transaction.md), so a sync listener runs before the commit and its work can still roll back. A listener that only writes to the database may run there, as `RecordAdminAction` does. A listener that sends email, calls an outside service or queues a job waits for the commit, so it never acts on a change that rolls back:

- A sync listener implements `Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit`.
- A queued listener implements `Illuminate\Contracts\Queue\ShouldQueueAfterCommit` (it extends `ShouldQueue`). Laravel queues a `ShouldQueue` listener when the event fires and ignores `ShouldHandleEventsAfterCommit` on it. See `NotifyApplicantOfDecision`.
