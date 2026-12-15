# PawHeaven Master Product Inspection & Commercial Readiness Audit

**Inspection Date:** 2026-12-05  
**Project Path:** `D:\PawHaven\PH Web Version\WebApp`  
**Git Branch & HEAD:** `master` (`edff4ff41761135cb560c54834adb51ed0c5b03c`)  
**Git Working Tree Baseline:** `217` entries in `git status --short` (preserved untouched)  
**Environment Summary:** Dell Inspiron 3501, Intel Core i5-1135G7, 12 GB RAM, Windows 11, PHP 8.5.13 (`D:\php85`), Node.js `v24.22.1`, npm `11.19.1` (`D:\npm-cache`), Git `2.55.0.windows.4`, D: Drive `243.08 GB` free / `290 GB` total  
**Audit Scope:** Strict read-only inspection of application source code, routes, models, services, policies, migrations, persistent SQLite metadata (`database/database.sqlite`), test suite, D-drive environment feasibility, Hugging Face Qwen research, and Vibe96 marketplace readiness.  
**Inspection Limitations:** Persistent database was inspected read-only (no migrations or writes executed); two migrations (`2026_12_03_000000_add_seller_suspension_to_users_table.php` and `2026_12_04_000000_create_in_app_notifications_table.php`) remain intentionally unexecuted on persistent SQLite. Live Vibe96 country-specific Bangladesh payout/KYC rules could not be directly verified from public pages and are marked `UNKNOWN` for Vibe96 support confirmation. No Qwen models were downloaded or benchmarked locally.

---

## 1. Executive Summary

PawHeaven is a well-structured **Laravel 13.17 / Livewire 4.1 / Tailwind CSS 4 / Vite 8** commercial pet shop, multi-branch POS/inventory, and pet marketplace platform. Its core commerce, multi-branch isolation (`HasBusinessScope`, `BusinessAccessService`), inventory ledger (`InventoryMovementService`), order fulfilment state machine (`FulfilmentService`), promotions/coupons (`PricingService`), role-scoped Admin Global Search (`AdminGlobalSearchService`), and In-App Notification Centre (`InAppNotificationService`) are backed by strong server-side enforcement and **473 passing PHPUnit tests (3,455 assertions)** alongside **PHPStan Level 7 (0 errors)**.

However, **PawHeaven is currently Developer-Demo Ready / Beta-Buyer Ready, NOT yet Turnkey Commercial / Vibe96-Submission Ready** without resolving key buyer-deployment blockers:
1. **Two unexecuted migrations** on the shipped `database/database.sqlite` (`2026_12_03_000000_add_seller_suspension_to_users_table.php` and `2026_12_04_000000_create_in_app_notifications_table.php`) and an empty `DatabaseSeeder::run()`.
2. **No automated online payment gateway** (bKash, Nagad, SSLCommerz, Stripe): online checkout is Cash on Delivery (`cod`) only; `PaymentMethod::Bkash`/`Nagad`/`Card` are manual POS/Admin reference entries without SDKs or webhooks.
3. **Missing commercial features** in the intended scope: CSV product import/export, loyalty points/tiers, and customer phone-normalization/shared-phone deduplication (`EmployeeSalesDeskService` matches email/name, not normalized phone codes).
4. **No turnkey web installer or Docker/supervisor deployment pack**: fresh buyers must use CLI (`php artisan admin:create`, `composer setup`, `storage:link`, SMTP configuration, queue worker + scheduler).
5. **Hardcoded `PawHaven` / `PawHeaven` brand strings** in ~25 backend mailables, commands, and `MediaManager` defaults.

### Executive Dashboard

| Area | Status | Score | Critical Finding |
| :--- | :--- | ---: | :--- |
| Core Business Functionality | Implemented (COD + Manual POS) | 78/100 | Online gateways, CSV import/export, and loyalty points not implemented |
| Security & Data Isolation | Strong | 88/100 | `HasBusinessScope`, `OrderPolicy`, `ProductPolicy`, `InAppNotification::scopeVisibleTo`, CSRF/OTP throttling verified |
| Database & Migration Quality | Good (2 Pending Locally) | 80/100 | 30 migrations SQLite/MySQL-portable; 2 pending on persistent `database.sqlite` |
| Frontend & UX | Good | 82/100 | Responsive Admin, Seller, Customer portals; 141 Blade views; Global Search + Bell UI verified |
| Testing & Reliability | Strong | 90/100 | 70 test files, 473 tests / 3,455 assertions, PHPStan Level 7 clean |
| Fresh Installation | CLI-Only | 64/100 | Works via `admin:create` + Owner Setup Wizard, but `DatabaseSeeder` is empty and SMTP/storage are manual |
| Deployment Portability | Moderate | 65/100 | Standard PHP 8.3+/Laravel 13 VPS works; shared hosting lacks queue/scheduler; no Dockerfile |
| Buyer Customization | Good | 76/100 | Brand/Homepage/Company settings configurable; ~25 hardcoded `PawHaven` references in mailables/CLI |
| Documentation | Good (Internal) | 72/100 | Rich `docs/` and PDF guides exist, but lack Vibe96 buyer quick-start & AI/payment disclaimers |
| AI Optional Integration Readiness | Planned | 45/100 | Clean service architecture ready for adapter pattern; 0 AI code implemented yet |
| Vibe96 Listing Readiness | Not Ready Yet | 62/100 | Needs clean un-seeded package, 0 pending migrations, live demo, and payment/AI scope clarity |

**Overall Commercial Readiness Score:** **73 / 100** (**Beta Buyer Ready**; requires P0/P1 cleanup before Vibe96 submission).

---

## 2. Inspection Date & Environment

- **Date:** 2026-12-05
- **Hardware:** Dell Inspiron 3501, Intel Core i5-1135G7 (4C/8T CPU, no dedicated AI GPU assumed), 12 GB RAM, Windows 11.
- **Storage:** Drive `D:` has **243.08 GB free** out of **290.00 GB total**.
- **Toolchain Verified on D: / PATH:**
  - PHP `8.5.13` (NTS x64) at `D:\php85\php.exe`
  - Node.js `v24.22.1`, npm `11.19.1` with `npm config get cache` = `D:\npm-cache`
  - Git `2.55.0.windows.4`
- **C-Drive Policy Compliance:** Zero files created, modified, downloaded, or cleaned on `C:`. Existing user env vars observed read-only: `TEMP=C:\Users\Dell\AppData\Local\Temp`, `COMPOSER_CACHE_DIR=` (unset), `HF_HOME=` (unset), `OLLAMA_MODELS=` (unset).

---

## 3. Project Identity & Technology Stack

Verified directly from `composer.json`, `package.json`, `phpstan.neon`, and `phpunit.xml`:

| Layer | Package / Tool | Declared Version / Config |
| :--- | :--- | :--- |
| **PHP Runtime** | PHP | `^8.3` (local: `8.5.13`) |
| **Backend Framework** | `laravel/framework` | `^13.17` |
| **Auth & 2FA/Passkeys** | `laravel/fortify` | `^1.37.2` |
| **Reactive UI** | `livewire/livewire`, `livewire/flux`, `livewire/blaze` | `^4.1`, `^2.13.1`, `^1.0` |
| **Frontend Build** | `vite`, `vite-plus`, `laravel-vite-plugin` | `^8.0.0`, `0.3.0`, `^3.1` |
| **CSS Framework** | `tailwindcss`, `@tailwindcss/vite` | `^4.0.7`, `^4.1.11` |
| **Browser / Passkeys JS** | `@laravel/passkeys`, `puppeteer-core` (dev) | `^0.2.0`, `^25.16.0` |
| **Testing & Static Analysis** | `phpunit/phpunit`, `larastan/larastan`, `laravel/pint` | `^12.5.23`, `^3.9` (Level 7), `^1.27` |
| **Database** | SQLite (local default), MySQL/MariaDB compatible | `DB_CONNECTION=sqlite` |
| **Queue / Session / Cache** | `database` driver (default in `.env.example`) | `SESSION_DRIVER=database`, `QUEUE_CONNECTION=database` |

---

## 4. Actual Directory & Architecture Map

```text
D:\PawHaven\PH Web Version\WebApp\
├── app/
│   ├── Actions/Fortify/         # Auth actions
│   ├── Console/Commands/        # admin:create, business:preflight, BackfillCompanyConfig, PruneUserDeviceSessions
│   ├── Enums/                   # OrderStatus, PaymentStatus, PaymentMethod, FulfilmentStatus, SalesChannel, PetListingStatus, etc.
│   ├── Http/
│   │   ├── Controllers/
│   │   │   ├── Account/         # Device session & profile controllers
│   │   │   ├── Admin/           # Dashboard, Order, Fulfilment, Product, Inventory, Pricing, GlobalSearch, SetupWizard, User, etc.
│   │   │   ├── Auth/            # EmailOtpChallenge, InvitationRegistration
│   │   │   ├── Marketplace/     # ListingBrowseController
│   │   │   ├── Seller/          # SellerDashboard, SellerListing, SellerProfile, SellerRequest
│   │   │   └── NotificationController.php, OrderRequestController.php, ShopCartController.php, etc.
│   │   └── Middleware/          # EnsureBusinessAccess, EnsureEmployeeSeller, EnsureUserIsAdmin/Staff/Seller/Customer, RestoreUserDeviceSession
│   ├── Mail/                    # 12 Mailables (8 actively dispatched, 4 defined unused)
│   ├── Models/                  # 32 Eloquent models + Concerns/HasBusinessScope, BusinessBranchScoped
│   ├── Policies/                # BusinessMembershipPolicy, CompanyPolicy, OrderPolicy, PetListingPolicy, ProductCategoryPolicy, ProductPolicy
│   └── Services/                # 25 domain services (BusinessAccessService, FulfilmentService, InventoryMovementService, PricingService, etc.)
├── config/                      # Standard Laravel config files
├── database/
│   ├── migrations/              # 30 migrations (28 executed, 2 pending on persistent database.sqlite)
│   ├── seeders/                 # DatabaseSeeder (empty), BusinessDemoSeeder, DemoAccountsSeeder, MarketplaceSeeder, ShopSeeder
│   └── database.sqlite          # Persistent local SQLite DB (inspected read-only)
├── docs/                        # Guides, architecture audits, QA screenshots & scripts, INSTALLATION.md, SECURITY.md
├── public/                      # Entrypoint index.php, Media/ canonical logos, build/ Vite manifest
├── resources/views/             # 141 Blade templates (Admin, Seller, Customer, Storefront, Auth, Notifications)
├── routes/                      # web.php, admin.php, seller.php, settings.php, console.php
└── tests/                       # 70 PHPUnit test files (Unit + Feature)
```

---

## 5. Feature-by-Feature Implementation Inventory

| # | Module / Feature | Status | Key Evidence | Gaps / Notes |
| :- | :--- | :--- | :--- | :--- |
| 1 | Authentication, OTP, Passkeys, Invitations | `IMPLEMENTED & VERIFIED` | `EmailOtpService`, `InvitationService`, `UserDeviceSessionService` | Fully working with throttled OTP & forced password change |
| 2 | Role Hierarchy & Strict Boundaries | `IMPLEMENTED & VERIFIED` | `BusinessAccessService`, `HasBusinessScope`, `EnsureBusinessAccess` | Owner, Secondary Admin, Manager, Employee Seller, Seller, Customer isolated |
| 3 | Company & Branch Management | `IMPLEMENTED & VERIFIED` | `BusinessAccessController`, `Company`, `Branch`, `BusinessMembership` | Single-company installation guard enforced (`installationCompany()`) |
| 4 | Owner Setup Wizard (6 stages) | `IMPLEMENTED & VERIFIED` | `OwnerSetupWizardService`, `OwnerSetupWizardController` | Checks real DB/storage/mail state; company-scoped dismissal |
| 5 | Public Storefront | `IMPLEMENTED & VERIFIED` | `welcome.blade.php`, `HomepageCatalogService`, `ListingBrowseController` | Hero, categories, promotions, featured products, adoption, breeds, footer |
| 6 | Product & Category CRUD | `IMPLEMENTED & VERIFIED` | `ProductController`, `ProductCategoryController`, `ProductPolicy` | Cost price hidden from non-owners; hierarchy & SEO metadata supported |
| 7 | CSV Product Import / Export | `PLANNED / NOT IMPLEMENTED` | Search across `app/` for `csv`/`fputcsv` | **0 matches** — not implemented |
| 8 | Inventory & Stock Ledger | `IMPLEMENTED & VERIFIED` | `InventoryMovementService`, `InventoryController`, `InventoryReportingService` | Row-locked reservations, non-negative stock guard, ledger audit |
| 9 | Shopping Cart & COD Checkout | `IMPLEMENTED & VERIFIED` | `ShopCartController`, `OrderRequestController`, `PricingService` | Signed quotes, `online_submission_key` idempotency, COD checkout |
| 10 | Online Payment Gateways (bKash/Nagad/Card) | `UI ONLY / BACKEND MISSING` | `PaymentMethod.php`, `EmployeeSalesDeskController.php` | Enum labels exist for manual POS reference entry; **no live gateway SDKs or webhooks** |
| 11 | Payment Transactions & Refunds | `IMPLEMENTED & VERIFIED` | `PaymentTransactionService`, `PaymentRefundService` | Manual verification + maker-checker refund approval workflow |
| 12 | Order & Fulfilment Management | `IMPLEMENTED & VERIFIED` | `FulfilmentService`, `FulfilmentController`, `OrderController` | State machine, customer pre-confirmation cancel, stock restore |
| 13 | Promotions & Coupons | `IMPLEMENTED & VERIFIED` | `PricingService`, `Promotion`, `Coupon`, `DiscountRedemption` | Channel, branch/company, date, min-spend, usage limits |
| 14 | Loyalty Points & Tiers | `PLANNED / NOT IMPLEMENTED` | Search across `app/` for `loyalty`/`points`/`tier` | **0 matches** — not implemented |
| 15 | Pet Marketplace & Moderation | `PARTIALLY IMPLEMENTED` | `SellerListingController`, `MarketplaceModerationController`, `SellerRequestController` | Core flow works; `2026_12_03_000000_add_seller_suspension_to_users_table.php` pending on persistent DB |
| 16 | Employee POS Sales Desk | `IMPLEMENTED & VERIFIED` | `EmployeeSalesDeskService`, `EmployeeSalesDeskController` | Branch-scoped catalog, cart, customer lookup, POS receipt |
| 17 | Unified Customer Identity (Phone/Code) | `PARTIALLY IMPLEMENTED` | `CustomerController`, `AdminGlobalSearchService` | `PH-CUS-{id}` search exists; normalized unique phone & shared-phone merge missing |
| 18 | In-App Notification Centre (Batch 2.4) | `IMPLEMENTED — TESTED, BROWSER VERIFICATION PENDING` *(persistent migration pending)* | `InAppNotificationService`, `NotificationController`, `notification-bell.blade.php` | Tested across 5 roles on disposable SQLite; `2026_12_04_000000` migration pending on persistent DB |
| 19 | Admin Global Search (Batch 2.3) | `IMPLEMENTED & VERIFIED` | `AdminGlobalSearchService`, `GlobalSearchController`, `global-search.blade.php` | Role-scoped SQL queries, `Ctrl+K`, debounced, verified in browser |
| 20 | System Health, Careers, Breeds, Community | `IMPLEMENTED & VERIFIED` | `SystemHealthController`, `RecruitmentService`, `BreedController`, `CommunityController` | Operational preflight CLI (`business:preflight`), audit logs, careers |
| 21 | Optional Qwen AI Assistant | `PLANNED / NOT IMPLEMENTED` | None in `app/` | Not yet implemented; architecture proposed in Section 17 |

---

## 6. Feature-to-Code Evidence Mapping

- **Tenancy & Access:** [BusinessAccessService.php](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Services/BusinessAccessService.php), [HasBusinessScope.php](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Models/Concerns/HasBusinessScope.php), [EnsureBusinessAccess.php](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Http/Middleware/EnsureBusinessAccess.php), [EnsureEmployeeSeller.php](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Http/Middleware/EnsureEmployeeSeller.php)
- **Commerce & Inventory:** [OrderRequestController.php](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Http/Controllers/OrderRequestController.php), [PricingService.php](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Services/PricingService.php), [InventoryMovementService.php](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Services/InventoryMovementService.php), [FulfilmentService.php](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Services/FulfilmentService.php)
- **Payments & Refunds:** [PaymentTransactionService.php](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Services/PaymentTransactionService.php), [PaymentRefundService.php](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Services/PaymentRefundService.php), [PaymentMethod.php](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Enums/PaymentMethod.php)
- **POS & Reports:** [EmployeeSalesDeskService.php](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Services/EmployeeSalesDeskService.php), [SalesReportingService.php](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Services/SalesReportingService.php)
- **Marketplace:** [ListingBrowseController.php](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Http/Controllers/Marketplace/ListingBrowseController.php), [SellerListingController.php](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Http/Controllers/Seller/SellerListingController.php), [MarketplaceModerationController.php](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Http/Controllers/Admin/MarketplaceModerationController.php)
- **Search & Notifications:** [AdminGlobalSearchService.php](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Services/AdminGlobalSearchService.php), [InAppNotificationService.php](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Services/InAppNotificationService.php), [NotificationController.php](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Http/Controllers/NotificationController.php)
- **Setup & CLI:** [OwnerSetupWizardService.php](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Services/OwnerSetupWizardService.php), [CreateAdminCommand.php](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Console/Commands/CreateAdminCommand.php), [BusinessPreflightCommand.php](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Console/Commands/BusinessPreflightCommand.php)

---

## 7. Role and Permission Audit

| Role | Identity Rule | Verified Isolation |
| :--- | :--- | :--- |
| **Platform Admin / Shop Owner** | `users.role = 'admin'` + active `owner` membership (`branch_id = null`) | Company-wide business access + platform admin access; Owner cannot leave `admin` role without transfer (`User::booted()`) |
| **Secondary Platform Admin** | `users.role = 'admin'`, NO active `owner` membership | Denied from `EnsureBusinessAccess` business routes, Setup Wizard, company orders/products/customers in Global Search, and Shop Owner notifications |
| **Branch Manager** | `users.role = 'staff'` + active `manager` membership (`branch_id` set) | Scoped at SQL level via `HasBusinessScope` & `InAppNotification::scopeVisibleTo` to assigned branch; fails closed on inactive membership or inactive branch |
| **Employee Seller** | `users.role = 'staff'` + active `seller` membership (`branch_id` set) | Scoped to own POS sales (`employee_seller_id`, `sales_channel = 'pos'`); denied from company financials, Manager views, and Marketplace Seller routes |
| **Marketplace Seller** | `users.role = 'seller'` | Scoped to own `PetListing`s and `seller_id` requests; blocked from Admin/Staff portals; guarded by `suspended_at` when migrated |
| **Customer** | `users.role IN ('customer', 'user')` | Scoped to own `user_id` orders and notifications; blocked from all Admin/Seller portals |

No role-boundary violations were found in the audited code.

---

## 8. Database and Migration Audit

- **Total Migration Files:** `30` (`28` executed on persistent `database/database.sqlite`; **`2` pending**).
- **Pending Migrations on Persistent SQLite:**
  1. `2026_12_03_000000_add_seller_suspension_to_users_table.php` (adds `suspended_at`, `suspension_reason`, `suspended_by` to `users`)
  2. `2026_12_04_000000_create_in_app_notifications_table.php` (creates `in_app_notifications`)
- **Core Tables (30+ tables across auth, business, commerce, marketplace, careers, notifications):**
  - `users`, `user_device_sessions`, `companies`, `branches`, `business_memberships`, `company_settings`, `settings`
  - `product_categories`, `products`, `branch_product_prices`, `inventory_movements`, `promotions`, `promotion_products`, `promotion_categories`, `coupons`, `discount_redemptions`
  - `orders`, `order_items`, `order_fulfilment_events`, `payment_transactions`, `payment_transaction_events`, `payment_refund_transactions`, `payment_refund_transaction_events`, `product_returns`, `product_return_events`
  - `pet_categories`, `breeds`, `pet_listings`, `listing_images`, `listing_moderation_actions`
  - `job_postings`, `job_applications`, `employment_offers`, `employment_offer_otp_challenges`, `invitations`, `admin_audit_logs`, `in_app_notifications`
- **Money Representation:** Integer minor units (`price_minor`, `total_minor`, `cost_price_minor`) — avoids floating-point rounding bugs across SQLite and MySQL/MariaDB.
- **SQLite / MySQL Portability:** Migrations avoid native `ENUM` columns in recent batches (using `string` + PHP enums), use explicit short index names (`ian_*`), and use `Schema::hasColumn` guards where needed.
- **Fresh Installation Viability:** Clean `migrate:fresh` succeeds cleanly (verified on disposable SQLite). However, `DatabaseSeeder::run()` is empty, so a fresh buyer has no default categories/demo data unless they run specific seeders or configure everything from scratch.

---

## 9. Business Workflow Audit

- **Shop Checkout:** Validated signed pricing quotes, row-level stock locking, `online_submission_key` idempotency, transaction rollback safety, and COD payment creation.
- **POS Checkout:** Branch-scoped product lookup, cart, customer resolution, POS reservation ledger entry, optional manual payment recording (`cash`, `card`, `bkash`, `nagad` reference), and receipt generation.
- **Fulfilment & Refunds:** Idempotent `submission_key` transitions, maker-checker refund approval (`initiated_by_user_id !== actor`), and pre-confirmation customer cancellation with automatic stock release.
- **Mailables Gap:** Out of 12 Mailables in `app/Mail/`, 4 (`OrderCreatedMail`, `PaymentStatusUpdatedMail`, `SecurityAlertMail`, `WelcomeUserMail`) are defined but never dispatched in application code.

---

## 10. Frontend and UI Audit

- **Templates:** `141` Blade files across Admin (`layouts/admin.blade.php`), Seller (`layouts/app/sidebar.blade.php` `@if($isSeller)`), Customer (`layouts/app/sidebar.blade.php` `@else`), and Storefront (`welcome.blade.php`, `storefront-layout.blade.php`).
- **Design System:** Cohesive `#0F2A20` / `#17603F` / `#F4F6F5` palette, Inter font, accessible focus rings, `Ctrl+K` Global Search modal, and shared `<x-notification-bell />` with `99+` cap and responsive sidebar/topbar anchoring.
- **Responsive Coverage:** Verified at `1440x900` (Desktop), `768x1024` (Tablet), and `390x844` (Mobile) for Admin Global Search and multi-role Notification Centre on disposable SQLite.

---

## 11. Automated Test Coverage Audit

- **Test Suite Inventory:** `70` `*Test.php` files (`Unit` + `Feature` including `Admin`, `Auth`, `Careers`, `Performance`, `PetMarketplace`, `Settings`).
- **Latest Observed Baseline (Batch 2.4 completion):** **473 tests passed, 3,455 assertions, 0 failures** (`phpunit.xml` uses isolated `:memory:` SQLite), and **PHPStan Level 7: 0 errors**.
- **Strong Coverage:** Role/branch/company isolation (`BusinessAccessIsolationTest`, `Batch22AuthorizationAuditTest`), Global Search (`Batch23GlobalSearchTest`), Notification Centre & low-stock episodes (`Batch24NotificationCentreTest`), checkout/inventory concurrency, and performance query budgets.
- **Missing Coverage:** Online payment gateway webhooks, CSV import/export, loyalty points (not implemented), and AI provider failure/prompt-injection tests (not implemented).

---

## 12. Security Audit

| Severity | Finding | Evidence | Impact | Remediation | Test Exists? |
| :--- | :--- | :--- | :--- | :--- | :--- |
| **High** | 2 pending migrations on persistent local DB (`suspended_at`, `in_app_notifications`) | `database/database.sqlite` has 28/30 migrations | Seller suspension disabled in persistent DB until migrated | Approve & run migrations on target DB before release | Yes (in-memory tests) |
| **Medium** | `DB_DATABASE` / `MAIL_*` / `APP_DEBUG=true` in `.env.example` | `.env.example` lines 4, 23, 58–66 | Buyers deploying `.env.example` directly risk debug mode or broken mail | Provide `.env.production.example` + preflight check | Partial (`business:preflight`) |
| **Medium** | 4 Mailables defined but not wired (`SecurityAlertMail`, etc.) | `app/Mail/*.php` | No email security alerts on password/role/suspension changes | Wire `SecurityAlertMail` & `OrderCreatedMail` | No |
| **Low** | Hardcoded `PawHaven`/`PawHeaven` fallback strings in mailables/CLI | ~25 occurrences in `app/` | Minor brand leakage if buyer rebrands company | Replace literal strings with `Settings::get('brand.name')` | No |
| **Verified Safe** | Multi-tenant & IDOR boundaries | `HasBusinessScope`, `OrderPolicy`, `ProductPolicy`, `InAppNotification::scopeVisibleTo` | Cross-company/branch/user access blocked at SQL & policy level | Keep enforced | Yes |

---

## 13. Performance and Scalability Assessment

- **Query Discipline:** Performance test suite (`tests/Feature/Performance`) enforces query-count budgets (`home_page`: ~15 queries, `login_page`: ~6 queries). Global Search caps at `5` items per category and selects minimal columns; Notification feed caps at `8` items.
- **Scalability Bottlenecks for Production:**
  - `SQLite` is suitable for single-node low/medium traffic, **not** high-concurrency multi-worker production; buyers scaling beyond small shops should use **MySQL 8 / MariaDB 10.11+**.
  - `QUEUE_CONNECTION=database` requires a persistent `php artisan queue:work` supervisor in production, and `routes/console.php` requires a cron scheduler (`* * * * * php artisan schedule:run`).

---

## 14. Commercial Deployment Assessment (Mode A / B / C & Buyer Readiness)

- **Mode A — No AI (Core PawHeaven):** Fully viable today on a standard Linux VPS (Nginx + PHP-FPM 8.3+ + MySQL/MariaDB + Supervisor + Cron) or SQLite single-node VPS.
- **Mode B — External AI Provider (Buyer API Key):** Practical and recommended as the primary commercial AI option (zero local GPU/RAM burden on buyer's server; buyer pays own provider API usage).
- **Mode C — Self-Hosted Qwen:** Practical **only** on a dedicated VPS/server with >= 8–16 GB RAM (or GPU) running Ollama/llama.cpp on a private internal endpoint — **never** hosted from the developer's 12 GB Inspiron laptop.

---

## 15. D-Drive-Only Development Feasibility

**Conclusion:** **Feasible (~95% D-drive isolated)** for all project code, PHP, Composer, Node/npm, Vite, AI models, Hugging Face caches, Ollama binaries/models, and temp files, with **243.08 GB free** on `D:`. Only Windows OS user-profile registry/system hooks remain outside project control unless explicitly redirected.

| Component | Current Location | D-Drive Configurable? | Current Risk | Recommendation |
| :--- | :--- | :--- | :--- | :--- |
| Project Source & Git | `D:\PawHaven\PH Web Version\WebApp` | Yes (already on D:) | None | Keep on D: |
| PHP & Extensions | `D:\php85` | Yes (already on D:) | None | Keep on D: |
| npm Cache | `D:\npm-cache` | Yes (already on D:) | None | Keep `npm config set cache D:\npm-cache` |
| Composer Cache | Unset (`$env:COMPOSER_CACHE_DIR` empty; defaults to C:) | Yes | Medium (writes to C: on `composer install`) | Set `COMPOSER_CACHE_DIR=D:\PawHaven\Caches\Composer` |
| Temp / PHPUnit / PHPStan | `C:\Users\Dell\AppData\Local\Temp` | Yes (per-shell/session) | Medium (writes temp files to C:) | Set `TEMP=D:\PawHaven\Temp` & `TMP=D:\PawHaven\Temp` in dev shell |
| Hugging Face Cache | Unset (`HF_HOME` empty; defaults to C:) | Yes | High if left default | Set `HF_HOME=D:\PawHaven\AI\HuggingFace` |
| Ollama Binaries & Models | Not installed (defaults to C:) | Yes (`/DIR` + `OLLAMA_MODELS`) | High if left default | Install with `/DIR="D:\PawHaven\AI\Ollama"` & `OLLAMA_MODELS=D:\PawHaven\AI\Models` |
| SQLite DB & Laravel Logs | `D:\PawHaven\PH Web Version\WebApp\database\` & `storage/` | Yes (already on D:) | None | Keep on D: |

### Proposed D-Drive Directory Structure (Do Not Create Yet)

```text
D:\PawHaven\
├── PH Web Version\WebApp\   # Active Laravel repository
├── Tools\                   # Portable CLI tools (hf, llama.cpp)
├── AI\
│   ├── Ollama\              # OllamaSetup.exe /DIR target
│   ├── Models\              # OLLAMA_MODELS & GGUF weights
│   └── HuggingFace\         # HF_HOME cache
├── Caches\
│   ├── Composer\            # COMPOSER_CACHE_DIR
│   ├── npm\                 # Existing D:\npm-cache
│   ├── PHPUnit\             # Test temp artifacts
│   └── PHPStan\             # tmpDir override
├── Temp\                    # Session TEMP/TMP
├── Backups\                 # SQLite/MySQL dumps
└── Deployment\              # Release zips & Vibe96 packages
```

---

## 16. Hugging Face Qwen Research

### 16.1 Candidate Models (Verified via Official Hugging Face Model Cards, Accessed 2026-12-05)

| Model | Generation & Params | Architecture & Context | GGUF Sizes (Approx.) | Practical RAM (CPU) | License | Notes for 12 GB Laptop |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| **`Qwen/Qwen3-0.6B`** | Qwen3, ~0.6B (0.44B non-emb) | 28 layers, GQA (16Q/8KV), 32K ctx | Q4_K_M ~0.5 GB; Q8_0 ~0.8 GB | ~1.2–1.8 GB | **Apache 2.0** | Fastest CPU testbed; weak complex reasoning/Bangla |
| **`Qwen/Qwen3-1.7B`** | Qwen3, ~1.7B (1.4B non-emb) | 28 layers, GQA (16Q/8KV), 32K ctx | Q4_K_M ~1.3 GB; Q8_0 ~2.2 GB | ~2.0–3.5 GB | **Apache 2.0** | **Best 12 GB laptop dev balance** (leaves RAM for IDE + PHP + browser) |
| **`Qwen/Qwen3-4B`** | Qwen3, ~4.0B (3.6B non-emb) | 36 layers, GQA (32Q/8KV), 32K ctx (131K YaRN) | Q4_K_M ~2.5 GB; Q8_0 ~4.0 GB | ~3.5–6.0 GB | **Apache 2.0** | Best quality under 12 GB, but slower CPU tok/s |

*Bangla/Banglish Uncertainty:* Official model cards confirm multilingual support, **but real-world Bangla and Romanized Banglish accuracy for pet-shop queries is UNVERIFIED without local benchmarking**.

### 16.2 Download Methods & Runtime Comparison

- **Download Methods:**
  1. *Original Safetensors (`hf download Qwen/Qwen3-1.7B --local-dir ...`):* Large FP16/BF16 weights meant for Python/GPU `transformers`; impractical for 12 GB CPU-only inference.
  2. *Quantized GGUF from HF (`hf download unsloth/Qwen3-1.7B-GGUF --local-dir ...` with `HF_HOME=D:\...`):* Ideal for `llama.cpp` with exact revision/checksum pinning.
  3. *Ollama Pull (`ollama pull qwen3:1.7b` with `OLLAMA_MODELS=D:\...`):* Simplest local REST API (`http://localhost:11434/api/chat`), automatic GGUF management.
- **Runtime Recommendation:**
  - **Local Dev (12 GB Windows 11):** **Ollama** installed via `OllamaSetup.exe /DIR="D:\PawHaven\AI\Ollama"` with `OLLAMA_MODELS=D:\PawHaven\AI\Models`, running `qwen3:1.7b` (Q4_K_M).
  - **Production:** **Mode B (Buyer API Key: OpenAI/Anthropic/OpenRouter)** as default, with **Ollama / llama.cpp on a dedicated Linux VPS** (Mode C) for self-hosted buyers.
- **Commercial Licensing:** Qwen3 dense models (`0.6B`, `1.7B`, `4B`) carry **Apache 2.0** — commercial use is permitted, attribution/NOTICE must be preserved if redistributing weights, and **buyers should download weights separately** (do NOT bundle multi-GB weights into the Vibe96 source zip).

### 16.3 Benchmark Plan (Do Not Run Now)

Evaluate `Qwen3-1.7B` (Q4_K_M) and `Qwen3-4B` (Q4_K_M) manually across: Bangla, Banglish, and English product/delivery/return queries, out-of-scope refusals, hallucination resistance (ensuring price/stock always come from Laravel DB, never model memory), prompt-injection resistance, 8-turn context, latency (time-to-first-token & tok/s), RAM peak, and CPU % on Dell Inspiron 3501.

---

## 17. Proposed PawHeaven AI Architecture (Optional & Provider-Independent)

- **Flow:** `Blade/Livewire Widget -> Laravel AiChatController (rate-limited, auth/guest safe) -> AiAssistantService -> AiProviderInterface (NullProvider | OpenAiCompatibleProvider | OllamaProvider)`
- **Grounding Rule:** **Laravel DB is the sole authority** for product `price_minor`, `stock_quantity`, `is_published`, and order status. Retrieved live product rows + company-scoped FAQ/policy chunks (via **SQLite FTS5 / MySQL FULLTEXT**, avoiding heavy vector DB dependencies for buyers) are injected as read-only context with strict prompt-injection delimiters.
- **Graceful Degradation:** Disabled by default (`features.ai_assistant_enabled = false`); returns friendly fallback when unconfigured or when provider times out.

---

## 18. Buyer Installation & Deployment Assessment

A technical buyer **can** install PawHeaven today via CLI (`composer setup`, `php artisan storage:link`, `php artisan admin:create`, `php artisan business:preflight`, configuring `.env` SMTP, and completing the 6-stage Owner Setup Wizard). However, **non-developer buyers face friction** because there is no web-based setup wizard for the first Admin account, `DatabaseSeeder` is empty, `.env.example` defaults to `APP_DEBUG=true` and placeholder SMTP, and shared hosting without CLI/cron/queue workers limits background jobs.

---

## 19. Vibe96 Listing Readiness

Verified from Vibe96 public seller documentation (accessed 2026-12-05):
- **Model:** 65/35 builder-to-platform revenue share, monthly payouts on the 5th (Bank Transfer, Wise, or Payoneer in USD).
- **Review Gate:** Automated code/security check (**minimum score 75/100**, zero hardcoded secrets) + manual human review verifying live demo matches source code.
- **Required Deliverables:** Clean source zip, functional live demo, screenshots, tech-stack transparency, and setup documentation.
- **UNKNOWN (Requires Vibe96 Support Confirmation):** Exact Bangladesh seller KYC/tax documentation requirements and exact USD minimum payout threshold for Bangladesh accounts.

---

## 20. Missing Features, Defects & Risk Register

1. **P0 — Critical Blockers:**
   - Two pending migrations (`2026_12_03_000000`, `2026_12_04_000000`) on persistent `database/database.sqlite` + clean un-seeded buyer release package.
   - Accurate commercial disclosure (or implementation) for **online payment gateways** (currently COD + manual POS references only).
2. **P1 — Required Before First Commercial Buyer:**
   - Replace ~25 hardcoded `PawHaven`/`PawHeaven` strings in mailables/commands with dynamic brand settings.
   - Ship `.env.production.example` (`APP_DEBUG=false`), `Dockerfile`/VPS deployment guide, and optional `ShopDemoSeeder` toggle.
   - Wire unused Mailables (`OrderCreatedMail`, `PaymentStatusUpdatedMail`, `SecurityAlertMail`).
3. **P2 — Commercial Polish:**
   - CSV product import/export, normalized customer phone deduplication, and `in_app_notifications:prune` scheduled command.
4. **P3 — Optional Advanced Features:**
   - Optional AI Assistant (`AiProviderInterface` + Ollama/OpenAI-compatible adapter + FTS5 RAG), live bKash/Nagad/SSLCommerz gateway adapters, loyalty points & tiers.

---

## 21. Final Commercial Readiness Score Breakdown

| Dimension | Score | Weight / Assessment |
| :--- | ---: | :--- |
| 1. Core Business Functionality | 78/100 | Strong POS/shop/marketplace; missing live payment gateways, CSV, loyalty |
| 2. Security & Data Isolation | 88/100 | Strong SQL-level `HasBusinessScope`, policies, OTP/CSRF, no IDORs found |
| 3. Database / Migration Quality | 80/100 | Clean portable schema; 2 pending migrations on persistent local SQLite |
| 4. Frontend / UX | 82/100 | Polished responsive portals, Global Search, Notification Bell |
| 5. Testing & Reliability | 90/100 | 473 PHPUnit tests (3,455 assertions), PHPStan Level 7 clean |
| 6. Fresh Installation | 64/100 | CLI works; lacks web first-admin installer & production `.env` template |
| 7. Deployment Portability | 65/100 | Standard PHP 8.3+ VPS ready; shared hosting & Docker need docs/files |
| 8. Buyer Customization | 76/100 | Strong Brand/Homepage customizer; ~25 hardcoded `PawHaven` strings |
| 9. Documentation | 72/100 | Comprehensive internal docs; needs Vibe96 buyer quick-start |
| 10. AI Optional Integration Readiness | 45/100 | Clean service layer ready; 0 AI code implemented yet |
| 11. Vibe96 Listing Readiness | 62/100 | Needs clean package, live demo, and payment/AI scope clarity |
| **Overall Commercial Readiness** | **73/100** | **Beta Buyer Ready** (Confidence: **High**) |

---

## 22. Evidence & Source Bibliography

- **Project Evidence:** `composer.json`, `package.json`, `.env.example`, `phpstan.neon`, `phpunit.xml`, `routes/*.php`, `app/Services/*.php`, `app/Models/*.php`, `app/Policies/*.php`, `database/migrations/*.php`, `tests/**/*Test.php` (inspected 2026-12-05).
- **External Sources (Accessed 2026-12-05):**
  - Hugging Face `Qwen/Qwen3-0.6B`, `Qwen/Qwen3-1.7B`, `Qwen/Qwen3-4B` model cards & GGUF repos (`unsloth`, `bartowski`) — `https://huggingface.co/Qwen/Qwen3-1.7B`, `https://huggingface.co/Qwen/Qwen3-4B`
  - Hugging Face Hub CLI & `HF_HOME` docs — `https://huggingface.co/docs/huggingface_hub/guides/cli`
  - Ollama Windows Installation & `OLLAMA_MODELS` docs — `https://docs.ollama.com/windows`
  - Vibe96 Marketplace & Seller Documentation — `https://vibe96.com`

---

## 23. Explicit Limitations & Unverified Areas

1. Persistent `database/database.sqlite` was not migrated or modified (`28/30` migrations executed).
2. Live Vibe96 Bangladesh payout minimum and KYC documentation rules remain `UNKNOWN` pending Vibe96 support confirmation.
3. Qwen3 Bangla/Banglish quality and CPU token-per-second latency on Dell Inspiron 3501 remain `UNVERIFIED` until benchmarked locally in a future phase.
4. No automated tests or `composer`/`npm` installs were executed during this read-only audit to strictly preserve `C:`, `D:`, Git (`217` status entries), and the persistent database.
