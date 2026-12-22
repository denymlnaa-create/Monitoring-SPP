# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project

Laravel 12 (PHP 8.2+) dashboard for monitoring SPP/SPM → SP2D contract payment files (Alsintan Prapanen, Ditjen PSP, Kementan). UI text, comments, and user-facing messages are in Indonesian — keep new ones in Indonesian.

## Commands

```bash
composer dev          # serve + queue:listen + pail logs + vite, concurrently
php artisan serve     # app only (enough for most work; see Frontend below)
composer test         # config:clear + php artisan test
php artisan test --filter=SomeTest          # single test class/method
php artisan test tests/Feature/ExampleTest.php
vendor/bin/pint       # code style (Laravel Pint)
php artisan migrate --seed   # seeds admin/editor/viewer accounts (see DatabaseSeeder)
php artisan tinker
```

Visit `/test-connection` (logged in) to verify Google Sheets credentials and spreadsheet access.

## Architecture

**Google Sheets is the data store for SPP records, not the database.** SQLite (`database/database.sqlite`) only holds users, sessions, cache, and jobs. All SPP CRUD goes through [app/Services/GoogleSheetsService.php](app/Services/GoogleSheetsService.php) using a service account (`GOOGLE_APPLICATION_CREDENTIALS`, default `storage/app/credentials.json`) against `SPREADSHEET_ID`.

- **One sheet tab per budget year** (`2026`, `2027`, …). Every endpoint takes a `year` param (query or body), defaulting to `'2026'`. `getAllRows()` auto-creates a missing year tab with headers.
- **Fixed 36-column layout A:AJ.** `HEADERS` and `FIELD_KEYS` are positional and must stay in sync with each other and the real sheet; code also uses hard-coded column indexes (e.g. 12 = `no_spp`/column M, 15/16/20 = SP2D fields, 35 = `ket`). Adding/reordering a column means updating all of these. Rows are always written as dense 36-element arrays (`normalizeRow36`) — nulls break the Google API client serialization.
- **Rows are keyed by `NO SPP/SPM`** (column M, case-insensitive match via `findRowIndexByNoSpp`), not by row number. Rows with empty no_spp, supplier, and kontrak are skipped on read.
- Currency values are stored as Indonesian-formatted strings (`Rp 1.234.567`); `parseCurrency()` (duplicated in `SPPController`) parses them. `sisa_kontrak` is auto-recomputed from `nilai_kontrak - nilai_tagihan` on create/update.
- **Status/pipeline model**: `ket` = `SP2D` (done) or `DITOLAK` (rejected); otherwise the file is in process. The 7-stage pipeline is derived from which milestone date columns are filled (`tgl_masuk_berkas` → `cek_kelengkapan` → `buat_spp` → `ktu_ttd_ppk` → `berkas_kembali` → `otp_ppk` → `ke_spm`); `SPPController::resolvePipelineStage` assigns each file to only its furthest stage. `listSPP` computes all KPIs, pipeline counts, and per-supplier SP2D recap server-side.

**Auth & roles** — session auth with `username` login plus a math CAPTCHA rendered as PNG ([MathCaptchaService](app/Services/MathCaptchaService.php)). `users.role` is `admin`, `editor`, or `read_only`/`viewer`; see `User::isAdmin()` / `canEdit()`. Route middleware aliases `admin` and `editor` are registered in [bootstrap/app.php](bootstrap/app.php).

**API routes ([routes/api.php](routes/api.php), `/api/*`) use the web session**, not tokens: `bootstrap/app.php` prepends cookie + `StartSession` middleware to the api group. Reads need `auth`; SPP writes need `editor`; user management and creating year sheets need `admin`. `bootstrap/app.php` also forces JSON errors for `api/*` and converts 419 CSRF errors into friendly JSON/redirects; `/csrf-token` lets the login page refresh a stale token.

**Frontend** — Blade pages (`dashboard`, `rekap-sp2d`) composed from `resources/views/partials/`. Pages do **not** use the Vite pipeline: they load Tailwind via the play CDN (theme config inline in `partials/head-assets.blade.php`), Font Awesome and Chart.js from CDNs, and plain JS from [public/js/](public/js/) (`common.js` shared helpers/year dropdown + `dashboard.js` or `rekap-sp2d.js`). Edit those `public/js` files directly; `resources/js`/`resources/css` are unused skeleton files. Server state reaches JS via `window.APP_AUTH` / `window.APP_ROUTES` in `partials/auth-config.blade.php`; client-side role checks are UI-only, the middleware is the real gate.

## Tests

Only the default example tests exist. PHPUnit uses in-memory SQLite. Anything touching SPP data hits the live Google Sheets API, so mock `GoogleSheetsService` in tests rather than calling it.
