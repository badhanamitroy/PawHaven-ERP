# PawHeaven — Flux UI → React + TypeScript Migration Roadmap

This roadmap defines a safe, incremental, module-by-module migration sequence that preserves all backend business logic, security boundaries, and database schemas while eliminating `livewire/flux` (`proprietary`) and `livewire/livewire`.

---

## Phase A — Inertia + React + TypeScript Foundation (Zero Route Disruption)
- **Dependencies:** Install `inertiajs/inertia-laravel` (MIT), `@inertiajs/react` (MIT), `react` + `react-dom` (MIT), `typescript` (Apache-2.0, dev), `@vitejs/plugin-react` (MIT, dev), `@headlessui/react` (MIT), `lucide-react` (ISC).
- **Setup:**
  - Add `HandleInertiaRequests` middleware (sharing scoped `auth.user`, `membership`, `flash`, `unreadNotificationsCount`, `brand`).
  - Add Inertia root `resources/views/app.blade.php` (with server-rendered `<title>` / `<meta>` SEO support) alongside existing Blade layouts so unmigrated routes continue working unchanged during incremental rollout.
  - Configure `tsconfig.json`, `vite.config.js` (`react()` plugin + `resources/js/app.tsx`), and shared UI primitives (`Button`, `TextInput`, `Modal`, `Dropdown`, `ToastProvider`, `OtpInput`, `AppShell`, `AdminLayout`).
- **Verification:** `tsc --noEmit`, `npm run build`, existing `482/482` PHPUnit tests still pass.

## Phase B — Authentication, 2FA/Email-OTP, Passkeys & User Settings (Eliminates ~75% of Flux)
- **Scope:**
  - Fortify auth views (`Login`, `Register`, `ForgotPassword`, `ResetPassword`, `ConfirmPassword`, `TwoFactorChallenge`, `VerifyEmail`), `admin/auth/{login,two-factor}`, `auth/invitation-register`.
  - Convert the `4` `Route::livewire` settings routes (`settings/profile`, `settings/appearance`, `settings/notifications`, `settings/security`) and `settings/devices` to standard Laravel controllers returning `Inertia::render('Settings/...')`.
  - Rebuild `PasskeyManager` and `PasskeyLoginButton` around `@laravel/passkeys`.
- **Verification:** Auth, 2FA/OTP, Invitation, DeviceSession, and Profile/Settings PHPUnit tests + browser OTP/Passkey checks.

## Phase C — Public Storefront, Cart, Marketplace Browse & Careers
- **Scope:** `Welcome`, `Shop/Index`, `Shop/Show`, `Shop/Cart`, `Marketplace/Index`, `Marketplace/Show`, `Careers/Index`, `Careers/Offer`.
- **SEO Guard:** Pass dynamic meta title/description/OG props to root `app.blade.php` so crawlers see full metadata without requiring Node SSR on shared hosting.
- **Verification:** `ShopStorefrontCheckoutTest`, `PricingDisplayParityTest`, `CareersRecruitmentTest`, plus desktop/tablet/mobile browser checks.

## Phase D — Customer Dashboard, Notifications & Seller Portal
- **Scope:** `Dashboard` (customer orders, refund requests, physical returns), `Notifications/Index` + `<NotificationBell>`, `Seller/{Dashboard,Profile,Listings,Requests}`.
- **Verification:** `Batch24NotificationCentreTest`, `SellerDashboardTest`, `SellerAndMarketplaceIntegrationTest`, multi-role browser checks.

## Phase E — Admin Portal (All 131 Admin Routes)
- **Sub-phases:**
  1. `Admin/Dashboard` (Owner, Branch Manager, Employee Seller, Platform Admin views) + `<GlobalSearchModal>` + `OwnerSetupWizard`.
  2. `Admin/Orders/{Index,Show}`, `Admin/Refunds/Index`, `Admin/Fulfilment/Index`.
  3. `Admin/SalesDesk/Index` (POS) + `Admin/SalesReports/*` *(keep `receipt` / `payment-receipt` as lightweight Blade print views)*.
  4. `Admin/Products/*`, `Admin/Categories/*`, `Admin/Inventory/*`, `Admin/Pricing/*`.
  5. `Admin/Marketplace/*`, `Admin/Business/*`, `Admin/Invitations/*`, `Admin/Users/*`, `Admin/Careers/*`, `Admin/Brand/*`, `Admin/Homepage/*`, `Admin/Settings/*`, `Admin/AuditLogs/*`, `Admin/System/*`.
- **Verification:** All Admin PHPUnit suites (`PaymentRefundsTest`, `InventoryConcurrencyRegressionTest`, `Batch21–24`, `SalesReportingTest`), role/IDOR checks, and `1440px`/`768px`/`375px` responsive browser checks.

## Phase F — Remove Flux & Livewire + Final Commercial Packaging
- **Scope:**
  - Remove `livewire/flux` and `livewire/livewire` from `composer.json` / `composer.lock`.
  - Remove `@import '../../vendor/livewire/flux/dist/flux.css'` and `@source` Flux lines from `resources/css/app.css`.
  - Delete unused `resources/views/flux/`, `app/Livewire/`, and migrated `.blade.php` views.
  - Update `docs/release/THIRD_PARTY_LICENSES.md` and `BUYER_INSTALLATION_GUIDE.md` (confirming 100% permissive MIT/ISC/Apache-2.0 dependency tree).
  - Run full PHPUnit, `tsc --noEmit`, `npm run build`, MariaDB 11.4 migration/concurrency checks, and Ubuntu CI `composer install --no-dev`.

---

## Per-Module 7-Step Acceptance Gate
Every module in Phases B–E must complete:
1. Capture existing behavior baseline.
2. Implement React + TypeScript page/components.
3. Verify visual parity (brand colors `#245C45`, `#173F32`, `#0F2A20`, `#FAF8F2`, `#F28C75`).
4. Verify functional parity (forms, file uploads, pagination, search, toasts).
5. Verify authorization & security (role, company, branch isolation, CSRF).
6. Verify responsive parity (`1440×900`, `768×1024`, `375×812`).
7. Pass PHPUnit + `tsc --noEmit` + `npm run build`.
