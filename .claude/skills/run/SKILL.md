---
name: run
description: Launch the Amsaz Sweets Laravel app locally (XAMPP MySQL + php artisan serve). Use when asked to run, start, or preview the app.
---

# Running this app locally

This is a Laravel 13 app. XAMPP is only used for its **MySQL** server here — PHP itself
should be run via the standalone CLI, not XAMPP's bundled php, and the app is served with
`php artisan serve`, not Apache/htdocs routing.

## One-time environment notes (this machine)

- `php` on PATH may resolve to an incompatible binary. Use the full path:
  `/c/tools/php84/php` (verify with `php -v` first; if it already reports PHP 8.3+, plain
  `php` is fine).
- Composer is `composer.phar` under `/c/tools`, invoked as `php /c/tools/composer.phar ...`
  (no bare `composer` on PATH).
- XAMPP's MySQL must be running (Apache is not required — we don't serve through htdocs).

## Steps

1. **Dependencies** (skip if `vendor/` / `node_modules/` already exist):
   ```bash
   php /c/tools/composer.phar install
   npm install
   ```

2. **Environment**, if `.env` doesn't exist:
   ```bash
   cp .env.example .env
   /c/tools/php84/php artisan key:generate
   ```
   Default `.env.example` DB config: `DB_DATABASE=bakery`, `DB_USERNAME=root`, no password,
   host `127.0.0.1:3306` — matches a stock XAMPP MySQL install.

3. **Database** — create it if missing, then migrate/seed:
   ```bash
   /c/xampp/mysql/bin/mysql -u root -e "CREATE DATABASE IF NOT EXISTS bakery;"
   /c/tools/php84/php artisan migrate --seed --force
   ```

   **Known quirk**: several files under `database/seeders/` (and previously some under
   `app/`) were saved with a UTF-8 BOM before `<?php`, which is a hard PHP fatal error
   (`Namespace declaration statement has to be the very first statement`). This has been
   fixed as of 2026-09-01, but if it resurfaces (e.g. a seeder is re-added or edited with a
   BOM-saving editor), strip it with:
   ```bash
   sed -i '1s/^\xEF\xBB\xBF//' path/to/File.php
   ```
   Also watch for seeders whose field names drift from the actual migration columns
   (e.g. `BlogSeeder`/`RecipeSeeder` previously used `image`/`featured`/`status`/
   `meta_title` instead of the real columns `featured_image`/`is_featured`/`is_published`/
   `seo_title`) — a `QueryException: Column not found` during `db:seed` means the seeder
   and migration have diverged; compare against `Schema::getColumnListing('<table>')` via
   `php artisan tinker`.

4. **Build frontend assets**:
   ```bash
   npm run build          # one-off production build
   # or, while actively developing:
   npm run dev             # vite watch mode
   ```

5. **Serve**:
   ```bash
   /c/tools/php84/php artisan serve --port=8000
   ```
   Run this in the background (it blocks). Verify with:
   ```bash
   curl -s -o /dev/null -w "%{http_code}\n" http://127.0.0.1:8000/
   ```
   Should return `200`.

   For the full dev experience (server + queue listener + log tail + vite watch in one
   process), `composer run dev` does all of it via `concurrently` — but on this machine
   make sure `php`/`composer` resolve correctly first (see environment notes above), or
   invoke it with an explicit PATH prepend.

## URLs

- Storefront: `http://127.0.0.1:8000/`
- Admin panel: `http://127.0.0.1:8000/admin` (redirects to `/login` if unauthenticated)
- Seeded super-admin login: `admin@bakerssweets.pk` / `Admin@1234`
  (from `database/seeders/AdminUserSeeder.php`)

## Mail / queue

Mail (contact form, job applications, newsletter) is queued via `QUEUE_CONNECTION=database`
by default. Nothing sends until you either run `php artisan queue:work --tries=3` in a
separate terminal, or set `QUEUE_CONNECTION=sync` in `.env` for inline sending during local
dev.
