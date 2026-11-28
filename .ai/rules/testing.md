---
paths:
  - '**/*RequestTest.php'
---

# Testing

## Test FormRequests with form-request-tester
Test FormRequests in isolation with `mohammedmanssour/form-request-tester` — never by hitting a route. Name the file `{RequestName}Test.php` (`StoreProductRequestTest.php`) so this rule is found.

Put the test in `Modules/{Module}/Tests/Unit/Http/Requests/`. Add the trait, then chain:

```php
use MohammedManssour\FormRequestTester\TestsFormRequests;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class StoreProductRequestTest extends TestCase
{
    use TestsFormRequests;

    #[Test]
    public function requires_a_title(): void
    {
        $this->formRequest(StoreProductRequest::class)
            ->post(['content' => 'body'])
            ->assertAuthorized()
            ->assertValidationFailed()
            ->assertValidationErrors(['title'])
            ->assertValidationErrorsMissing(['content']);
    }
}
```

Use a `#[DataProvider]` for the invalid cases, as `Modules/Users/Tests/Unit/Http/Requests/LoginRequestTest.php` does.

Assertions: `assertValidationPassed`, `assertValidationFailed`, `assertValidationErrors`, `assertValidationErrorsMissing`, `assertValidationMessages`, `assertValidationData`, `assertValidationDataMissing`, `assertAuthorized`, `assertNotAuthorized`.

Two traps — the README is wrong on both, verified against the installed source:
- There is no `patch()` helper. Only `get()`, `post()`, `put()`, `delete()` exist. For PATCH use `->method('patch', $data)`.
- There is no `actingAs()` on the tester. Its user resolver calls `auth()->user()`, so authenticate with Laravel's own `$this->actingAs($user)` on the test case *before* calling `formRequest()`.

Use `withRoute('products/1')` or `addRouteParameter('product', 1)` when rules or `authorize()` read route parameters.

Cover the `toDTO()` mapping too — assert the returned Data object carries the right values and types. See [[every-formrequest-exposes-todto]].
