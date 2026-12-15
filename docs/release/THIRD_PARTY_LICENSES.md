# PawHeaven — Third-Party Licenses & Attribution Notices

**Important Licensing Notice:**  
This document summarizes the third-party software licenses observed in `composer.lock` and `package-lock.json`. No new project license has been assigned or altered here (`composer.json` retains the starter-kit `"license": "MIT"` metadata; the seller/owner must specify the final commercial buyer license terms in the Vibe96 listing/agreement).

The release package **excludes `vendor/` and `node_modules/`**; buyers install dependencies directly via Composer and npm.

---

## 1. Composer Production Dependencies (`composer.lock` -> `packages`)

| License | Package Count | Notes |
| :--- | :---: | :--- |
| `MIT` | 90 | Permissive; compatible with commercial distribution (includes `laravel/framework`, `laravel/fortify`, `livewire/livewire`, `livewire/blaze`, `laravel/tinker`, `laravel/chisel`). |
| `BSD-3-Clause` | 5 | Permissive; retain copyright/notice. |
| `BSD-2-Clause` | 2 | Permissive; retain copyright/notice. |
| `Apache-2.0` | 1 | Permissive; retain notice (`dragonmantank/cron-expression` / similar). |
| `BSD-3-Clause \| GPL-2.0-only \| GPL-3.0-only` | 2 | `nette/schema` (`v1.3.6`), `nette/utils` (`v4.1.5`) — multi-licensed; select **`BSD-3-Clause`** for commercial compatibility. |
| **`proprietary`** | **1** | **`livewire/flux` (`v2.20.1`) — FLAGGED FOR OWNER/BUYER REVIEW** (see Section 3). |

---

## 2. Composer Dev Dependencies (`composer.lock` -> `packages-dev`, Not Required in Production)

- `MIT`: 14 packages
- `BSD-3-Clause`: 24 packages
- Includes `phpunit/phpunit`, `larastan/larastan`, `laravel/pint`, `laravel/sail`, `laravel/pail`, `fakerphp/faker`, `mockery/mockery`, `nunomaduro/collision`.

---

## 3. Flagged Dependencies & Redistribution Notes

1. **`livewire/flux` (`v2.20.1`, declared `"license": "proprietary"` in `composer.json`):**
   - `livewire/flux` is installed by the buyer via `composer install --no-dev` from Packagist (`vendor/` is not redistributed in the release package).
   - **Action for Owner/Seller:** Confirm whether Flux UI Free/Core terms permit distribution in a commercial starter template/application on Vibe96, and disclose to buyers that Flux UI Pro (if ever added separately) requires a per-buyer license.

2. **npm Build Dependencies (`package-lock.json`):**
   - Runtime/build-time packages use permissive licenses (`MIT`: 225, `MPL-2.0`: 35, `Apache-2.0`: 8, `ISC`: 8, `BSD-3-Clause`: 2, `0BSD`: 1, `(MIT OR CC0-1.0)`: 1).
   - 22 optional platform-native parser/codegen bindings (`@yuku-codegen/binding-*`, `@yuku-parser/binding-*`, transitive under `vite-plus`) report `UNKNOWN` in `package-lock.json`; these are build-time dev/bundler bindings and are **not** included in `node_modules/`-free release packages or `public/build/` output.
   - `puppeteer-core` (`Apache-2.0`) is listed in `devDependencies` only.

3. **Fonts & Brand Assets:**
   - Admin layout loads `Inter` via Google Fonts CDN (`fonts.googleapis.com`).
   - Brand images in `public/Media/`, `public/PawHaven Logos/`, and `public/*.png` are PawHeaven project assets; buyers should replace brand logos/media via `/admin/brand` before commercial launch.
