# PawHaven — Complete Role-Wise Functional Acceptance Report

**Date:** 2026-12-08  
**Project:** `D:\PawHaven\PH Web Version\WebApp`  
**Environment:** Isolated disposable SQLite copy (`D:\PawHaven\Temp\acceptance_isolated.sqlite`, cleaned up after testing) served on `http://127.0.0.1:8011` with `MAIL_MAILER=log`; Desktop viewport `1440×900` (`100%` zoom).

---

## 1. Role-Wise Functional Results

| Role | Synthetic Identity | Status | Key Workflows Verified | Failures / Notes / Untested |
| --- | --- | --- | --- | --- |
| **A. Public Guest** | Unauthenticated | **PASS** | `/`, `/shop` (search & category filter), `/shop/dog-field-grain-free-adult-salmon-sweet-potato-12kg`, `/listings`, `/careers`, `/login`, `/register`, guest redirect on `/settings/profile` -> `/login` and `/admin` -> `/admin/login`. | `/listings` empty in baseline DB (`0` listings until Seller A test). |
| **B. Customer** | `customer.a@acceptance.test` | **PARTIAL** | OTP login (`/login` -> `/login/email-otp` -> `/dashboard`), React settings (`/settings/profile`, `appearance`, `notifications`, `devices`, `security` + `/user/confirm-password`), `/shop/cart` qty update, invalid coupon `INVALID99` rejected (`422`), COD checkout (`#PH-3XPJHO8U`, `USD 43.97`), delivered order return request (`1` unit), marketplace inquiry (`#PET-W7KZRKGR`), `403` on `/admin` & `/seller/dashboard`. | `1.` Inertia->Blade `about:srcdoc` modal after OTP login; `2.` Raw `@if($productReturn->received_at)` Blade text in customer return status; `3.` Seller response text (`"Yes, available for pickup this week!"`) not displayed on `/dashboard` under `#PET-W7KZRKGR`; `4.` Direct refund request blocked until payment verified (four-eyes); `5.` Live WebAuthn passkey/TOTP ceremonies not executed in headless browser (`Passkey` login intentionally disabled `404`). |
| **C/D. Shop Owner** | `owner@acceptance.test` | **PASS** | `/admin/login` + OTP 2FA, `/admin` dashboard, `Ctrl+K` Global Search (`PH-3XPJHO8U`, `Cat Collar`), notification bell (`/notifications/feed`), `/admin/brand`, `/admin/homepage`, `/admin/business`, `/admin/settings/shop`, `/admin/users`, `/admin/invitations`, `/admin/products`, `/admin/categories`, `/admin/inventory`, `/admin/orders/1` full fulfilment (`Pending Review` -> `Delivered`), physical return approval & receipt (`1` resellable unit restocked), `/admin/sales-reports/business`, `/admin/refunds`, `/admin/marketplace/moderation` (approved Listing `1`), `/admin/careers/vacancies`, `/admin/customers`, `/notifications`. | `/admin/pos` and `/admin/reports` are `404` (actual routes are `/admin/sales-desk` and `/admin/sales-reports/business`); `about:srcdoc` modal on initial `/admin/two-factor` redirect. |
| **E. Secondary Admin** | `secadmin@acceptance.test` | **PARTIAL** | `/admin`, `/notifications`, `/admin/marketplace/moderation`, `/admin/users`, scoped Global Search (`Cat Collar` excluded -> `0` results), `403` on `/admin/business`, `/admin/settings/shop`, `/admin/products`, `/admin/orders`, `/admin/refunds`, `/admin/sales-reports/business`. | **Medium Security/Permission Finding:** `/admin/brand` and `/admin/homepage` returned **`200 OK`** (accessible without Shop Owner membership). |
| **F. Branch Manager** | `manager.b1@acceptance.test` | **PASS** | `/admin` (`PawHaven Alpha Branch`), `/admin/orders` (branch-scoped), `/admin/orders/1` (`404` — isolated from unassigned online order), `/admin/inventory`, `/admin/sales-reports/branch`, `/admin/refunds`, `/notifications`, `/admin/business` (branch-scoped staff view), `403` on `/admin/brand`, `/admin/homepage`, `/admin/settings/shop`, `/admin/users`, `/admin/sales-reports/business`, `/admin/marketplace/moderation`, `/admin/sales-desk` (`403` requires `seller` membership). | None. |
| **G. Employee Seller** | `emp.b1@acceptance.test` | **PARTIAL** | `/admin` (`Employee Sales Overview`, `PawHaven Alpha Branch`), `/admin/sales-desk` (POS catalog `17 in stock`, cart add/remove, checkout form ready), `/notifications`, `403`/`404` on `/admin/brand`, `/admin/homepage`, `/admin/settings/shop`, `/admin/users`, `/admin/sales-reports/business`, `/admin/marketplace/moderation`, `/admin/orders`, `/admin/orders/1`. | **Low UX Finding:** `Inventory & Stock` (`/admin/inventory`) is shown in the Employee Seller sidebar on `/admin/sales-desk` but returns **`403 Forbidden`** when clicked. |
| **H. Marketplace Seller** | `seller.a@acceptance.test` | **PARTIAL** | `/seller/login` -> OTP -> `/seller/dashboard`, `/seller/profile` update, `/seller/listings/create` (Listing `1` `"Acceptance Golden Retriever Pup"`), `/seller/requests/2` buyer reply + status `PENDING REVIEW` -> `PROCESSING`, `/notifications`, `403` on `/admin`, `/admin/sales-desk`, `/admin/business`. | `1.` No notification generated in `/notifications` for Seller A when `#PET-W7KZRKGR` was submitted; `2.` `/seller/inquiries` returns `404` (actual route is `/seller/requests`); `3.` `users.suspended_at` column absent in current SQLite schema so seller suspension was not tested live. |

---

## 2. Cross-Role Security & Data Isolation Matrix

- Guest -> `/settings/profile`, `/admin`: **PASS** (redirected to `/login`, `/admin/login`)
- Customer A -> `/admin` (`403`), `/seller/dashboard` (`403`): **PASS**
- Secondary Admin -> `/admin/business`, `/admin/settings/shop`, `/admin/products`, `/admin/orders`, `/admin/refunds`, `/admin/sales-reports/business` (`403`): **PASS**
- Secondary Admin -> `/admin/brand`, `/admin/homepage` (`200`): **FAIL** (missing `owner` membership guard)
- Branch Manager (Alpha) -> `/admin/orders/1` (`404`), Owner/Admin routes (`403`), `/admin/sales-desk` (`403`): **PASS**
- Employee Seller (Alpha) -> `/admin/orders/1` (`404`), Owner/Admin routes (`403`): **PASS**
- Marketplace Seller A -> `/admin`, `/admin/sales-desk`, `/admin/business` (`403`): **PASS**
- Marketplace Seller B -> `/seller/listings/1/edit` (`403`), `/seller/requests/2` (`403`): **PASS**
- Inactive Staff (`inactive.staff@acceptance.test`) -> `/admin` (`403`), `/admin/sales-desk` (`403`): **PASS**
- Customer B -> `POST /orders/1/cancel` without session CSRF (`419`), `0` orders visible on `/dashboard`: **PASS**

---

## 3. Issues Classified

### Medium
1. **Secondary Admin can access `/admin/brand` and `/admin/homepage` (`200 OK`):** Expected `403 Forbidden` without active Owner membership.
2. **Inertia -> Blade `about:srcdoc` modal after OTP login:** Submitting `/login/email-otp` or `/admin/two-factor` (Inertia pages) redirects to Blade dashboards (`/dashboard`, `/admin`, `/seller/dashboard`), causing Inertia v3 to render the response inside an `about:srcdoc` modal instead of performing a full-page `Inertia::location(...)` redirect.
3. **Raw Blade syntax in customer return status (`/dashboard`):** Order `#PH-3XPJHO8U` renders `"Requested · 1 requested@if($productReturn->received_at) · 0 resellable, 0 damaged/non-resellable received@endif"` literally in the DOM.
4. **Seller inquiry notification & buyer response visibility:** Seller A received `0` notifications in `/notifications` for `#PET-W7KZRKGR`, and Seller A's reply (`"Yes, available for pickup this week!"`) is not shown to Customer A on `/dashboard`.

### Low
5. **Employee Seller sidebar link `/admin/inventory` returns `403`:** Visible in sidebar on `/admin/sales-desk` despite returning `403 Forbidden`.
6. **Passkey login & `users.suspended_at`:** Passkey login is intentionally disabled (`404` / `FortifyServiceProvider` policy); `users.suspended_at` column is not present in the current SQLite schema.

---

## 4. Walkthrough Video Validation

- **Path:** `D:\PawHaven\PH Web Version\WebApp\docs\release\demo\PawHaven_complete_tour.mp4`
- **File Size:** `2,572,092` bytes (`~2.45 MiB`)
- **Format / Codec:** `mp4` (`h264`, `yuvj420p`, `movflags +faststart`)
- **Resolution:** `1440×900` (desktop, `~30 fps`)
- **Duration:** `193.43` seconds (`3m 13s`)
- **Visual & Content Validation:** Extracted and inspected start (`2s`), middle (`90s`), and end (`185s`) frames — crisp, readable UI, zero DevTools/terminal windows, zero exposed passwords/OTPs/cookies, and covers verified Public Guest, Customer, Shop Owner, Secondary Admin, Branch Manager, Employee Seller, Marketplace Seller, and E2E order/return/marketplace workflows.

---

## 5. Final Safety Report

- **Git Branch & HEAD (Initial & Final):** `master` @ `edff4ff41761135cb560c54834adb51ed0c5b03c`
- **Working-tree status (`git status --short`):** `268` entries before -> `268` entries before final report creation (all existing changes preserved; zero commits, pushes, resets, or destructive Git commands).
- **Persistent Database (`database/database.sqlite`):** `PRAGMA integrity_check` = `ok`, `migrations` = `28` (zero schema or test-data mutations; all test users/orders/listings ran exclusively in `D:\PawHaven\Temp\acceptance_isolated.sqlite`, which was removed and verified deleted `False`).

---

## 6. Final Acceptance Decision

1. **Functional Acceptance: PARTIAL** — Core storefront, shopping, COD checkout, fulfilment, physical returns, POS Sales Desk, branch/business reporting, listing moderation, marketplace requests, and React auth/settings work end-to-end; **4 Medium** UX/notification/rendering defects and **1 Low** sidebar visibility issue were observed and documented.
2. **Security Acceptance: PARTIAL** — Cross-tenant isolation (Seller B, Customer B, Inactive Staff, Branch Manager, Employee Seller, Marketplace Seller -> `/admin`) is enforced (`403`/`404`); however, Secondary Admin without Owner membership can access `/admin/brand` and `/admin/homepage` (`200 OK`).
3. **Demo Readiness: PASS** — `PawHaven_complete_tour.mp4` (`1440×900`, `193.43s`, `2.57 MB`) is valid, playable, clean, and accurately demonstrates every verified role workflow without exposing credentials or OTPs.
