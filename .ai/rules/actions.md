---
paths:
  - '**/Actions/**'
---

# Actions

## Actions accept and return Data objects
Actions speak Data objects, not arrays and not Requests. `handle()` takes a Data object (built with the `MohammedManssour\DTO\Concerns\AsDTO` trait) and returns a Data object or a model — never a raw array, and never the `Request`.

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
