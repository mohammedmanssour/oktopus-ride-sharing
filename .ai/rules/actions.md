---
paths:
  - '**/Actions/**'
---

# Actions

## Actions accept and return Data objects
Actions speak Data objects, not arrays and not Requests. An input payload reaches `handle()` as a Data object (built with the `MohammedManssour\DTO\Concerns\AsDTO` trait), and `handle()` returns a Data object, a model, or a framework value object such as Sanctum's `NewAccessToken` — never a raw array, and never the `Request`. Models and simple values are passed directly; see [[pass-models-and-simple-values-directly-data-objects-are-for-payloads]].

```php
class CreateProduct
{
    public function handle(ProductData $data): Product { /* ... */ }
}
```

Data objects live in `app/Data/` (main app) or `Modules/{Module}/Data/` (modules), named `{Thing}Data` — `ProductData`, `BalanceData`.

Build them with the named constructors, never `new`: `fromRequest()`, `fromArray()`, `fromModel()`, `fromCollection()`, or `from()` when the source varies. Declare real property types — the trait casts to them, including nested Data objects and backed enums. Use `#[MapInto(WalletData::class)]` on an `array` property to cast each item, and a `set{Property}()` method when a value needs custom parsing (e.g. `Carbon::parse()`).

Check presence with the trait's `$data->isset('key')`, not PHP's `isset()` — the trait distinguishes "explicitly null" from "never initialized".

See [[every-formrequest-exposes-todto]] and [[wrap-multi-step-controller-work-in-an-action]].

## Pass models and simple values directly; Data objects are for payloads
Pass a model, enum or scalar to `handle()` as its own parameter: `GrantRole::make()->handle($user, Role::Rider)`. Do not wrap them in a Data object. Use a `{Thing}Data` object only for an input payload, and keep the model as a separate parameter: `handle(User $user, ProfileData $data)`.

## Actions never dispatch events
An Action must not dispatch events (`event()`, `Event::dispatch()`, `SomeEvent::dispatch()`). The caller, usually the controller, dispatches the event after the Action returns: `$user = RegisterUser::make()->handle($request->toDTO()); event(new Registered($user));`. Assert the event in the controller feature test, not in the Action test. For an admin action the controller hands the Action to `AuditAdminAction`, which dispatches the `AdminAction` event after the Action returns (docs/adr/0005-admin-actions-audited-inside-the-transaction.md); the Action still dispatches nothing.

## Actions use only AsObject and AsFake
An Action uses the `AsObject` and `AsFake` traits and nothing else from laravel-actions. A listener, job, command or controller is its own class that calls the Action: see [[a-listener-is-a-thin-adapter-around-an-action]]. `tests/Unit/Architecture/ActionsUseOnlyObjectAndFakeTest.php` enforces it.
