# Step 1B — Route & Inertia Redirect Fix Implementation Report

**Date:** 2026-12-08  
**Project:** `D:\PawHaven\PH Web Version\WebApp`  
**Source Audit:** `docs/audits/COMPLETE_404_ROUTE_AUDIT.md`

---

## 1. Root Causes & Fixes Implemented

### RT-01 — Marketplace Seller Dashboard Link in Settings (`404 Not Found`)
- **Root Cause:** `resources/js/Layouts/SettingsLayout.tsx:34-36` hardcoded `'/seller'` for `auth.user?.is_seller`, whereas the registered Marketplace Seller dashboard route is `/seller/dashboard` (`seller.dashboard` in `routes/seller.php`).
- **Fix Applied:** Updated `resources/js/Layouts/SettingsLayout.tsx:35` from `'/seller'` to `'/seller/dashboard'`, preserving `'/admin'` for admins/staff and `'/dashboard'` for customers.

### RT-02 — Employee Seller Visible Inventory Sidebar Link (`403 Forbidden`)
- **Root Cause:** `resources/views/layouts/admin/nav.blade.php:159-163` gated the `Inventory & Stock` link only on `@can('viewAny', \App\Models\Product::class)` (which passes for Employee Sellers), while `app/Http/Controllers/Admin/InventoryController.php:27-30` requires an active `owner` or `manager` membership and returns `403`.
- **Fix Applied:** Wrapped the `Inventory & Stock` sidebar item in `@if($navCanBranchOperations)` (`owner` or `manager`) alongside `@can('viewAny', \App\Models\Product::class)`. Controller authorization, policies, and middleware were left untouched.

### RT-03 — Inertia OTP / 2FA Redirects to Blade Dashboards (`about:srcdoc` Modal)
- **Root Cause:** `LoginResponse::toResponse()`, `TwoFactorLoginResponse::toResponse()`, and `AdminAuthController::verifyTwoFactor()` returned standard Laravel `redirect()->to(...)` responses (`302`) to non-Inertia Blade dashboards (`/dashboard`, `/seller/dashboard`, `/admin`). When submitted via Inertia XHR (`X-Inertia: true`) from React pages (`/login/email-otp`, `/admin/two-factor`, `/login`, `/two-factor-challenge`), Inertia v3 received non-Inertia HTML and rendered it inside an `about:srcdoc` fallback modal.
- **Fix Applied:** Confirmed `Inertia\ResponseFactory::location($url)` in `inertiajs/inertia-laravel v3.8.0` (`ResponseFactory.php:446-453`) returns HTTP `409` with `X-Inertia-Location` when `$request->inertia()` is true (triggering a full-page browser navigation) and preserves standard `302` redirects for non-Inertia requests. Updated:
  - `app/Http/Responses/LoginResponse.php`
  - `app/Http/Responses/TwoFactorLoginResponse.php`
  - `app/Http/Controllers/Admin/AdminAuthController.php` (`verifyTwoFactor`)
  All OTP verification, rate limiting, session regeneration, intended URL validation, and role-based destinations remain intact.

---

## 2. Automated Tests & Quality Checks

- **Added Targeted Test Suite:** `tests/Feature/NavigationAndRedirectFixesTest.php` (`4` tests covering Employee Seller sidebar/403, Shop Owner & Branch Manager Inventory access, Customer & Seller Inertia `X-Inertia-Location` + invalid OTP rejection, and Admin 2FA invalid OTP rejection).
- **TypeScript (`npx tsc --noEmit`):** Passed (`0` errors).
- **Production Vite Build (`npm run build` / `vp build`):** Passed (`50.21s`).
- **Targeted PHPUnit (`NavigationAndRedirectFixesTest`, `tests/Feature/Auth`, `tests/Feature/Admin/AdminAuthenticationTest.php`):** Passed (`85/85` tests, `476` assertions).
- **Full PHPUnit Suite (`php artisan test`):** Passed (`491/491` tests, `3,943` assertions).
- **Pint (`--test`):** Passed on `app/Http/Responses/LoginResponse.php`, `app/Http/Responses/TwoFactorLoginResponse.php`, and `tests/Feature/NavigationAndRedirectFixesTest.php`.
- **PHPStan (`--memory-limit=1G`):** Passed (`0` errors) on `app/Http/Responses/LoginResponse.php`, `app/Http/Responses/TwoFactorLoginResponse.php`, and `app/Http/Controllers/Admin/AdminAuthController.php`.

---

## 3. Browser Verification by Role (Isolated SQLite DB, `1440×900`)

- **Marketplace Seller (`seller@step1b.test`):**
  - Invalid OTP (`000000`) rejected (`"The verification code is incorrect. 4 attempts remaining."`); authentication not granted.
  - Valid OTP (`154853`) redirected directly to `/seller/dashboard` in the main browser window (**no `about:srcdoc` modal**).
  - `/settings/profile` -> clicked header **Dashboard** link -> loaded `/seller/dashboard` (`200 OK`, `0` console errors).
- **Employee Seller (`emp@step1b.test`):**
  - Valid OTP (`557955`) on `/admin/two-factor` redirected directly to `/admin` in the main browser window (**no `about:srcdoc` modal**).
  - `/admin/sales-desk` sidebar confirmed `Inventory & Stock` is **not visible**.
  - Direct navigation to `/admin/inventory` returned **`403 Forbidden`**.
- **Customer, Shop Owner, & Branch Manager:**
  - Verified via automated feature tests (`NavigationAndRedirectFixesTest` covering Customer `X-Inertia-Location: /dashboard`, Owner & Branch Manager Inventory sidebar visibility + `200 OK` access); Customer OTP browser flow and Owner/Manager Inventory browser flows were not separately re-run in live Chrome after the fixes (covered by PHPUnit).

---

## 4. Git & Persistent Database Safety

- **Git Branch & HEAD (Before & After):** `master` @ `edff4ff41761135cb560c54834adb51ed0c5b03c`.
- **Working-tree status (`git status --short`):** `269` entries before -> `271` entries after (`NavigationAndRedirectFixesTest.php` and `ROUTE_FIX_IMPLEMENTATION_REPORT.md` added; zero commits, resets, or pushes).
- **Persistent SQLite (`database/database.sqlite`):** `PRAGMA integrity_check` = `ok`, `migrations` = `28`, SHA-256 = `E4031F8DF975A0E068863413C8F0CCEF065D228A1E0C67DE910DA1A5471400EB` (unchanged; all browser checks ran against disposable `D:\PawHaven\Temp\step1b_isolated.sqlite`, which was deleted).
