# PawHeaven — Full Frontend Migration Audit (Flux UI → React + TypeScript)

**Audit Date:** 2026-12-07  
**Workspace:** `D:\PawHaven\PH Web Version\WebApp`  
**Scope:** Strictly read-only architectural audit and migration blueprint. Zero application code, dependencies, migrations, databases, or Git state were modified.

---

## 1. Current Architecture Assessment

- **Backend Stack:** Laravel `v13.35.0` (MIT), Laravel Fortify `v1.41.0` (MIT), Laravel Passkeys `v0.2.1` (MIT), PHP `>=8.4.1` (verified on `PHP 8.5.13`).
- **Current Frontend Stack:**
  - `livewire/livewire` `v4.4.7` (MIT) + `livewire/blaze` `v1.0.19` (MIT)
  - `livewire/flux` `v2.20.1` (**`proprietary`** — the primary commercial/licensing blocker for Vibe96 multi-buyer distribution)
  - Blade templates (`142` `.blade.php` files across `resources/views/`)
  - Tailwind CSS `4.3.3` (`@tailwindcss/vite` `4.3.3`, MIT) + Vite `8.3.4` (`vite-plus` `0.3.0`, `laravel-vite-plugin` `3.2.0`, MIT)
  - JavaScript: `resources/js/app.js` (currently empty) and `resources/js/passkeys.js` (`@laravel/passkeys` `0.2.0`, MIT, exposing `window.Passkeys`).
- **Key Architectural Finding:** While the codebase has `142` Blade files and `211` route declarations (`51` `web.php`, `131` `admin.php`, `17` `seller.php`, `12` `settings.php`), **only `41` files** contain Flux usages (`152` total matches) and **only `4` routes** use `Route::livewire(...)`. All Admin operational modules (`orders`, `refunds`, `products`, `sales-desk`, `inventory`, `pricing`, `marketplace`, `business`, `users`, `audit-logs`), Seller portal pages, and Storefront/Cart/Notifications pages are already pure Blade + Tailwind + vanilla JS/controllers—making a structured migration to **Laravel 13 + Inertia.js + React + TypeScript** highly feasible without rewriting backend services or database schemas.

---

## 2. Total Flux References & Categorized Breakdown

- **Total Flux Occurrences:** **`152`** across **`41` files** in `resources/views/` (zero occurrences in `app/`).
- **By Area:**
  - **App & Auth Layouts + User Menu:** `layouts/app/header.blade.php` (`20`), `components/desktop-user-menu.blade.php` (`14`), `layouts/app/sidebar.blade.php` (`6`), `layouts/auth/{split,simple,card}.blade.php` (`3` each), `layouts/app.blade.php` (`1`), `partials/head.blade.php` (`1`), `components/app-logo.blade.php` (`2`), `components/auth-header.blade.php` (`2`).
  - **Livewire/Volt Settings Pages:** `⚡two-factor-setup-modal.blade.php` (`13`), `⚡security.blade.php` (`9`), `layout.blade.php` (`9`), `two-factor/⚡recovery-codes.blade.php` (`8`), `partials/settings-heading.blade.php` (`3`), `⚡delete-user-modal.blade.php` (`2`), `⚡notifications.blade.php` (`1`), `⚡profile.blade.php` (`1`), `⚡delete-user-form.blade.php` (`1`), `⚡appearance.blade.php` (`1`).
  - **Auth & Invitation Pages:** `pages/auth/register.blade.php` (`5`), `login.blade.php` (`4`), `reset-password.blade.php` (`4`), `two-factor-challenge.blade.php` (`4`), `auth/invitation-register.blade.php` (`4`), `confirm-password.blade.php` (`2`), `forgot-password.blade.php` (`2`), `verify-email.blade.php` (`1`), `admin/auth/login.blade.php` (`1`), `admin/auth/two-factor.blade.php` (`1`).
  - **Passkeys & Storefront Toast/Scripts:** `components/passkey-registration.blade.php` (`6`), `components/passkey-verify.blade.php` (`1`), `welcome.blade.php` (`2`), `marketplace/{index,show}.blade.php` (`2` each), `components/storefront-layout.blade.php` (`2`).
  - **Published Flux Stubs (`resources/views/flux/`):** `navlist/group.blade.php` (`2`), `icon/{folder-git-2,chevrons-up-down,layout-grid,book-open-text}.blade.php` (`1` each).
- **By Tag / Directive:** `<flux:button` (`20`), `<flux:input` (`16`), `@fluxScripts` (`12`), `<flux:heading` (`11`), `<flux:text` (`8`), `<flux:toast.group` (`6`), `<flux:toast` (`6`), `<flux:navlist.item` (`5`), `@fluxAppearance` (`5`), `<flux:menu.item` (`4`), `Flux::classes` (`4`), `<flux:sidebar.*` (`9`), `<flux:navbar*` (`5`), `<flux:modal*` (`6`), `<flux:icon.*` (`9`), `<flux:otp` (`2`), `<flux:callout` (`2`), plus `1`-`3` uses of `subheading`, `spacer`, `separator`, `menu*`, `avatar`, `dropdown`, `link`, `main`, `navlist`.
- **Implicit CSS Dependency:** `resources/css/app.css:2-7` imports `../../vendor/livewire/flux/dist/flux.css` and `@source`s `vendor/livewire/flux*/stubs/**/*.blade.php`.

---

## 3. Livewire Component Inventory

- **PHP Class Actions:** `app/Livewire/Actions/Logout.php` (1 file).
- **Livewire/Volt SFCs & Templates (`19` files in `resources/views/`):**
  - **Settings (`routes/settings.php`):** `pages/settings/⚡profile.blade.php`, `⚡security.blade.php`, `⚡appearance.blade.php`, `⚡notifications.blade.php`, `⚡delete-user-form.blade.php`, `⚡delete-user-modal.blade.php`, `⚡two-factor-setup-modal.blade.php`, `two-factor/⚡recovery-codes.blade.php`, `pages/settings/layout.blade.php`.
  - **Auth & Layouts:** `pages/auth/{login,register,forgot-password}.blade.php`, `layouts/app/{header,sidebar}.blade.php`, `layouts/auth/{card,simple,split}.blade.php`, `components/desktop-user-menu.blade.php`, `dashboard.blade.php`.

---

## 4. Proposed React Architecture

- **Core Stack:** Laravel `13.x` + `inertiajs/inertia-laravel` (`^2.0` or `^3.x`, matched to `@inertiajs/react`) + `react` (`^19.x`) + `react-dom` (`^19.x`) + `typescript` (`^5.x`) + `@vitejs/plugin-react` + Tailwind CSS `4.3.3` + `lucide-react` + `@headlessui/react` (or custom accessible React primitives).
- **Controller & Backend Preservation:**
  - Keep all `27` Services, Models, Policies, Form Requests, Middleware (`staff_or_admin`, `EnsureBusinessAccess`, `EnsureEmployeeSeller`, `EnsureUserIsSeller`), and `routes/*.php` semantics intact.
  - Replace `return view(...)` with `return Inertia::render('...', [...])` module-by-module via a shared `HandleInertiaRequests` middleware (sharing `auth.user`, active `businessMembership`, `flash`, `unreadNotificationsCount`, and `brandSettings`).
  - **Fortify Integration:** Wire `Fortify::loginView()`, `registerView()`, `twoFactorChallengeView()`, etc. to `Inertia::render('Auth/...')` while keeping Fortify's POST endpoints, rate limiters, and 2FA/Email-OTP flows unchanged.
  - **Server-Side SEO for Public Storefront:** Emit dynamic `<title>`, `<meta name="description">`, and OpenGraph tags in the Inertia root Blade template (`app.blade.php`) so crawlers receive full metadata without requiring a Node SSR daemon on buyer shared hosting (with optional Inertia SSR supported for VPS deployments).
  - **Exceptions Remaining Non-Inertia:** Print/receipt HTML views (`admin.sales-desk.receipt`, `admin.payment-receipt`), file downloads, and JSON APIs (`/admin/search`, `/notifications/feed`, `/orders/quote`, `/shop/cart/quote`, `/.well-known/passkey-endpoints`) remain standard HTTP/JSON responses consumed via `fetch` or `window.open`.

---

## 5. Dependency & Licensing Matrix

| Package | Purpose | Typical Version | License | Commercial Use | Redistribution & Obligations |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `inertiajs/inertia-laravel` | Laravel Inertia adapter | `^2.0` / `^3.x` | **MIT** | Permitted | Retain MIT copyright notice; no copyleft. |
| `@inertiajs/react` | React Inertia client | `^2.0` / `^3.x` | **MIT** | Permitted | Retain MIT notice; must match server major generation. |
| `react` / `react-dom` | UI runtime | `^19.0` | **MIT** | Permitted | Retain MIT copyright notice. |
| `typescript` | Type checking (dev) | `^5.7` | **Apache-2.0** | Permitted | Dev-only (`node_modules/` excluded from release). |
| `@vitejs/plugin-react` | Vite JSX/Fast Refresh | `^4.3` | **MIT** | Permitted | Dev-only; compiled JS output has no runtime license lock-in. |
| `@headlessui/react` | Accessible Dialog/Menu/Tabs | `^2.2` | **MIT** | Permitted | Retain MIT notice; zero proprietary obligations. |
| `lucide-react` | SVG Icon library | `^0.475+` | **ISC** | Permitted | Permissive (MIT-equivalent); retain copyright notice. |
| `@laravel/passkeys` | WebAuthn passkeys (existing) | `0.2.0` | **MIT** | Permitted | Already installed; retain MIT notice. |

*(All proposed packages are permissive MIT/ISC/Apache-2.0—eliminating Flux's `proprietary` restriction completely.)*

---

## 6. Component Replacement Mapping

See complete table in [REACT_MIGRATION_COMPONENT_MAP.md](file:///d:/PawHaven/PH%20Web%20Version/WebApp/docs/audits/REACT_MIGRATION_COMPONENT_MAP.md).

---

## 7. Migration Phases & Dependencies

See module-by-module sequence and dependencies in [REACT_MIGRATION_ROADMAP.md](file:///d:/PawHaven/PH%20Web%20Version/WebApp/docs/audits/REACT_MIGRATION_ROADMAP.md).

---

## 8. Risk Assessment

1. **High — Auth / 2FA / Email OTP / Passkeys Regressions:** Fortify + custom Email OTP (`admin/auth/two-factor`, `/login/email-otp`) + `@laravel/passkeys` (`window.Passkeys`) have strict CSRF, session regeneration, and redirect flows. *Mitigation:* Migrate Auth/Settings with full PHPUnit + browser OTP verification before touching Admin/Storefront.
2. **Medium — Authorization & Inertia Shared Props Leakage:** Sharing `businessMemberships` or `AdminGlobalSearch` props globally must never leak across companies, branches, or to Platform Admins without membership. *Mitigation:* Scope `HandleInertiaRequests::share()` strictly by authenticated role and keep existing `Policy`/`EnsureBusinessAccess` checks authoritative.
3. **Medium — UI/Visual & Responsive Parity:** Admin Portal uses a custom dark-forest sidebar (`#0F2A20`), `.ph-*` design system classes, and custom responsive breakpoints (`1023px`, `760px`). *Mitigation:* Preserve `resources/css/app.css` tokens/classes and verify Desktop (`1440px`), Tablet (`768px`), and Mobile (`375px`) viewports per phase.
4. **Medium — SEO & Shared-Hosting Portability:** Public storefront/marketplace pages need crawlable titles/descriptions without requiring buyers to run a separate Node SSR process. *Mitigation:* Pass SEO meta props to root `app.blade.php` Blade `@head` tags.
5. **Low — Bundle Size:** Code-split Inertia pages via Vite dynamic `import.meta.glob('./Pages/**/*.tsx')` so storefront visitors do not download Admin/Seller bundles.

---

## 9. Testing & Acceptance Criteria

Every migrated module must pass:
1. Existing PHPUnit feature tests (updated from `assertViewIs` / Blade assertions to `assertInertia(...)` where views become Inertia pages, preserving all HTTP status/DB/security assertions).
2. `tsc --noEmit` (TypeScript strict check, 0 errors).
3. `npm run build` (Vite production bundle).
4. Role-based authorization & IDOR checks (Owner, Branch Manager, Employee Seller, Marketplace Seller, Secondary Platform Admin, Customer).
5. Multi-viewport browser verification (`1440×900`, `768×1024`, `375×812`) for visual parity, forms, modals, file uploads, and flash/toast notifications.

---

## 10. Buyer Installation & Marketplace Portability Implications

- **Positive Impact:** Removing `livewire/flux` (`proprietary`) and `livewire/livewire` eliminates the Flux commercial template licensing blocker for Vibe96 multi-buyer distribution.
- **Build Artifact:** Buyers continue to receive pre-built `public/build/` assets (zero Node requirement in production unless customizing UI), and run standard `composer install --no-dev` + `php artisan migrate --force`.
- **License Documentation:** Update `docs/release/THIRD_PARTY_LICENSES.md` and `BUYER_INSTALLATION_GUIDE.md` after migration completes.

---

## 11. Estimated Effort & Likely Bottlenecks

- **Scope Size:** `41` Flux-touched files (`152` hits) + `~101` non-Flux Blade views across Public/Auth, Customer, Seller, and Admin.
- **Estimated Effort:** ~`6` structured phases:
  - Phase A (Foundation + Shared Layouts/UI Primitives): ~15%
  - Phase B (Auth, 2FA/OTP, Passkeys, User Settings): ~20%
  - Phase C (Public Storefront, Cart, Marketplace Browse, Careers): ~20%
  - Phase D (Customer Dashboard, Notifications, Seller Portal): ~15%
  - Phase E (Admin Portal: Orders, Refunds, POS, Inventory, Pricing, Moderation, Business/Users): ~25%
  - Phase F (Remove Flux/Livewire + Final QA + Buyer Package): ~5%
- **Primary Bottlenecks:** Rebuilding Livewire/Volt Settings (`⚡two-factor-setup-modal`, `⚡security`, `⚡profile`) as clean Fortify/Controller + React forms, and updating PHPUnit `assertViewIs`/`assertSee` tests to Inertia assertions (`assertInertia`).

---

## 12. Items Requiring Further Investigation Before/During Migration

1. **Test Suite View Assertions:** Audit how many of the `482` PHPUnit tests assert `assertViewIs(...)` or raw HTML strings (`assertSee(...)`) that will need `assertInertia(fn (Assert $page) => ...)` equivalents.
2. **Fortify Two-Factor QR Code & Recovery Codes:** Confirm whether Fortify's `/user/two-factor-qr-code` and `/user/two-factor-recovery-codes` JSON endpoints work cleanly with React `fetch` + `password.confirm` middleware.
3. **Print/Receipt Views (`sales-desk/receipt`, `payment-receipt`):** Recommend keeping these as lightweight server-rendered Blade print views rather than Inertia pages.
4. **Inertia v2 vs. v3 Selection:** Verify exact `inertiajs/inertia-laravel` + `@inertiajs/react` version pair compatibility with `vite` `8.3.4` and `laravel/framework` `13.35.0` at Phase A start.
