# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project

Laravel 13 app for **Amsaz Sweets** (formerly "Bakers & Sweets") — a bakery/sweets website with a public storefront and an admin CMS panel. Blade + Alpine.js + Tailwind on the frontend, MySQL/Spatie-permission-backed auth on the backend.

## Commands

```bash
# Install
composer install
npm install
cp .env.example .env && php artisan key:generate

# DB (default DB_DATABASE=bakery, root/no password)
php artisan migrate --seed        # seeds super-admin + roles + demo content
php artisan storage:link

# Run everything (server + queue listener + pail logs + vite), single command:
composer run dev

# Or individually:
php artisan serve                 # http://localhost:8000
npm run dev                       # vite watch
npm run build                     # production asset build
php artisan queue:work --tries=3  # process queued mail (contact/newsletter/job-apply)

# Tests
composer test                     # = php artisan config:clear && php artisan test
php artisan test --filter=TestName
php artisan test tests/Feature/Auth/AuthenticationTest.php

# Linting
vendor/bin/pint                   # Laravel Pint, PSR-12 style

# Custom artisan commands
php artisan cache:clear-content          # clear nav/featured/sitemap caches
php artisan cache:clear-content --all    # flush entire cache
```

Admin panel: `/admin` (requires `auth` + `verified` + `admin` role). Seeded super-admin: `admin@bakerssweets.pk` / `Admin@1234` (see `database/seeders/AdminUserSeeder.php`).

## Architecture

**Controllers split Frontend vs Admin**, both under `app/Http/Controllers/`. Nearly every content type (products, recipes, blog posts, menu items, gallery, homepage sections, careers, etc.) has a matching pair: an `Admin\*Controller` doing CRUD via `Route::resource`, and a `Frontend\*Controller` doing read-only public display. When adding a new content type, follow this same pairing plus a model in `app/Models/`, a migration, and (if it should appear in nav/sitemap caches) registering the model with `ContentObserver`.

**Routes** (`routes/web.php`) are organized as one big frontend group (no middleware) followed by an `admin/`-prefixed group under `['auth','verified','admin']` middleware. Homepage CMS sections (hero slides, promo banners, testimonials, CTA sections, etc.) live under `admin/homepage/*`. Nested resources use `->parameters()` to rename route params to camelCase (e.g. `categories` → `menuCategory`) and gallery items use `->shallow()`.

**Authorization**: `spatie/laravel-permission` provides roles (`super-admin`, `admin`, `editor`). `AppServiceProvider::boot()` registers a `Gate::before` that grants `super-admin` everything. The `EnsureIsAdmin` middleware (aliased `admin`) protects the whole `/admin` prefix; some routes additionally require `role:super-admin` (e.g. user management). `BlogPostPolicy` is the one model-level policy.

**Content cache invalidation**: `ContentObserver` (registered in `AppServiceProvider` for `BlogPost`, `Product`, `MenuItem`) calls `CacheService::clearContentCaches()` on every save/delete, keeping nav/featured-content/sitemap caches fresh without manual invalidation elsewhere.

**Site settings** are loaded once per request via a global view composer in `AppServiceProvider::shareViewData()`, cached for an hour under `site_settings`, and exposed to every Blade view as `$siteSettings`.

**Services** (`app/Services/`): `CacheService` (content cache clearing), `ImageService` (uses `intervention/image`), `SitemapService` (backs `/sitemap.xml`) — both `ImageService` and `SitemapService` are bound as singletons.

**Rate limiting**: named limiters `contact` (5/hr), `newsletter` (3/hr), `apply` (10/day) defined in `AppServiceProvider`, applied via `throttle:<name>` middleware on the respective POST routes.

**Mail**: `ContactNotificationMail`, `JobApplicationReceivedMail`, `NewsletterWelcomeMail` are queued (`QUEUE_CONNECTION=database` in dev, `redis` in prod) — run `php artisan queue:work` to actually send them locally, or set `QUEUE_CONNECTION=sync` in `.env` to send inline without a worker.

**`themebakers/`** at the repo root is the original static HTML/CSS/JS theme this project was built from — a design reference, not part of the running app.

**Known repo quirk**: some files (mostly `database/seeders/*.php`) were saved with a UTF-8 BOM, which is a hard fatal error in PHP. If you hit `Namespace declaration statement has to be the very first statement`, check for and strip a leading BOM (`EF BB BF`) before `<?php`.

## Security notes (from INSTALL.md)

- `SecurityHeaders` middleware sets `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`, and `HSTS` in production.
- Uploaded resumes live in `storage/app/public/resumes/` — do not let the web server execute `.php` from `storage`.
- Keep `APP_DEBUG=false` in production.
