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
php artisan migrate --seed   # creates admin/editor/viewer if missing; passwords from SEED_*_PASSWORD in .env, else random (printed once)
php artisan tinker
```

Visit `/test-connection` (logged in as admin) to verify Google Sheets credentials and spreadsheet access.

## Architecture

**Google Sheets is the data store for SPP records, not the database.** MySQL (`dashboard_spp`) holds users, sessions, cache, jobs, the activity log (`activity_logs`), dropdown master data (`suppliers`, `jenis_alat`; a supplier only shows up when `tampil_di_pilihan` is true), per-file notes (`spp_catatan`), and `spp_records`, a mirror of sheet rows used only to detect direct spreadsheet edits. All SPP CRUD goes through [app/Services/GoogleSheetsService.php](app/Services/GoogleSheetsService.php) using a service account (`GOOGLE_APPLICATION_CREDENTIALS`, default `storage/app/credentials.json`) against `SPREADSHEET_ID` (required; there is no fallback ID).

- **One sheet tab per budget year** (`2026`, `2027`, …; the tab name must be exactly 4 digits). Every endpoint takes a `year` param (query or body), defaulting to `'2026'`. Reading a missing tab throws `YearSheetNotFoundException`: tabs are created only by admins via `POST /api/sheets/create`. A tab whose header row doesn't match `HEADERS` throws `YearSheetFormatException`, so a tab in another format is never misread.
- **Fixed 36-column layout A:AJ.** `HEADERS` and `FIELD_KEYS` are positional and must stay in sync with each other and the real sheet; code also uses hard-coded column indexes (e.g. 12 = `no_spp`/column M, 15/16/20 = SP2D fields, 35 = `ket`). Adding/reordering a column means updating all of these. Rows are always written as dense 36-element arrays (`normalizeRow36`) — nulls break the Google API client serialization.
- **Rows are keyed by `NO SPP/SPM`** (column M, case-insensitive match via `findRowIndexByNoSpp`), not by row number. Rows with empty no_spp, supplier, and kontrak are skipped on read.
- Currency values are stored as Indonesian-formatted strings (`Rp 1.234.567`); `parseCurrency()` (duplicated in `SPPController`) parses them. `sisa_kontrak` is auto-recomputed from `nilai_kontrak - nilai_tagihan` on create/update.
- **Status/pipeline model**: `ket` = `SP2D` (done) or `DITOLAK` (rejected); otherwise the file is in process. The 7-stage pipeline is derived from which milestone date columns are filled (`tgl_masuk_berkas` → `cek_kelengkapan` → `buat_spp` → `ktu_ttd_ppk` → `berkas_kembali` → `otp_ppk` → `ke_spm`); `SPPController::resolvePipelineStage` assigns each file to only its furthest stage. `listSPP` computes all KPIs, pipeline counts, and per-supplier SP2D recap server-side.

**Activity log & sync** — [ActivityLogger](app/Services/ActivityLogger.php) records web actions. `SppSyncService::fetchAndSync()` (called by `listSPP` and before edits, milestone updates and deletes) diffs the sheet against the `spp_records` mirror and logs direct spreadsheet edits as `sheet_create` / `sheet_update` / `sheet_delete`, so those appear only when the app next loads data. The first sync of a year (empty mirror) logs a single `sync_initial` instead. When a NO SPP appears twice, only the first row is mirrored.

**Time** — the app timezone is `Asia/Jakarta` (WIB) and the MySQL connection is pinned to `+07:00` (`DB_TIMEZONE`), so stored timestamps are WIB wall time. Migration `2026_12_22_000001_geser_waktu_tersimpan_ke_wib` shifted the older UTC timestamps once; don't roll it back without also reverting the timezone config. `APP_LOCALE=id` so Carbon's `translatedFormat()` prints Indonesian month names.

**Auth & roles** — session auth with `username` login plus a math CAPTCHA rendered as PNG ([MathCaptchaService](app/Services/MathCaptchaService.php)). `users.role` is `admin`, `editor`, or `read_only`/`viewer`; see `User::isAdmin()` / `canEdit()`. Route middleware aliases `admin` and `editor` are registered in [bootstrap/app.php](bootstrap/app.php).

**API routes ([routes/api.php](routes/api.php), `/api/*`) use the web session**, not tokens: `bootstrap/app.php` prepends cookie + `StartSession` middleware to the api group. Reads need `auth`; SPP writes need `editor`; user management and creating year sheets need `admin`. `bootstrap/app.php` also forces JSON errors for `api/*` and converts 419 CSRF errors into friendly JSON/redirects; `/csrf-token` lets the login page refresh a stale token.

**Frontend** — Blade pages (`dashboard`, `rekap-sp2d`, `riwayat-aktivitas`, `panduan`) composed from `resources/views/partials/`. Pages do **not** use the Vite pipeline: they load Tailwind via the play CDN (theme config inline in `partials/head-assets.blade.php`), Font Awesome and Chart.js from CDNs, and plain JS from [public/js/](public/js/) (`common.js` shared helpers/year dropdown + `dashboard.js`, `rekap-sp2d.js` or `riwayat-aktivitas.js`). Edit those `public/js` files directly; `resources/js`/`resources/css` are unused skeleton files. Server state reaches JS via `window.APP_AUTH` / `window.APP_ROUTES` in `partials/auth-config.blade.php`; client-side role checks are UI-only, the middleware is the real gate.

## Tests

Feature tests live in `tests/Feature/`. PHPUnit uses in-memory SQLite, so MySQL-only migrations must check the driver first. Anything touching SPP data would hit the live Google Sheets API, so mock `GoogleSheetsService` (see the Mockery partial mocks in the existing tests) rather than calling it.
