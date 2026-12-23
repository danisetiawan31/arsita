# Project instructions

## Security warning

Copies of this code have contained planted web shells. Do not run, serve or deploy a tree, and do not stage files with `git add .`, until it has been checked for PHP files that do not belong to the application.

## Changing code

This repository is git-managed, so make code changes directly in the application files, on a feature branch. AI-agent artifacts (reports, notes, plans, helper scripts, the Docker setup) stay in `.agents/`. Commit or push only when asked.

## What this is

ARSITA: a hospital staff attendance system (QR + GPS) on CodeIgniter 3, extended with doctor sign-in to the separate SIMRS application, leave, scheduling, recaps and salary slips. UI text, messages and reports are in Indonesian.

`readme.rst`/`composer.json` are stock CodeIgniter and say nothing about this app. There is no build step, linter or PHPUnit setup (`composer test:coverage` points at a missing directory).

## Docker

Before any Docker task, including `/init` and "set up Docker for this project", read
[docker/AGENTS.md](docker/AGENTS.md). Every change to the Docker setup must be cross-platform:
it has to work for everyone, not only on one machine.

## Commands

```bash
docker compose -f .agents/docker/compose.yaml up -d --build   # http://localhost:8088, see .agents/docker/README.md
docker compose -f .agents/docker/compose.yaml logs -f php
php -l path/to/file.php                                   # syntax check
php tests/simrs_access/run.php                            # core SIMRS access suite
php tests/simrs_access/<name>.test.php                    # one PHP suite
for f in tests/*/*.test.php tests/simrs_access/run.php; do php "$f" || echo "FAIL $f"; done
node --test tests/*/frontend/*.test.cjs                   # all JS unit tests
node --test tests/simrs_access/frontend/<name>.test.cjs   # one JS suite
```

Tests are standalone scripts with in-memory fakes: no framework bootstrap, database or network. Keep new ones that way.

Known failures:
- Suites that load SIMRS source default to a Windows network share. Most PHP ones take another path as the first argument, and some read `SIMRS_SOURCE_ROOT`; `desktop_card.test.cjs` hardcodes it.
- `doctor_attendance_excel.test.php` hits a parse error on PHP 8.5: the bundled PHPExcel predates PHP 8. The server runs PHP 7.4 (SIMRS runs 5.3).
- Three tolerance-display tests in `scan_simrs.test.cjs` fail (cause not confirmed).

`*_browser_smoke.cjs` files need prepared fixtures and overwrite the committed screenshots.

## Live systems and Docker

- `config.php`, `database.php`, `client_web/js/app.js` and `app_tracking.js` point at the production URL or a LAN database (`scan.html` and `index.html` take their address from `app.js`; the admin login link uses `base_url`). Run the app locally only through the Docker setup in `.agents/docker/`, never as it stands.
- Docker overrides these from `.agents/docker/`: `php/` (config, database) and `nginx/default.conf` (URL rewrite, PHP allowlist). A new direct PHP entry point must be added to that allowlist; a new top-level or `application/` folder to `compose.yaml`.
- A file with a copy in `.agents/changes/` runs from that copy in Docker.
- The local schema (`.agents/docker/db/`) was rebuilt from the code. A query using a new table or column needs it added there, then `down -v`.
- The server is Windows: match filename case exactly, because other systems are case-sensitive.
- Schema changes for the server go in `application/migrations/auto/<before_switch|after_switch>/<default|siap>/NNN_name.sql`, applied with `php index.php migrate` (CLI only; additive statements only). It follows the `database.php` of the folder it runs in and prints the databases it connected to; `migrate run <word>` and `migrate after_switch <word>` refuse unless both database names contain the word (for example `develop`). Older files in `database/` and `application/migrations/sql/` are applied by hand. CI's own Migration library is not used.

## Architecture

**Databases** (`config/database.php`):
- `default` (`db_absen_qr`): attendance, nonces, devices, backend `users`, SIMRS requests and sessions.
- `siap` (`db_karyawan_qr`): employees, divisions and shift definitions. Loaded per class as `$this->db_siap`.
- `simrs` (`db_simrs`): the external SIMRS database.

**Three kinds of client**
- Admin web: `controllers/admin/` + `views/admin/`. Session login with mandatory TOTP (`Login`, `Mfa`).
- Employee phone web app: static HTML/JS in `client_web/` calling `controllers/api/` with PIN login and a JWT (`Jwt_lib`). `scan.html` handles attendance and account; `scan_simrs.html` handles SIMRS access.
- QR display screens: `admin/Liveqr`. By default a screen shows a QR to anyone with the address. With `liveqr_require_key` set in `qr_config` (any value but `false`) it needs a signed-in admin or a key; while it is off, the key page and its menu are hidden, and with them the only working page for adding a location. Keys are managed per location at `admin/Kiosk_keys` (menu "Kunci Layar QR"): 8 characters, one location each, stored as an HMAC keyed from `qr_secret` (table `liveqr_kiosks`), so rotating `qr_secret` invalidates them. Buttons on the screen ask for an admin password (`Liveqr::confirm`). Keep the key page out of the `admin/liveqr` URL prefix: the screen's service worker is scoped to it.

**iPhone/iPad only (optional):** when `force_android_app` is true in `qr_config.php` (default false), `client_web/js/platform-gate.js` blocks the employee web app on Android (they get the native app) and desktop, by User-Agent. It must be the first script in `<head>`; `index.html`, `scan.html` and `scan_simrs.html` load it, so a new page needs it too. It is guidance, not security: the API stays open for the Android app.

**Android sessions.** The Android API keeps its own sessions in `android_sessions` (attendance database). A web action that ends a login (employee PIN change, admin PIN edit, deactivation, device reset) calls `Android_sessions::revoke`, which does nothing where that table does not exist. A new code path with that effect must call it too. The Android tables are created by the web migrations (`008`, `009`), not by the API, so a new schema need of the API arrives here as a request.

**Auth is spread out.** There is no base controller, so each controller guards itself. The `SingleDevice` hook enforces one active session per backend user and limits the `approver_simrs` role to a route allowlist; it lets anonymous requests through. A new route for that role must be added to the allowlist.

**Attendance flow:** `Liveqr::token` asks `Attendance_model::live_qr` for the code on screen (one `q_nonces` row per kiosk, kept in `kiosk_active_qr`) and signs it (`Signature_lib`). `api/Attendance::scan` then checks JWT, bound device (`user_devices`, also sent as `X-Device-Id`), fake-GPS blacklist, signature, QR life, geofence (`attendance_locations`) and GPS score, derives the shift from the `divisi` row and writes through `Attendance_model::claim_live_qr`. **A QR is shared, not single-use:** it lives 15 s (`Attendance_model::LIVE_QR_TTL`, fixed, not a setting; the Android API uses the same value) and closes 10 s after its first scan, so many employees at a shift boundary are all accepted. Each employee's scan is a child row in `q_nonces` (`parent_nonce_id`, unique per employee, so one employee takes one QR once; the same `scan_id` returns the earlier answer), and `attendance.nonce_id` points at that child and is UNIQUE. The only lock is the employee's own `user_devices` row. Scans therefore run in parallel, and the claim must run under `READ COMMITTED` (`qr_transaction(..., true)`): under `REPEATABLE READ`, MariaDB 11.6+ rejects most simultaneous scans. A server with a binary log needs `binlog_format` `MIXED` or `ROW`. The schema comes from migrations `006_qr_claim_schema` and `007_qr_shared_window` (the Android API's `0001_android.sql` adds the same things; both are safe in either order); while it is missing, the screen and the scan answer 503. JWT and QR signatures share the secret in `config/qr_config.php` (a server may give the QR its own `liveqr_qr_secret` in an optional `liveqr_qr_config.php`). Anything else writing attendance (for example the Android API) must claim a QR the same way.

**SIMRS integration** is separate from attendance, with its own secret (`config/simrs_access.php`) and tables:
- `api/Simrs_access`: phone scans a QR shown by SIMRS (`Simrs_access_token`, `q_nonces_simrs`).
- `api/Simrs_doctor_login`: doctor signs in to SIMRS from the phone (`Simrs_doctor_login_model`), one active session per doctor.
- Admin side: `Simrs_account_verification` (map employee to SIMRS doctor, and the per-doctor QR requirement `karyawan.ST_AKSES_SIMRS`: `NULL` = QR required, `1` = password only), `Simrs_access` (approve requests without a phone), `Simrs_access_monitor`, `Rekap_absensi_dokter`.
- The no-phone and tolerance UI is deliberately hidden; the backend is kept.
- Half of this lives in the SIMRS application, outside this repository.

SIMRS work has been done without changing the ordinary attendance path (`client_web/js/scan.js`, `api/Attendance.php`, `Attendance_model.php`). Keep it that way unless asked.

## Finding the right file

Many stale copies sit beside live code: `* - Copy*`, `*_ori*`, dated names (`Attendance - 2026-09-08.php`), `views/admin/backup/`, `scan*.html` variants, and `.zip` snapshots in the root and `application/` (older than the code). Edit the unsuffixed file: `Attendance.php`, `scan.html`, `scan_simrs.html`.

`SIMRS_*.md` and `PROFILE_NIK_SIP_IMPLEMENTATION.md` are dated change reports with the design rationale. A newer report overrides an older one.

`uploads/` holds real personal and salary data. Never read it into reports or commit it.
