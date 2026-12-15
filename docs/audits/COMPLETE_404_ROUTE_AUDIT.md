# PawHaven — Complete 404 & Broken Route Audit (READ-ONLY)

**Date:** 2026-12-08  
**Project:** `D:\PawHaven\PH Web Version\WebApp`  
**Mode:** Strictly Read-Only Investigation (no code, routes, views, database, or assets modified)

---

## 1. Executive Summary

Across **262** registered Laravel routes (`php artisan route:list --json`), **364** scanned source files, **827** `route(...)` helper calls, and **39** hardcoded internal path references:

- **Zero** `route('...')` helper calls reference nonexistent route names.
- **Zero** `Inertia::render('...')` calls reference missing `.tsx` page components.
- **1 genuine hardcoded 404 defect** was found in the new Phase B React layout (`resources/js/Layouts/SettingsLayout.tsx:32`): the **"Dashboard"** button for Marketplace Sellers points to `/seller` (`404 Not Found`) instead of `/seller/dashboard`.
- **1 Inertia-to-Blade post-login transition defect** was observed during OTP verification (`/login/email-otp` and `/admin/two-factor` redirect to Blade dashboards `/dashboard`, `/admin`, `/seller/dashboard`, rendering inside an `about:srcdoc` fallback modal).
- **1 visible-sidebar-to-403 mismatch** was confirmed (`resources/views/layouts/admin/nav.blade.php:159-163` renders `Inventory & Stock` -> `/admin/inventory` for Employee Sellers, which returns `403` in `InventoryController.php:27-30`).
- **3 previously flagged suspicious URLs** (`/admin/pos`, `/admin/reports`, `/seller/inquiries`) are **not broken links in the codebase** — those features are intentionally registered at `/admin/sales-desk`, `/admin/sales-reports/{business,branch,my}`, and `/seller/requests`.

---

## 2. Inventory Counts

- **Total registered Laravel routes (`routes.json`):** `262`
- **Total files scanned (`.blade.php`, `.php`, `.ts`, `.tsx`, `.js`):** `364`
- **Total `route('...')` calls audited:** `827` (all `821` named route lookups matched registered names; `6` were `$request->route('param')` parameter lookups)
- **Total hardcoded internal path references audited:** `39` (`1` broken `/seller` path in `SettingsLayout.tsx:32` — matched by regex as prefix/non-exact until exact route match check; all other `38` resolved cleanly)

---

## 3. Investigation of Known Suspicious URLs

| URL | Registered? | Intended Route / Actual Status | Classification |
| --- | --- | --- | --- |
| `/admin/pos` | **No** (`404`) | Feature is registered at **`/admin/sales-desk`** (`admin.sales-desk.index`, `EnsureEmployeeSeller`) | Named differently (no code links to `/admin/pos`) |
| `/admin/reports` | **No** (`404`) | Feature is registered at **`/admin/sales-reports/business`**, **`/admin/sales-reports/branch`**, **`/admin/sales-reports/my`** | Named differently (no code links to `/admin/reports`) |
| `/seller/inquiries` | **No** (`404`) | Feature is registered at **`/seller/requests`** (`seller.requests.index`, `EnsureUserIsSeller`) | Named differently (no code links to `/seller/inquiries`) |
| `/admin/brand` | **Yes** (`200`) | `admin.brand.index` (`EnsureUserIsAdmin`) — accessible to Shop Owner & Secondary Admin (`403` for Staff/Seller/Customer) | Registered & working (note: lacks `owner`-only gate) |
| `/admin/homepage` | **Yes** (`200`) | `admin.homepage.index` (`EnsureUserIsAdmin`) — accessible to Shop Owner & Secondary Admin (`403` for Staff/Seller/Customer) | Registered & working (note: lacks `owner`-only gate) |
| `/admin/sales-desk` | **Yes** (`200`) | `admin.sales-desk.index` (`EnsureUserIsStaffOrAdmin`, `EnsureEmployeeSeller`) — `200` for Employee Seller, `403` for Manager/Seller/Customer | Registered & working |
| `/admin/sales-reports/business` | **Yes** (`200`) | `admin.sales-reports.business` (`EnsureUserIsStaffOrAdmin`, `EnsureBusinessAccess`) — `200` for Shop Owner, `403` for Secondary Admin/Manager/Employee | Registered & working |
| `/settings/profile` | **Yes** (`200`) | `profile.edit` (`auth`, Inertia `Settings/Profile`) — `200` for authenticated users, `302 -> /login` for guests | Registered & working |
| `/dashboard` | **Yes** (`200`) | `dashboard` (`auth`, `verified`, `routes/web.php`) — `200` for authenticated verified users, `302 -> /login` for guests | Registered & working |

---

## 4. Role-Wise Navigation Results

1. **Public Guest:** `/`, `/shop`, `/shop/{slug}`, `/listings`, `/careers`, `/login`, `/register`, `/forgot-password` all returned `200`. Protected routes (`/settings/profile`, `/admin`) redirected to `/login` / `/admin/login`. Zero broken public navigation links.
2. **Customer:** `/dashboard`, `/shop/cart`, `/settings/{profile,appearance,notifications,devices,security}`, `/user/confirm-password` all returned `200`. `/admin` and `/seller/dashboard` returned `403`. Post-OTP Inertia redirect to `/dashboard` rendered in `about:srcdoc` modal.
3. **Shop Owner:** All visible sidebar links (`/admin`, `/admin/homepage`, `/admin/brand`, `/admin/marketplace/listings`, `/admin/marketplace/moderation`, `/admin/business`, `/admin/sales-reports/business`, `/admin/orders`, `/admin/refunds`, `/admin/fulfilment`, `/admin/customers`, `/admin/products`, `/admin/pricing`, `/admin/categories`, `/admin/inventory`, `/admin/marketplace/categories`, `/admin/breeds`, `/admin/community`, `/admin/system`, `/admin/users`, `/admin/careers/vacancies`, `/admin/invitations`, `/admin/audit-logs`, `/notifications`) resolve to registered routes (`200`).
4. **Secondary Admin:** Platform links returned `200`; Owner-only Business/Store routes (`/admin/business`, `/admin/settings/shop`, `/admin/products`, `/admin/orders`, `/admin/refunds`, `/admin/sales-reports/business`) returned `403`; `/admin/brand` and `/admin/homepage` returned `200`.
5. **Branch Manager:** `/admin`, `/admin/orders`, `/admin/inventory`, `/admin/sales-reports/branch`, `/admin/refunds`, `/admin/business`, `/notifications` returned `200`. `/admin/orders/1` (unassigned online order) returned `404`; Owner/Platform/Sales-Desk routes returned `403`.
6. **Employee Seller:** `/admin`, `/admin/sales-desk`, `/notifications` returned `200`. Visible sidebar link `Inventory & Stock` (`/admin/inventory`) returned `403` (`InventoryController.php:27-30`).
7. **Marketplace Seller:** `/seller/dashboard`, `/seller/profile`, `/seller/listings/create`, `/seller/requests`, `/notifications` returned `200`. Clicking **"Dashboard"** in React `SettingsLayout` (`/settings/*`) points to `/seller` (`404 Not Found`).

---

## 5. Complete List of Genuine 404 & Navigation Defects

| ID | URL | Source | Role | Expected | Actual | Root Cause | Severity | Proposed Fix |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| **RT-01** | `/seller` | `resources/js/Layouts/SettingsLayout.tsx:32` | Marketplace Seller | Clicking "Dashboard" in Settings header navigates to `/seller/dashboard` (`200 OK`) | Navigates to `/seller` -> **`404 Not Found`** | `SettingsLayout.tsx:32` hardcoded `'/seller'` instead of `'/seller/dashboard'` (`seller.dashboard` in `routes/seller.php`) | **Medium** | Change `'/seller'` to `'/seller/dashboard'` in `resources/js/Layouts/SettingsLayout.tsx:32` |
| **RT-02** | `/admin/inventory` | `resources/views/layouts/admin/nav.blade.php:159-163` | Employee Seller | Sidebar hides `Inventory & Stock` when role lacks permission (or controller permits read-only branch view) | Sidebar shows `Inventory & Stock`, clicking it returns **`403 Forbidden`** | `nav.blade.php:159` gates on `@can('viewAny', Product::class)` (`true` for Employee Seller), whereas `InventoryController.php:27-30` requires `owner` or `manager` membership | **Low** | Gate the `Inventory & Stock` sidebar item in `nav.blade.php:159` on `$navIsShopOwner \|\| $navIsBranchManager` |
| **RT-03** | `/dashboard`, `/admin`, `/seller/dashboard` | `app/Http/Controllers/Auth/EmailOtpChallengeController.php`, `app/Http/Controllers/Admin/AdminAuthController.php` | Customer, Seller, Admin, Staff | Post-OTP verification redirect loads target dashboard directly | Inertia v3 XHR receives non-Inertia Blade HTML and renders it inside an `about:srcdoc` modal | `EmailOtpChallenge` and `AdminTwoFactorChallenge` are Inertia pages using `useForm.post()`, while controllers return standard `redirect()` to Blade dashboards instead of `Inertia::location()` | **Medium** | Return `Inertia::location($destination)` when `$request->header('X-Inertia')` is present during OTP -> Blade dashboard redirects |

---

## 6. Intentional 403 / 404 Cases (Not Defects)

- **`/passkeys/login/options`, `/passkeys/login` (`404`):** Intentionally disabled in `routes/web.php:241-247` until passkey login satisfies mandatory OTP/TOTP policy (`FortifyServiceProvider.php:58`).
- **`/admin/orders/1` for Alpha Branch Manager / Employee Seller (`404`):** Intentional branch-scoping isolation (online order #1 has `branch_id = null`).
- **`/admin`, `/admin/sales-desk`, `/admin/business` for Customer / Seller / Inactive Staff (`403`):** Intentional `EnsureUserIsStaffOrAdmin` / `EnsureEmployeeSeller` / `EnsureBusinessAccess` enforcement.
- **`/admin/sales-desk` for Branch Manager (`403`):** Intentional `EnsureEmployeeSeller` enforcement (`"An active Employee Seller membership is required."`).
- **`/marketplace`, `/orders`, `/cart` (`404`):** Not registered routes; actual application routes are `/listings`, `/dashboard`, and `/shop/cart`. No internal links point to these URLs.

---

## 7. Unverified or Inaccessible Pages

- Authenticated pages requiring **live WebAuthn hardware passkeys** (`/user/passkeys`, `/passkeys/confirm`) were not exercised end-to-end in the headless browser.
- **`POST /admin/sales-desk/checkout`** (Employee Seller POS order completion) was verified up to cart addition and checkout form readiness; full order submission was not completed in the browser.
- **Secondary Admin permissions on `/admin/brand` and `/admin/homepage`:** Confirmed `200 OK` (permission scope observation documented in acceptance report; not a 404).

---

## 8. Root Cause Analysis & Recommended Fix Order

1. **Fix `RT-01` (`SettingsLayout.tsx:32`):** Update `'/seller'` -> `'/seller/dashboard'` (1-line fix; eliminates the only genuine internal 404 link in the codebase).
2. **Fix `RT-03` (`EmailOtpChallengeController.php` & `AdminAuthController.php`):** Use `Inertia::location(...)` on Inertia post-OTP redirects to Blade dashboards so login transitions never open `about:srcdoc` modals.
3. **Fix `RT-02` (`resources/views/layouts/admin/nav.blade.php:159`):** Align sidebar visibility with `InventoryController::index()` (`owner` / `manager` only).

### Exact Files Likely to Require Modification (When Approved)
- `resources/js/Layouts/SettingsLayout.tsx`
- `app/Http/Controllers/Auth/EmailOtpChallengeController.php`
- `app/Http/Controllers/Admin/AdminAuthController.php`
- `resources/views/layouts/admin/nav.blade.php`

---

## 9. Git & Database Safety Verification

- **Git Branch & HEAD (Before & After):** `master` @ `edff4ff41761135cb560c54834adb51ed0c5b03c`
- **Git Working-Tree Status (`git status --short`):** `268` entries before -> `268` entries before report write (`269` with this new report file; zero commits, resets, pushes, or edits to existing files).
- **Persistent SQLite (`database/database.sqlite`):** `PRAGMA integrity_check` = `ok`, `migrations` = `28`, SHA-256 = `E4031F8DF975A0E068863413C8F0CCEF065D228A1E0C67DE910DA1A5471400EB` (unchanged).
- **Temp Cleanup:** `D:\PawHaven\Temp` removed (`Test-Path` = `False`).
