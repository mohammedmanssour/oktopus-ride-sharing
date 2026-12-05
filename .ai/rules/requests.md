---
paths:
  - '**/Http/Requests/**'
---

# Requests

## Every FormRequest exposes toDTO()
Every FormRequest must expose a `toDTO()` method that hands back a Data object built with `fromRequest($this)`:

```php
use Modules\Catalog\Data\ProductData;

class StoreProductRequest extends FormRequest
{
    public function rules(): array { /* ... */ }

    public function toDTO(): ProductData
    {
        return ProductData::fromRequest($this);
    }
}
```

`fromRequest()` reads `validated()`, so only validated keys reach the DTO. It falls back to `all()` only when the request has no validation; pass `true` as the second argument to force `all()` — do not do this without a reason.

Exception — one plain value: a request that validates a single scalar (a reason, a code) needs no Data object and no `toDTO()`. The controller reads the value with `$request->validated('key')` and passes it to the Action as a scalar. See `RejectDriverApplicationRequest`.

Type the return value with the concrete Data class, never `mixed` or an array. `toDTO()` maps only — no queries, no defaults that belong in `prepareForValidation()`, no side effects.

Test the request — validation, authorization, and the `toDTO()` mapping — with `mohammedmanssour/form-request-tester`. See [[test-formrequests-with-form-request-tester]].

See [[wrap-multi-step-controller-work-in-an-action]] and [[actions-accept-and-return-data-objects]].
