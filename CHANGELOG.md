# Changelog

The version in use is in the `VERSION` file. Each release below says what changed
and how to roll back to the one before it.

## 1.3.0 (2026-12-23) — Email campaigns, support flow and clearer errors

Rollback point: commit `035b9e1` (v1.2.0).

- Missing records on API routes now return a plain 404 message (for example "This store is not published yet or could not be found.") instead of "No query results for model [App\Models\Store]". Handled in `bootstrap/app.php`; covered by `tests/Feature/FriendlyNotFoundTest.php`. Rollback: remove the `render` callback in `withExceptions`. No database change.
- Product photos: a photo without a path now returns a readable message instead of "The images.0.path field is required when images is present."
- Product video: when FFmpeg is missing the API says so (503) instead of blaming the video file (422).
- Local setup, not in git: `APP_URL` changed from port 8000 to 8001 (the API's real port), and `public/storage` recreated with `php artisan storage:link` (it was an empty folder), so uploaded photos can be displayed.
- Tests: `tests/Feature/ProductPhotoSaveTest.php`.
- Owner email campaigns (`OwnerCampaignController`, `SendOwnerCampaignEmail`): waiting for a turn no longer counts as a failed try, so starting the worker late does not fail emails; one email per owner; up to 500 owners per campaign and 500 emails a day (`SHINEKATALOG_CAMPAIGN_MAX_RECIPIENTS`, `SHINEKATALOG_CAMPAIGN_DAILY_LIMIT`); new endpoints for results, retry and test email. Restart running queue workers after updating.
- Creative service requests: accepting a quote is refused if support changed it after the owner opened it; opening Files no longer marks messages as read. Superadmin overview also returns `pending_plan_payments`.

### Rollback to v1.2.0

No database changes in this release. Undo it with `git revert <the v1.3.0 commit>`,
then `php artisan optimize:clear`, and restart the API and any queue worker. The
website must go back too: restore its files from `C:\ShineKatalog-backups` (see
`C:\ShineKatalog\CHANGELOG.md`), because its campaign page uses the new endpoints.

## 1.2.0 (2026-12-22) — Route repair: team, creative services, visibility

Rollback point: commit `c638a89` (v1.1.0). DB backup taken before migrating:
`storage/app/db-backups/shinekatalog_ai-before-v1.2.0-20261222-013438.sql`.

### Fixed — 34 routes pointed at controller methods that did not exist (HTTP 500)

- **Team invitations (V35/V36)**: invite, resend, revoke, public invitation
  page, accept, decline, edit member role and permissions. Seven-day
  single-use links (only a hash of the token is stored), email must match,
  role presets (Manager, Catalog editor, Marketing, Support, Custom), a
  teammate can only grant permissions they hold, plan limit counts pending
  invitations, changes are audited.
- **Product visibility (V40)**: `PATCH products/{id}/visibility`. Media and
  variations are kept; plan-locked products cannot be shown.
- **Setup help**: free setup question from a tour step; support closes it
  without a charge.
- **Creative services (V33)**: service catalog and instant estimate, private
  messages and files (photos 6 MB, videos 20 MB, 24 files / 80 MB per
  request), source photo checks, instant quote for standard photo work,
  payment reference and QR, revisions with an included-revision limit,
  admin inbox with filters, search, unread counts and summary, admin rates
  and GCash/Maya QR settings.
- Team, creative and member endpoints now honor team permissions instead of
  being owner-only.

### Added

- Migration `2026_12_22_000100_restore_team_invitations_and_creative_workflow`
  (new tables `store_invitations`, `creative_service_messages`,
  `creative_service_files`, `creative_service_rates`,
  `creative_payment_methods`; new columns on `creative_service_requests`).
  Seeds default rates and inactive GCash/Maya methods.
- `PHOTOROOM_API_KEY` config key (readiness check only; automation not built).
- 15 feature tests. Suite: 86 passed (465 assertions).

### Rollback to 1.1.0

1. `php artisan migrate:rollback --step=1` (drops the new tables and columns,
   including any invitations, messages, files and rates created since).
2. `git checkout c638a89 -- .` or check out that commit.
3. `php artisan optimize:clear`
4. Or restore the full database from the backup file above.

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
