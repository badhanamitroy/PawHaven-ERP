# U0-06 — Test and Quality Report

## 1. Summary of Executed Checks

| Check | Command | Result | Exact Counts / Notes |
|---|---|---|---|
| **TypeScript Strict Check** | `npx tsc --noEmit` | **PASS** | Exit code `0`, `0` errors |
| **Vite Production Build** | `npm run build` (`vp build`) | **PASS** | Exit code `0`, built `3,024` modules in `26.17s` |
| **Pint (U0 Modified + Phase 3B Tests)** | `D:\php85\php.exe vendor\bin\pint --test ...` | **PASS** | `{"tool":"pint","result":"passed"}` |
| **PHPStan (`phpstan.neon`)** | `D:\php85\php.exe vendor\bin\phpstan analyse --no-progress` | **FAIL (4 pre-existing)** | Reduced from `31` → `4` (provenance below); **0** errors in Phase 3B or U0-modified files |
| **Marketplace Blade Fix** | `D:\php85\php.exe artisan test tests/Feature/PetMarketplace/ListingImageUrlTest.php tests/Feature/PetMarketplace/ListingVisibilityAndFavoritesTest.php` | **PASS** | `13` tests, `13` passed, `45` assertions |
| **Phase 3B + ShopSeederTest** | `D:\php85\php.exe artisan test ...` (`4` suites) | **PASS** | `23` tests, `23` passed, `142` assertions |
| **Security, Payment, POS, Admin Batch** | `D:\php85\php.exe artisan test ...` (`9` suites) | **PASS** | `91` tests, `91` passed, `776` assertions |
| **Full PHPUnit Suite (Post-Seeder Fix)** | `D:\php85\php.exe artisan test` (`task-10996`, `:memory:` SQLite) | **FAIL** | `517` tests: **`508` passed** (`4,083` assertions), **`8` failed**, **`1` error** |
| **Disposable SQLite Migrations** | Fresh & upgrade copy tests (`task-10902`) | **PASS** | Fresh `35/35`; Upgrade `28 -> 35` (`PRAGMA integrity_check` = `ok`) |
| **Browser Acceptance (Phase 3B)** | — | **NOT VERIFIED** | Not executed against a disposable browser server |
| **MySQL 8 / MariaDB Compatibility** | — | **NOT VERIFIED** | No MySQL/MariaDB server available locally |

---

## 2. Full PHPUnit Failure & Error Classification (`task-10996`)

### A. Eight `302` Redirect Failures (Stale Test Expectations vs. Intentional Customer Dashboard Redirects)
All 8 failures are **pre-existing** and occur because controllers intentionally redirect authenticated customers from standalone `/settings/*` and `/notifications` routes to `dashboard#*`, while legacy tests still assert `200 OK`:
1. `DeviceSessionTest` (lines 151, 167, 186): `GET /settings/devices` (`devices.index`) → `DeviceSessionsController::index()` redirects customers to `dashboard#devices`.
2. `Batch24NotificationCentreTest` (line 204): `GET /notifications` (`notifications.index`) → `NotificationController::index()` redirects customers to `dashboard#notifications`.
3. `InertiaAccountSettingsTest` (line 40) & `ProfileUpdateTest` (line 22): `GET /settings/profile` (`profile.edit`) → `AccountSettingsController::editProfile()` redirects verified customers to `dashboard#account-settings`.
4. `ProfileUpdateTest` (line 215): `GET /settings/appearance` (`appearance.edit`) → `AccountSettingsController::editAppearance()` redirects customers to `dashboard#appearance`.
5. `ProfileUpdateTest` (line 244): `GET /settings/notifications` (`notifications.edit`) → `AccountSettingsController::editNotifications()` redirects customers to `dashboard#notifications`.

### B. One Environment Error (PHP `gd` Extension)
- **Test:** `Tests\Feature\PetMarketplace\CustomerAdoptionListingTest::test_image_upload_validation_limits_and_safe_deletion` (line 187)
- **Error:** `GD extension is not installed` (`FileFactory::image()`).
- **Environment Status:** `D:\php85\ext\php_gd.dll` **exists**, and `D:\php85\php.ini` is the active ini file, but `gd` is not enabled in `php -m`. Enabling `extension=gd` in `D:\php85\php.ini` will unblock this test safely.

---

## 3. PHPStan 4-Error Provenance (All Predate U0)
1. `app/Services/FulfilmentService.php:61` & `225` (`instanceof.alwaysTrue`): Pre-existing defensive runtime check on `$order->fulfilment_status` (`FulfilmentStatus` enum cast).
2. `app/Services/PricingService.php:584` (`larastan.noUnnecessaryCollectionCall`): Pre-existing intentional `$query->orderBy('id')->lockForUpdate()->get(['id'])->count()` for row-locking reads (documented in lines 581–583).
3. `database/migrations/2026_11_15_000000_add_business_integrity_guards.php:411` (`argument.type`): Pre-existing `DB::unprepared("CREATE TRIGGER ...")` in an already-applied historical migration.
