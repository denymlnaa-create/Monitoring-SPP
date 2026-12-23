# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project

Laravel 12 (PHP 8.2+) dashboard for monitoring SPP/SPM → SP2D contract payment files (Alsintan Prapanen, Ditjen PSP, Kementan). UI text, comments, and user-facing messages are in Indonesian — keep new ones in Indonesian.

## Commands

```bash
composer dev          # serve + queue:listen + pail logs + Tailwind watcher (npm run dev), concurrently
php artisan serve     # app only (enough unless you change Tailwind classes; see Frontend below)
npm run build         # rebuild public/css/app.css after changing Tailwind classes in views or public/js (commit it)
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
- **Fixed 36-column layout A:AJ.** `HEADERS` and `FIELD_KEYS` are positional and must stay in sync with each other and the real sheet; code also uses hard-coded column indexes (e.g. 12 = `no_spp`/column M, 15/16/20 = SP2D fields, 35 = `ket`). Adding/reordering a column means updating all of these, plus `TEXT_COLUMNS`.
- **Writes touch only the cells that change.** Edits and milestone updates go through `writeCells()` (one `values.batchUpdate` per input option), never rewrite the whole row: a full-row rewrite from formatted values would turn formulas into static values. Text columns (`TEXT_COLUMNS`: names, numbers, uraian, ket) are written `RAW` so `=...` is never run as a formula and digit-only numbers keep leading zeros; date/currency/number columns are `USER_ENTERED` with a leading `'` added to input starting with `=`/`+`/`@`. `addRow` appends the whole row `RAW`, copies the row format, then rewrites the non-text columns `USER_ENTERED`. Never send nulls (they break the Google API client serialization).
- **Rows are keyed by `NO SPP/SPM`** (column M, case-insensitive match via `findRowIndexByNoSpp`), not by row number; when NO SPP is empty the key is No BAP → BAST → BAPP (`App\Support\SppKey`, e.g. `"BAP: 03/..."`). Rows with empty no_spp, supplier, and kontrak are skipped on read.
- **Rows without a unique key** (no NO SPP/BA, or a key used by several rows) are edited/deleted by row number plus a fingerprint: `listSPP` sends `_sidik` (`SppKey::sidik`, hash of the 36 cells), the browser uses the ref `#baris:N:sidik` (`rowRef`/`refTarget` in `dashboard.js`) and sends `baris` + `sidik`; `SPPController::resolveBerkas` and `GoogleSheetsService::locateRow` refuse the write if that row's content changed. Without `baris`/`sidik`, a duplicated key is still rejected with 409.
- **Duplicate checks on create**: NO SPP is compared ignoring spaces, case and leading zeros (`SppKey::normalNoSpp`, hard 422). Same digits with another suffix (`1921` vs `01921T`) or same kontrak + nilai tagihan only warn (409 `perlu_konfirmasi`; the form asks, then resends with `abaikan_peringatan`). Nomor kontrak itself may repeat (several termin per contract).
- Currency values are stored as Indonesian-formatted strings (`Rp 1.234.567`); `GoogleSheetsService::parseCurrency()` is the single parser (`SPPController` delegates to it, `parseCurrencyClient` in `dashboard.js` mirrors it). Dot = thousands, comma = decimal; don't use `is_numeric()` (`"1.500"` would become 1.5). Only a single dot followed by 1–2 digits counts as a decimal point. `sisa_kontrak` is auto-recomputed from `nilai_kontrak - nilai_tagihan` on update (on create only when the request leaves it empty).
- Only `Unable to parse range` means a year tab is missing (`rethrowApiError`); a 404 "Requested entity was not found" means a wrong `SPREADSHEET_ID`.
- **Status/pipeline model**: `ket` = `SP2D` (done) or `DITOLAK` (rejected); otherwise the file is in process. The 7-stage pipeline is derived from which milestone date columns are filled (`tgl_masuk_berkas` → `cek_kelengkapan` → `buat_spp` → `ktu_ttd_ppk` → `berkas_kembali` → `otp_ppk` → `ke_spm`); `SPPController::resolvePipelineStage` assigns each file to only its furthest stage; an in-process file with no stage date at all counts as `tahap_1` (`SppSyncService::resolveStage` mirrors this). The sheet is not changed. `listSPP` computes all KPIs, pipeline counts, and per-supplier SP2D recap server-side.

**Activity log & sync** — [ActivityLogger](app/Services/ActivityLogger.php) records web actions. `SppSyncService::fetchAndSync()` (called by `listSPP` and before edits, milestone updates and deletes) diffs the sheet against the `spp_records` mirror and logs direct spreadsheet edits as `sheet_create` / `sheet_update` / `sheet_delete`, so those appear only when the app next loads data. The first sync of a year (empty mirror) logs a single `sync_initial` instead. When a NO SPP appears twice, only the first row is mirrored.

**Time** — the app timezone is `Asia/Jakarta` (WIB) and the MySQL connection is pinned to `+07:00` (`DB_TIMEZONE`), so stored timestamps are WIB wall time. Migration `2026_12_22_000001_geser_waktu_tersimpan_ke_wib` shifted the older UTC timestamps once; don't roll it back without also reverting the timezone config. `APP_LOCALE=id` so Carbon's `translatedFormat()` prints Indonesian month names.

**Auth & roles** — session auth with `username` login plus a math CAPTCHA rendered as PNG ([MathCaptchaService](app/Services/MathCaptchaService.php)). `users.role` is `admin`, `editor`, or `read_only`/`viewer`; see `User::isAdmin()` / `canEdit()`. Route middleware aliases `admin` and `editor` are registered in [bootstrap/app.php](bootstrap/app.php). Failed logins (wrong password or CAPTCHA) are rate-limited in `AuthController` (5 per username+IP, 20 per IP, 60 s lock; logged once as `login_locked`). Passwords follow `App\Support\PasswordRules` (min 8, letters + digits) both in user management and in `PUT /api/profile/password` (any role changes their own password; wrong current password is rate-limited).

**API routes ([routes/api.php](routes/api.php), `/api/*`) use the web session**, not tokens: `bootstrap/app.php` prepends cookie + `StartSession` + `ValidateCsrfToken` middleware to the api group, so POST/PUT/DELETE must send `X-CSRF-TOKEN` (always call the API through `apiFetchJson` in `common.js`; Laravel skips the CSRF check in unit tests, see `KeamananTest` for how to force it). `App\Http\Middleware\SecurityHeaders` (global) adds X-Frame-Options, nosniff, HSTS on HTTPS and a CSP that allows only `'self'` (plus `'unsafe-inline'` for the inline scripts/styles/onclick handlers): don't load anything from a CDN, vendor it under `public/vendor` (`SECURITY_CSP=false` is an emergency switch). Controllers never echo raw exception text: throw `App\Exceptions\SheetsUserException` for messages written for users; anything else goes through `Controller::sheetsErrorResponse()`, which logs it with a short code and shows a generic message. Reads need `auth`; SPP writes need `editor`; user management and creating year sheets need `admin`. `bootstrap/app.php` also forces JSON errors for `api/*` and converts 419 CSRF errors into friendly JSON/redirects; `/csrf-token` lets the login page refresh a stale token.

**Frontend** — Blade pages (`dashboard`, `rekap-sp2d`, `riwayat-aktivitas`, `panduan`, plus `auth/login`) composed from `resources/views/partials/` (shared `<head>` in `partials/head-assets.blade.php`). No Vite and no CDN: every asset is served from `public/`.
- **Tailwind CSS v3.4.17** (pinned to match the play CDN the pages were designed with) is compiled by `npm run build` from [resources/css/app.css](resources/css/app.css) + [tailwind.config.js](tailwind.config.js) (theme: Plus Jakarta Sans as `font-sans`, `kementan` colors; content = views + `public/js`) into `public/css/app.css`, which is committed so the server needs no Node. A class only exists if it is written whole in those sources: never build class names from string pieces. Two utilities for the same property on one element (e.g. `text-slate-800` + `text-slate-300`) resolve by rule order in the built CSS (roughly alphabetical within a utility), not by which one JS added last: swap classes instead of stacking them (see `setDetailText` in `dashboard.js`).
- `app.css` must stay the **last** stylesheet in `<head>` (as the play CDN's injected styles were), so utilities beat Font Awesome and the custom inline styles; page-specific `<style>` goes in `@push('gaya-halaman')` before including `head-assets` (see `panduan.blade.php`).
- Third-party libraries live in `public/vendor` with their licenses: Font Awesome Free 6.5.1, Chart.js 4.6.3 (dashboard only, `includeChartJs`), html2pdf.js 0.10.1 (loaded on demand by the Panduan "Unduh PDF" button), Plus Jakarta Sans woff2 (OFL, `@font-face` in `resources/css/app.css`). `KeamananTest::test_halaman_hanya_memuat_aset_dari_server_sendiri` fails if a page references an external or missing asset.
- Plain JS lives in [public/js/](public/js/) (`common.js` shared helpers/year dropdown/password modal + `dashboard.js`, `rekap-sp2d.js` or `riwayat-aktivitas.js`); edit those files directly. Server state reaches JS via `window.APP_AUTH` / `window.APP_ROUTES` in `partials/auth-config.blade.php`; client-side role checks are UI-only, the middleware is the real gate.

## Tests

Feature tests live in `tests/Feature/`. PHPUnit uses in-memory SQLite, so MySQL-only migrations must check the driver first. Anything touching SPP data would hit the live Google Sheets API, so mock `GoogleSheetsService` (see the Mockery partial mocks in the existing tests) rather than calling it.
