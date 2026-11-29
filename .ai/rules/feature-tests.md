---
paths:
  - '**/Tests/Feature/**'
---

# Feature tests

## Reuse the test helpers in Modules/Users/Tests/Support
Before writing setup code for logins or requests, check `Modules/Users/Tests/Support/`:

- `HasTestUser`: `$this->user()` creates one user and logs it in with `Sanctum::actingAs()`.
- `StartsNextRequest`: `$this->startNextRequest()` drops the session and the resolved auth guards, so the next request in the same test authenticates again, as a real client does. Call it between two requests that must each do the full auth work.

## Count queries per request with a fresh token
A query-count test compares two requests. Make both do the same auth work:

- Call `startNextRequest()` before each counted request.
- Give each counted request its own new token. Sanctum writes `last_used_at` once per token, so a reused token makes the second request one query shorter.

`Modules/Cities/Tests/Feature/Http/Controllers/CitiesControllerTest.php` (`countQueries()`) does both.
