# Changelog

The version in use is in the `VERSION` file. Each release below says what changed
and how to roll back to the one before it.

## 1.1.0 (2026-12-22) — Laravel 13 upgrade

Branch: `upgrade-laravel-13`. Rollback point: git tag `v1.0.0`.

### Updated

| Package             | 1.0.0 (before) | 1.1.0 (now) |
|---------------------|----------------|-------------|
| PHP (minimum)       | ^8.2           | ^8.3        |
| laravel/framework   | 12.69.3        | 13.48.0     |
| laravel/sanctum     | 4.3.3          | 4.5.0       |
| laravel/tinker      | 2.11.1         | 3.2.0       |
| phpunit/phpunit     | 11.5.57        | 12.5.50     |

### Added

- Owner setup tour (`/api/my/stores/{id}/setup-tour`, admin controls).
- Storefront policies (defaults, per-store profiles and versions).
- Product favorites.
- Owner activity endpoint.
- Migration `2026_12_21_000100_create_setup_tours_policies_and_favorites`.

### Fixed

- Setup tour: a rejected update (for example finishing without confirmation)
  no longer rolls back the first-time creation of the tour row.

### Removed

- Leftover copies: `app/Models/Store_orig.php`, `bootstrap/app_orig.php`,
  ` - Copy.gitignore`, cached compiled views.

### Tests

71 passed (343 assertions) on PHP 8.4.28.

### Rollback to 1.0.0

1. Roll back the new migration first, while 1.1.0 code is still in place:
   `php artisan migrate:rollback --path=database/migrations/2026_12_21_000100_create_setup_tours_policies_and_favorites.php`
   (this drops the setup tour, policy and favorites tables and their data; back up first).
2. `git checkout v1.0.0`
3. `composer install`
4. `php artisan optimize:clear`

## 1.0.0 (2026-12-20) — baseline

Commit `b4999fb`, Laravel 12.69.3 on PHP ^8.2. Git tag `v1.0.0`.
