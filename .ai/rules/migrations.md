---
paths:
  - '**/migrations/**'
---

# Migrations

## Migrations are schema only; setup data goes through app:install
Migrations change the schema only and never insert or update data. Put setup data that every environment needs (for example roles) in a module seeder that is safe to run twice (`findOrCreate` / `insertOrIgnore`), and register it in `database/seeders/InstallSeeder.php`. `php artisan app:install` runs InstallSeeder, and tests get the same data through `#[Seeder(InstallSeeder::class)]` on `tests/TestCase.php`. Do not write data migrations or backfills unless asked.
