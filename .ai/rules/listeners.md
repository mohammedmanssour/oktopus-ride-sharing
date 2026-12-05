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

The Action uses only `AsObject` and `AsFake`; the listener is its own class in `Modules/{Module}/Listeners/`. `tests/Unit/Architecture/ActionsUseOnlyObjectAndFakeTest.php` enforces the trait half.
