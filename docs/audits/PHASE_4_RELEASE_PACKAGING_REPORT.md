# PawHeaven — Phase 4: Commercial Release Packaging & Buyer Handoff Report

**Date:** 2026-12-06  
**Project:** `D:\PawHaven\PH Web Version\WebApp`  
**Staged Release Package Directory:** `D:\PawHaven\ReleasePackage\PawHeaven-v1.0.0\`

---

## 1. Deliverables Created

1. `docs/release/BUYER_INSTALLATION_GUIDE.md` — Buyer-facing setup, PHP/extension requirements, MariaDB 11.4.14 & SQLite compatibility, `.env` production hardening, permissions, migrations, seeding, initial Owner setup, and queue/scheduler instructions.
2. `docs/release/THIRD_PARTY_LICENSES.md` — Full Composer (`composer.lock`) and npm (`package-lock.json`) license audit and redistribution flags.
3. `docs/release/RELEASE_MANIFEST.md` — Exact included and excluded paths for the commercial distribution package.
4. `D:\PawHaven\ReleasePackage\PawHeaven-v1.0.0\` — Clean, self-contained D-drive release staging directory (`24` root items, `0` excluded files).

---

## 2. Release Package Contents & Exclusions

- **Included (`D:\PawHaven\ReleasePackage\PawHeaven-v1.0.0\`):**
  - `app/`, `bootstrap/app.php`, `bootstrap/providers.php`, `bootstrap/cache/.gitignore`, `config/`, `resources/`, `routes/`, `tests/`
  - `database/factories/`, `database/migrations/` (31 migrations), `database/seeders/`
  - `public/` (`index.php`, `.htaccess`, `robots.txt`, pre-built `public/build/`, `Media/`, `PawHaven Logos/`, `*.png`)
  - `storage/` clean skeleton (`app/`, `app/public/`, `framework/{cache,sessions,views}/`, `logs/` with `.gitignore` files)
  - Root config & lockfiles: `.editorconfig`, `.env.example`, `.gitattributes`, `.gitignore`, `artisan`, `composer.json`, `composer.lock`, `package.json`, `package-lock.json`, `phpstan.neon`, `phpunit.xml`, `pint.json`, `README.md`, `vite.config.js`
  - `docs/release/` (`BUYER_INSTALLATION_GUIDE.md`, `THIRD_PARTY_LICENSES.md`, `RELEASE_MANIFEST.md`)
- **Verified Excluded (`0` present in staging):**
  - `.env`, `vendor/`, `node_modules/`, `database/database.sqlite`, `public/storage` symlink, `storage/logs/*.log`, `bootstrap/cache/*.php`, `.git/`, `.github/`, `.npmrc`, `.phpunit.result.cache`, `test1.png`, `test2.png`, `PAWHAVEN_DEVELOPMENT_PROGRESS.md`, `docs/audits/`.

---

## 3. Licensing & Dependency Audit Summary

- **Composer Production (`101` packages in `composer.lock`):**
  - `MIT` (90), `BSD-3-Clause` (5), `BSD-2-Clause` (2), `Apache-2.0` (1).
  - `nette/schema` (`v1.3.6`) & `nette/utils` (`v4.1.5`): `BSD-3-Clause | GPL-2.0-only | GPL-3.0-only` (use under `BSD-3-Clause`).
  - **`livewire/flux` (`v2.20.1`): Flagged `proprietary`** in `composer.json`. Because `vendor/` is excluded from the release package, buyers install it directly from Packagist; the Vibe96 seller/owner should verify Flux UI Free/Core commercial template redistribution terms and clarify licensing in the Vibe96 listing.
- **Composer Dev (`38` packages):** `MIT` (14), `BSD-3-Clause` (24).
- **npm (`package-lock.json`):** `MIT` (225), `MPL-2.0` (35), `Apache-2.0` (8), `ISC` (8), `BSD-3-Clause` (2), `0BSD` (1), `(MIT OR CC0-1.0)` (1), plus 22 optional platform-native `@yuku-codegen/binding-*` and `@yuku-parser/binding-*` packages (`UNKNOWN` license, build-time only, excluded because `node_modules/` is not distributed).

---

## 4. Independent Installation Validation Results

Tested in a clean disposable directory (`D:\PawHaven\ReleaseVerifyTemp`, deleted after verification) copied from `D:\PawHaven\ReleasePackage\PawHeaven-v1.0.0\`:

1. **Online `composer install --no-dev`:** **Blocked in this local Windows environment** due to `curl error 60: schannel: the revocation status is unknown` when downloading archives from `api.github.com` (and Composer noted `composer.lock` is not up to date with `composer.json`).
2. **Offline-Resolved Package Install (`vendor/` copied for local resolution + fresh SQLite DB):** **PASSED:**
   - `php artisan key:generate --force` -> **OK**
   - `php artisan migrate --force` -> **31/31 migrations applied cleanly**
   - `php artisan db:seed --force` -> **OK**
   - `php artisan config:cache`, `route:cache`, `view:cache` -> **OK**
   - HTTP Kernel smoke check -> `GET /` (`200`), `GET /login` (`200`), `GET /admin/login` (`200`).

---

## 5. Persistent Database & Git Preservation

- **Persistent SQLite (`database/database.sqlite`):** Unchanged (`PRAGMA integrity_check = ok`, `migrations = 28`, `orders = 0`, `payment_refund_transactions = 0`).
- **Git Branch & HEAD:** `master` @ `edff4ff41761135cb560c54834adb51ed0c5b03c`
- **Git Status (before adding this report):** `git_total=244` (`staged=104`, `unstaged=117`, `untracked=55`, reflecting the 3 new `docs/release/` files and Phase 3.3 report). Zero commits, resets, restores, or cleanups performed.

---

## 6. Handoff Readiness Notes

1. **Owner License Decision Needed Before Listing:** Confirm `livewire/flux` (`proprietary`) commercial template terms and set the final commercial license text/name for PawHeaven (replacing starter-kit `"name": "laravel/livewire-starter-kit"` / `"license": "MIT"` in `composer.json` if desired).
2. **Lockfile Refresh:** Run `composer update --lock` in an environment with unrestricted Packagist/GitHub SSL access if you want to clear Composer's lock-file staleness warning before publishing.
