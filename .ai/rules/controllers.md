---
paths:
  - '**/Http/Controllers/**'
---

# Controllers

## A resource controller has a plural name
Name a controller for a resource in the plural, even when the route is a singular resource: `CitiesController`, `UsersController`, `DriverApplicationsController` (for `driver-application`). A controller for one action is named for that action: `LoginController`, `GrantAdminController`.

## A controller has only the standard resource methods
A controller method is one of `index`, `create`, `store`, `show`, `edit`, `update`, `destroy`, or `__invoke` for a single-action controller. No other public methods, such as `approve()` or `reject()`. When an action does not fit a resource method, make the action's result a resource of its own and `store` it: approving a driver application is `DriverApplicationApprovalsController@store` (`POST driver-applications/{driverApplication}/approvals`), rejecting it is `DriverApplicationRejectionsController@store`.

## Wrap multi-step controller work in an Action
A controller method must do at most one thing. The moment it needs a second step — e.g. save the model AND upload an image, create a record AND grant it a role, update AND recalculate totals — move the whole sequence into a `lorisleiva/laravel-actions` Action and have the controller call it once.

The controller keeps only: validation (FormRequest), authorization, calling the Action, dispatching events, returning the response. No orchestration, no transactions, no other side effects in the controller.

Actions never dispatch events, so the controller dispatches them after the Action returns. This is the one second step a controller may take:

```php
$user = RegisterUser::make()->handle($request->toDTO());
event(new Registered($user));
```

See [[actions-never-dispatch-events]].

Exception — an admin action: the controller does not call the Action and dispatch the event. It calls `Modules\Audit\Support\AuditAdminAction` once, with the Action in `watch()`; the wrapper holds the transaction, runs the Action and dispatches the `AdminAction` event (docs/adr/0005-admin-actions-audited-inside-the-transaction.md). See `GrantAdminController`.

Actions live in `app/Actions/` (main app) or `Modules/{Module}/Actions/` (modules). Name them for the job: `CreateProduct`, not `ProductAction`. Test the Action directly; the controller test then only checks wiring.

Always invoke an Action with `make()` then `handle()`:

```php
CreateProduct::make()->handle($request->toDTO());
```

Pass a Data object, never `$request`, `$request->validated()`, or a loose array — the FormRequest's `toDTO()` builds it. The one exception is a request with one plain value: pass `$request->validated('key')` as a scalar (see the Requests rules). See [[every-formrequest-exposes-todto]] and [[actions-accept-and-return-data-objects]].

`make()` resolves the Action through the container, so constructor dependencies are injected. Do not use `new CreateProduct`, and do not use the `::run()` shorthand — one form everywhere keeps Actions greppable.

A single-step method does not need an Action — `Product::create($request->toDTO()->toArray())` and return is fine. The `toDTO()` rule still holds; only the Action is optional.
