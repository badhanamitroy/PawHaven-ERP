# 01 — System Architecture Inventory

## 1. Runtime & Package Stack

### Backend (`composer.json`)
| Package / Runtime | Constraint / Installed | Role |
|---|---|---|
| PHP | `^8.4.1` | Runtime |
| `laravel/framework` | `^13.17` (running `13.35.0`) | Core framework |
| `laravel/fortify` | `^1.37.2` | Auth, 2FA, password reset, email verification |
| `inertiajs/inertia-laravel` | `^3.8` | Server-side Inertia v3 adapter |
| `livewire/livewire` | `^4.1` | Legacy reactive Blade/Volt UI |
| `livewire/flux` | `^2.13.1` (`2.20.1` in `composer.lock`) | **Proprietary** UI component library (to be retired) |
| `larastan/larastan` | `^3.9` | Static analysis (`phpstan.neon`) |
| `laravel/pint` | `^1.27` | Code formatting |
| `phpunit/phpunit` | `^12.5.23` | Automated testing |

### Frontend (`package.json`, `vite.config.js`, `tsconfig.json`)
| Package / Tool | Version / Setting | Role |
|---|---|---|
| `react` / `react-dom` | `^19.3.1` | React 19 UI runtime |
| `@inertiajs/react` | `^3.11.0` | Inertia React client |
| `typescript` | `^7.0.2` (`strict: true`, `noUncheckedIndexedAccess: true`) | Type checking (`tsc --noEmit`) |
| `@headlessui/react` | `^2.2.10` | Accessible headless primitives (MIT) |
| `lucide-react` | `^1.88.0` | Icon library (ISC) |
| `@laravel/passkeys` | `^0.2.0` | WebAuthn passkeys client |
| `tailwindcss` / `@tailwindcss/vite` | `^4.0.7` | Tailwind CSS v4 |
| `vite` / `vite-plus` | `^8.0.0` / `0.3.0` | Bundler (`resources/css/app.css`, `app.js`, `app.tsx`, `passkeys.js`) |

---

## 2. Backend Architecture (`bootstrap/app.php` & `app/`)

- **Routing & Middleware (`bootstrap/app.php`):**
  - Web routes: `routes/web.php`, plus domain route files (`routes/admin.php`, `routes/seller.php`, `routes/settings.php`, etc. loaded via web/bootstrap).
  - Inertia middleware (`HandleInertiaRequests`) registered for web requests alongside Fortify, session/device restoration (`RestoreUserDeviceSession`), and role/membership authorization middleware.
  - Database-backed sessions, cache (`cache`, `cache_locks`), and queues (`jobs`, `job_batches`, `failed_jobs`).
- **Domain Layers:**
  - **Services:** Concentrated business logic in `app/Services/` (e.g., `CompanyConfigService`, `PaymentRefundService`, `SalesReportingService`, `InAppNotificationService`, `MediaManager`, `AdoptionCaseService`, pricing/inventory/return services).
  - **Policies:** Fine-grained Laravel policies (`PetListingPolicy`, `AdoptionInquiryPolicy`, `OrderPolicy`, etc.) backed by `BusinessMembership` role + active state + branch scoping.
  - **Enums:** Backed PHP enums in `app/Enums/` (`PaymentMethod`, `PaymentStatus`, `PaymentRefundStatus`, `InventoryMovementType`, `AdoptionInquiryStatus`, `PetListingStatus`, `PetListingType`, etc.).

---

## 3. Frontend Architecture (Hybrid Transition State)

PawHeaven currently runs **two parallel frontend paradigms**:

1. **Migrated React + TypeScript + Inertia v3 (`resources/js/`):**
   - `18` `.tsx` pages covering `Auth/*` (login, register, OTP challenge, 2FA, password reset, email verification, invitations), `Settings/*` (profile, password, appearance, notifications, 2FA, passkeys, devices, account deletion), and `FoundationSmokeTest`.
   - Shared layouts (`SettingsLayout`, auth layouts) and custom primitives (`Button`, `TextInput`, `FieldError`, `Heading`, `Modal`, `Dropdown`, `Toast`, `UserAvatar`, `BrandLogo`).
   - Transitions back to Blade dashboards use `Inertia::location()` (fixed in Step 1B for OTP/2FA redirects).

2. **Legacy Blade + Livewire Volt + Flux (`resources/views/`):**
   - `152` Flux references (`<flux:`, `@flux`, `Flux::`) across Blade/Volt templates.
   - `8` Livewire Volt (`⚡`) views.
   - Public storefront (`welcome.blade.php`), Marketplace (`marketplace/index.blade.php`, `marketplace/show.blade.php`), Customer Dashboard (`dashboard.blade.php`), Customer Adoptions (`/my/adoptions`), Admin Panel (`layouts/admin/nav.blade.php`), POS, and Seller Portal.

---

## 4. Infrastructure & Database Portability

- Default connection in `config/database.php` is `sqlite` (`database/database.sqlite`) with `foreign_key_constraints` enabled (`DB_FOREIGN_KEYS=true`).
- `mysql` and `mariadb` connections are configured with `utf8mb4` / `utf8mb4_unicode_ci` and `strict => true`.
- **Portability Risk:** `companies` (`installation_guard integer as (1)`) and `business_memberships` (`active_assignment_user_id`, `active_owner_company_id`) use SQLite generated columns (`AS (...)`). Migrating to MySQL 8+ or MariaDB requires verifying generated column syntax (`GENERATED ALWAYS AS (...) VIRTUAL/STORED`) and composite foreign key index requirements.
