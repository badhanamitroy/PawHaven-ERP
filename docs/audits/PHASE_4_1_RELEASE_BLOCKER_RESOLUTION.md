# PawHeaven — Phase 4.1: Final Dependency, Licensing & Release Blocker Resolution

**Date:** 2026-12-06  
**Project:** `D:\PawHaven\PH Web Version\WebApp`  
**Staged Release Package:** `D:\PawHaven\ReleasePackage\PawHeaven-v1.0.0\`

---

## 1. Issue Verdicts

| Issue | Verdict | Summary |
| :--- | :--- | :--- |
| **1. `composer.lock` vs `composer.json` mismatch** | **Resolved** | Every `require` and `require-dev` package in `composer.json` already matched `composer.lock` (`missing_in_lock_req=`, `missing_in_lock_dev=`). Only `content-hash` was stale. Ran `composer update --lock --no-install` and `composer validate --strict` -> `./composer.json is valid` (0 lock errors). Updated `composer.lock` in `D:\PawHaven\ReleasePackage\PawHeaven-v1.0.0\`. |
| **2. Online `composer install --no-dev --prefer-dist` in local Windows env** | **Environmentally blocked** | Local Windows curl/Schannel failed with `curl error 60: schannel: the revocation status is unknown` fetching from `repo.packagist.org` / `api.github.com` (no TLS bypasses applied). Offline-resolved package install (`migrate --force` 31/31, `db:seed --force`, HTTP `200` on `/`, `/login`, `/admin/login`, `/shop`) passed cleanly. |
| **3. `livewire/flux` (`v2.20.1`) licensing for Vibe96 resale** | **Requires owner/legal approval** | Installed package is Flux Free Core (`livewire/flux v2.20.1`, `"license": "proprietary"`, not Flux Pro), used across `152` lines in `resources/` and `app/`. Official Flux terms allow client/end-user End Products but restrict UI kit/template redistribution and open-source repos. Owner/legal confirmation is required before commercial multi-buyer distribution on Vibe96. |
| **4. Clean release package structure & assets** | **Resolved** | `D:\PawHaven\ReleasePackage\PawHeaven-v1.0.0\` verified: `0` excluded files (`.env`, `vendor/`, `node_modules/`, `database/database.sqlite`, `public/storage`, `.git`, `docs/audits/`), `public/build/manifest.json` present, `composer validate --strict` passes. |

---

## 2. Priority 1 — Composer Reproducibility Details

- **Root Cause:** `composer.json` and `composer.lock` had identical package lists (`require` and `require-dev`), `php: ^8.3`, and `livewire/flux: ^2.13.1` -> `v2.20.1`, but `composer.lock`'s `content-hash` (`09b46aa9ca1844f1ec49d90281d6a76b`) was out of sync with `composer.json`.
- **Correction:** Executed `composer update --lock --no-install` (`Nothing to modify in lock file`, refreshed `composer.lock` hash without altering any dependency version).
- **Verification:** `composer validate --strict` returned `./composer.json is valid` in both the repo and `D:\PawHaven\ReleasePackage\PawHeaven-v1.0.0\`.
- **Environmental Network Block:** `composer install --no-dev --prefer-dist --no-interaction` on this Windows host failed at download time with `curl error 60: schannel: the revocation status is unknown`. A CI or Linux/unrestricted-Schannel runner should execute `composer install --no-dev --prefer-dist` before final archive publication.

---

## 3. Priority 2 — Livewire Flux Licensing Details

- **Installed Package:** `livewire/flux` `v2.20.1` (`"license": "proprietary"` in `vendor/livewire/flux/composer.json`, Flux Free Core — not `livewire/flux-pro`).
- **Codebase Impact:** `152` occurrences of `<flux:`, `@flux`, or `Flux::` across `resources/` and `app/`. Removing Flux is non-trivial and would require rewriting UI components.
- **Terms Summary (`fluxui.dev`):** Permits building End Products (including sold client sites/SaaS) while prohibiting standalone component redistribution, open-source public repos, and UI component libraries/template builders. Because Vibe96 distributes source code to multiple buyers (who run `composer install` themselves rather than receiving `vendor/`), **Owner/Legal sign-off is required** before commercial release.

---

## 4. Priority 3 — Release Package Verification & Preservation

- **Staged Package (`D:\PawHaven\ReleasePackage\PawHeaven-v1.0.0\`):**
  - `excluded=0`, `build_manifest=True`, `composer validate --strict` = `./composer.json is valid`.
- **Independent Install Test (`D:\PawHaven\ReleaseVerifyTemp41`, deleted after test):**
  - `artisan key:generate --force`, `artisan migrate --force` (31/31), `artisan db:seed --force`, and HTTP Kernel checks (`GET /` `200`, `GET /login` `200`, `GET /admin/login` `200`, `GET /shop` `200`) all passed.
- **Persistent SQLite (`database/database.sqlite`):** Unchanged (`integrity=ok`, `migrations=28`, `orders=0`, `refunds=0`).
- **Git State:** `master` @ `edff4ff41761135cb560c54834adb51ed0c5b03c`, `git_total=242` (`staged=104`, `unstaged=117`, `untracked=53` prior to creating this report). Preserved without commits, resets, or cleanups.

---

## 5. Commercial Release Gate

Commercial release is **NOT unconditionally approved** until:
1. **Owner/Legal** confirms `livewire/flux` licensing terms for Vibe96 commercial distribution (or authorizes replacing Flux).
2. A clean `composer install --no-dev --prefer-dist` download test is executed in an environment without the Windows Schannel CRL block.
