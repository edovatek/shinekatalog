# ShineKatalog AI API

Laravel 12 is the source of truth for store ownership, products, entitlements, publishing, settings, billing, analytics, CSV transfer, custom domains, and backups. See the workspace `README.md` for complete setup and production guidance.

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
php artisan storage:link
php artisan serve --host=0.0.0.0 --port=8000
```

The generated `APP_KEY` is mandatory because private customer review email addresses are encrypted. If local configuration was changed, run `php artisan optimize:clear` and restart the API. PHPUnit uses a separate test-only key in `phpunit.xml`; it does not use your local or production key.

## Resuming the two-plan migration on XAMPP

Migration `2026_09_19_000300_roll_out_two_plan_multitenancy` is restartable and
uses `DATETIME` for invoice periods so it works with older MySQL/MariaDB builds
that reject multiple required `TIMESTAMP` columns. If an earlier package failed
while creating `invoices`, keep the database and run:

```bash
php artisan optimize:clear
php artisan migrate
php artisan migrate:status
```

Do not run `migrate:rollback` for that failed attempt: MySQL may already have
committed the earlier columns and tables even though Laravel did not record the
migration as complete. Use `php artisan migrate:fresh` only for an expendable
local database because it deletes all existing application data.

The distributed source package intentionally has no `composer.lock`. The first
`composer install` resolves the dependencies declared in `composer.json` and
creates a matching lock file. Keep that newly generated file for repeatable
deployments. If upgrading an older package that still contains a stale lock,
rename it to `composer.lock.stale` before running `composer install`.

Useful operations: `stores:activate-plan`, `subscriptions:expire`, `subscriptions:remind`, `users:promote-superadmin`, `stores:backup`, and `schedule:run`. PayMongo secrets belong only in `.env`; paid access is granted only by a verified, matching, idempotently processed payment order. The implemented packages are Free (9 products, 3 images per product, unlimited categories, email inquiries) and Starter (50 products, 5 images per product, unlimited categories, tenant-scoped Smart Store Assistant and product Connect channels) at ₱299/30 days, with an inactive ₱149 promotion controlled by Superadmin.

Migration `2026_09_20_000500_add_appearance_studio_and_store_assistant` adds the persistent storefront palette plus `chat_settings`, `store_faqs`, `chat_sessions`, and `chat_messages`. The public responder is deterministic, accepts only published Starter stores, hashes anonymous visitor IDs before storage, rejects products from other tenants, and hands unknown questions to approved contact information instead of generating unsupported answers.

Migration `2026_09_20_000700_add_currency_and_product_inquiries` adds the store currency symbol (default `₱`) and tenant-scoped product inquiry delivery records. `POST /api/public/stores/{slug}/inquiries` validates that the published product and variation belong to that store, sends through Laravel's configured mailer, and records whether delivery succeeded. After updating, run `php artisan migrate` and `php artisan optimize:clear` before testing the storefront.

Migration `2026_09_26_001300_add_legal_policy_system` adds versioned public legal documents, auditable owner acceptances, storefront publishing certification, store privacy settings, and inquiry privacy acknowledgments. After updating an existing installation, run `php artisan migrate`, `php artisan optimize:clear`, and `php artisan test`. The included text is a transparent beta baseline and should be reviewed by qualified counsel for the countries where the platform and merchants operate.

Migration `2026_09_26_001400_add_store_location_and_back_cover` adds customizable back-cover colors, business hours, privacy-aware location visibility, optional coordinates, and map display controls.

Migration `2026_09_25_001000_create_owner_email_campaigns` adds auditable Superadmin owner-email campaigns and per-store delivery records. Campaign jobs are globally limited to three messages per minute and 500 per day (`SHINEKATALOG_CAMPAIGN_DAILY_LIMIT`), delayed on dispatch, retried with backoff, and require an active queue worker. Run `php artisan queue:work --tries=3 --timeout=120` during local testing and use a process supervisor in production.

Email confirmation is required before a pending owner receives a permanent store. Verification links last 60 minutes, pending store names last 24 hours, and `registrations:purge-unverified` removes expired unverified registrations. For local testing, `php artisan db:seed --class=SuperadminSeeder` creates `admin@shinekatalog.local` with password `ShineKatalog!Local2026`. Configure private `SHINEKATALOG_SUPERADMIN_*` values and `APP_ENV=production` before deployment.

<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework. You can also check out [Laravel Learn](https://laravel.com/learn), where you will be guided through building a modern Laravel application.

If you don't feel like reading, [Laracasts](https://laracasts.com) can help. Laracasts contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

## Laravel Sponsors

We would like to extend our thanks to the following sponsors for funding Laravel development. If you are interested in becoming a sponsor, please visit the [Laravel Partners program](https://partners.laravel.com).

### Premium Partners

- **[Vehikl](https://vehikl.com)**
- **[Tighten Co.](https://tighten.co)**
- **[Kirschbaum Development Group](https://kirschbaumdevelopment.com)**
- **[64 Robots](https://64robots.com)**
- **[Curotec](https://www.curotec.com/services/technologies/laravel)**
- **[DevSquad](https://devsquad.com/hire-laravel-developers)**
- **[Redberry](https://redberry.international/laravel-development)**
- **[Active Logic](https://activelogic.com)**

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
