---
paths:
  - '**/routes/**'
---

# Routes

## Admin routes live in routes/admin.api.php behind the admin-panel group
A module's admin-panel routes go in `Modules/{Module}/routes/admin.api.php`, never in `routes/api.php`. The module's `RouteServiceProvider` maps that file with the `api` middleware, the `api/admin` prefix and the `admin.` name prefix, so the file itself writes neither:

```php
protected function mapAdminApiRoutes(): void
{
    Route::middleware('api')
        ->prefix('api/admin')
        ->name('admin.')
        ->group(module_path('Cities', 'routes/admin.api.php'));
}
```

Put every guarded route inside the `admin-panel` middleware group. It holds `auth:sanctum`, `channel:admin-panel` and `role:admin,sanctum`, registered once in `UsersServiceProvider` (see docs/adr/0001-channel-bound-credentials.md). Use the group, not the three middlewares one by one:

```php
Route::middleware('admin-panel')->group(function () {
    Route::post('cities', [CitiesController::class, 'store'])->name('cities.store');
});
```

The admin login (`POST api/admin/login`) is the one admin route outside the group.

## Driver routes live in routes/driver.api.php behind the driver-app group
A module's driver-app routes go in `Modules/{Module}/routes/driver.api.php`, never in `routes/api.php`. The module's `RouteServiceProvider` maps that file with the `api` middleware, the `api/driver` prefix and the `driver.` name prefix, so the file itself writes neither:

```php
protected function mapDriverApiRoutes(): void
{
    Route::middleware('api')
        ->prefix('api/driver')
        ->name('driver.')
        ->group(module_path('Drivers', 'routes/driver.api.php'));
}
```

Put every guarded route inside the `driver-app` middleware group. It holds `auth:sanctum`, `channel:driver-app` and `role:driver,sanctum`, registered once in `UsersServiceProvider` (see docs/adr/0001-channel-bound-credentials.md). Use the group, not the three middlewares one by one:

```php
Route::middleware('driver-app')->group(function () {
    Route::post('online', [DriverOnlineStatusesController::class, 'store'])->name('online.store');
});
```

The driver login (`POST api/driver/login`) is the one driver route outside the group.
