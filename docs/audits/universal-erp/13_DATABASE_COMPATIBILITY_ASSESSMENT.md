# 13 — Database Compatibility Assessment (Pre-U1 Architecture Gate)

**Audit Date:** 2026-12-13  
**Audit Mode:** Strictly Read-Only (zero code, migration, configuration, or persistent database changes)  
**Target Engines Evaluated:** SQLite (current local/test), MySQL 8.4 LTS (InnoDB), MariaDB 11.4  

---

## 1. Executive Summary

PawHeaven's database layer is **architecturally multi-driver aware**—especially in its core integrity migration (`database/migrations/2026_11_15_000000_add_business_integrity_guards.php`) and strict `ONLY_FULL_GROUP_BY`-compliant reporting (`app/Services/SalesReportingService.php`)—**but only SQLite has been verified at runtime**. Neither MySQL 8.4 LTS nor MariaDB 11.4 is installed in the current environment (**NOT TESTED** at runtime).

For a commercial **Universal Business Commerce & ERP Platform** handling concurrent POS sales, online checkouts, stock deductions, and maker-checker payment/refund approvals:
- **SQLite** is **unsuitable as the primary multi-user commercial production engine** because `lockForUpdate()` is a no-op on SQLite (file-level write locking causes `SQLITE_BUSY` contention under concurrent POS + web traffic).
- **MySQL 8.4 LTS (InnoDB)** is the **recommended primary commercial production target** (row-level `SELECT ... FOR UPDATE` locking, mature `utf8mb4_unicode_ci` collation, broad VPS/managed hosting support).
- **Strategy C (Hybrid: SQLite for local dev/testing + MySQL 8.4 LTS primary commercial production + MariaDB 11.4 separately verified optional target)** is recommended, advisory only, pending owner approval and CI verification on live MySQL 8.4 and MariaDB 11.4 containers.

---

## 2. Current Environment & Git / Persistent SQLite Baseline

- **Git:** Branch `master` @ `edff4ff41761135cb560c54834adb51ed0c5b03c`; `git status --short` count = `296`.
- **Laravel & PHP:** Laravel `13.35.0` (`composer.json` `^13.17`), PHP `8.5.13` (`D:\php85\php.exe`), `pdo_sqlite` and `sqlite3` enabled.
- **Local MySQL / MariaDB Binaries:** `where.exe mysql`, `where.exe mariadb`, `where.exe mysqld` returned empty (**NOT AVAILABLE** locally; no servers installed).
- **Persistent SQLite (`database/database.sqlite`):**
  - Size: `856,064` bytes
  - Last Modified: `2026-12-11 22:40:03`
  - SHA-256: `2F227585EA061F10BDD18812A0CEAE5DE237FD9FA4192E7B260B7B080038F613`
  - `PRAGMA integrity_check`: `ok`
  - Applied Migrations: `28` | Pending Migrations: `7` | Total Migration Files: `35`

---

## 3. Database Architecture Map

| Domain Area | Core Tables | Portability Assessment |
|---|---|---|
| 1. Company & Branch Management | `companies`, `branches`, `company_settings` | **Driver-specific guards** (`installation_guard` virtual column; composite unique `(id, company_id)`) |
| 2. Business Memberships & RBAC | `business_memberships`, `invitations`, `users` | **Driver-specific triggers & virtual columns** (`active_assignment_user_id`, `active_owner_company_id`, `BEFORE INSERT/UPDATE` triggers) |
| 3. Product Catalogue & Pricing | `product_categories`, `products`, `branch_product_prices`, `promotions`, `coupons`, `discount_redemptions` | **Mostly portable**; `parent_id` FK drop branches on `sqlite` in `2026_12_02_000000` |
| 4. Inventory & Stock Movements | `inventory_movements`, `product_returns`, `product_return_events` | **Portable schema**; concurrency relies on `lockForUpdate()` (InnoDB row lock vs. SQLite file lock) |
| 5. Orders & Checkout | `orders`, `order_items`, `order_fulfilment_events` | **Portable schema**; concurrency relies on `lockForUpdate()` |
| 6. POS & Employee Sales | `orders` (`sales_channel='pos'`, `pos_submission_key`, `employee_seller_id`) | **Portable schema**; concurrency relies on `lockForUpdate()` + unique `pos_submission_key` |
| 7. Payment Transactions & Refunds | `payment_transactions`, `payment_transaction_events`, `payment_refund_transactions`, `payment_refund_events` | **Portable schema**; maker-checker & refund caps rely on `lockForUpdate()` |
| 8. Marketplace & Adoption | `pet_categories`, `breeds`, `pet_listings`, `listing_images`, `saved_pets`, `adoption_inquiries`, `adoption_inquiry_messages`, `adoption_case_assignments`, `adoption_case_notes` | **Portable schema**; `restrictOnDelete()` protects history |
| 9. Notifications & Background Jobs | `in_app_notifications`, `jobs`, `job_batches`, `failed_jobs` | **Portable** (`json('meta')`) |
| 10. Reporting & Analytics | Queries over `orders`, `payment_transactions`, `payment_refund_transactions` | **Portable** (`ONLY_FULL_GROUP_BY`-compliant `selectRaw`/`groupBy`) |
| 11. Settings & Audit Logs | `settings`, `admin_audit_logs`, `user_device_sessions`, `passkeys` | **Portable** (`upsert()` on `settings.key`, `json('credential')`) |

---

## 4. Migration Compatibility Matrix (All `35` Migrations Inspected)

- **31 of 35 migrations** use standard Laravel Schema Builder DDL (`id()`, `foreignId()`, `string()`, `integer()`, `boolean()`, `json()`, `unique()`, `index()`, `restrictOnDelete()`). `tests/Feature/MigrationCompatibilityTest.php:14-53` verifies that all explicit and auto-generated index/foreign-key identifiers respect MySQL's 64-character limit.
- **Database-specific & JSON migrations:**

| Migration | Operation | SQLite | MySQL 8.4 | MariaDB 11.4 | Risk | Required Action |
|---|---|---|---|---|---|---|
| `2026_11_15_000000_add_business_integrity_guards.php:46-67,484-501` | `virtualAs()` generated columns (`installation_guard`, `active_assignment_user_id`, `active_owner_company_id`) + `unique()` indexes | **Verified** | **Not yet verified** (syntax valid for InnoDB 8.4) | **Not yet verified** (MariaDB supports `VIRTUAL` indexed columns, but DDL edge cases differ) | **High** | Test `up()`/`down()` on live MySQL 8.4 & MariaDB 11.4 |
| `2026_11_15_000000_add_business_integrity_guards.php:296-460` | `DB::unprepared()` `BEFORE INSERT/UPDATE` triggers (`RAISE(ABORT)` vs `SIGNAL SQLSTATE '45000'`) | **Verified** | **Not yet verified** (requires `TRIGGER` / `SUPER`/`LOG_BIN_TRUST_FUNCTION_CREATORS` on some hosts) | **Not yet verified** (same `TRIGGER` privilege & `SIGNAL` checks) | **High** | Document `TRIGGER` privilege requirement; test on MySQL 8.4 & MariaDB 11.4 |
| `2026_11_15_000000_add_business_integrity_guards.php:27-28` | `->change()` on `business_memberships.role` and `is_active` | **Verified** | **Not yet verified** | **Not yet verified** | **Medium** | Verify `change()` with existing triggers/FKs on MySQL/MariaDB |
| `2026_12_02_000000_add_category_hierarchy_and_product_metadata.php:59-76` | Driver check (`sqlite` vs non-`sqlite`) dropping `parent_id` FK & `product_categories_hierarchy_idx` | **Verified** | **Not yet verified** | **Not yet verified** | **Low** | Verify `down()` order on MySQL/MariaDB |
| `2024_01_01_000000_create_passkeys_table.php:19`, `2026_10_29_030100:91`, `2026_11_23_000000:93`, `2026_11_29_000000:33`, `2026_12_04_000000:22` | `$table->json(...)` columns | **Verified** (stored as TEXT) | **Not yet verified** (native JSON) | **Not yet verified** (LONGTEXT alias) | **Low** | No JSON path queries used in SQL; safe |

---

## 5. Raw SQL & Trigger Inventory

1. **`database/migrations/2026_11_15_000000_add_business_integrity_guards.php`:**
   - Lines `53, 56`: Partial unique indexes (for `sqlsrv` only).
   - Lines `100-101`: `DB::raw('legacy_role_before_resolution')`, `DB::raw('legacy_active_before_resolution')` in `down()`.
   - Lines `146-147`: `DROP INDEX IF EXISTS ... ON business_memberships`.
   - Lines `299-328`: SQLite `CREATE TRIGGER IF NOT EXISTS business_memberships_guard_insert` / `_update` using `RAISE(ABORT, ...)`.
   - Lines `332-335, 409-420`: MySQL/MariaDB `CREATE TRIGGER business_memberships_guard_{insert|update}` using `SIGNAL SQLSTATE '45000'`.
   - Lines `340-355`: PostgreSQL trigger function.
   - Lines `429-459`: SQLite & MySQL/MariaDB `invitations_branch_company_guard_{insert|update}` triggers.
   - Lines `473-480`: `DROP TRIGGER IF EXISTS ...`.
2. **Application Code Raw Expressions:**
   - `app/Console/Commands/BusinessPreflightCommand.php:39,48`: `havingRaw('COUNT(*) > 1')` — standard SQL, portable.
   - `app/Http/Requests/Admin/StoreInvitationRequest.php:80`: `whereRaw('LOWER(email) = ?', [$email])` — portable across all 3 engines.
   - `app/Services/SalesReportingService.php:110-241`: `selectRaw(...)` with `SUM(CASE WHEN ... END)` and `COALESCE(...)` — portable and `ONLY_FULL_GROUP_BY` compliant.
   - `app/Http/Controllers/CareersController.php:20,31,42` & `BusinessAccessController.php:68,72,83`: `whereExists(... selectRaw('1'))` — standard SQL, portable.

---

## 6. Query Portability Findings

- **`lockForUpdate()` Usage (Pervasive & Critical):** Used in `OrderRequestController.php` (lines `93, 105, 120, 302, 330, 343`), `EmployeeSalesDeskService.php` (`110, 119, 130, 139, 331`), `InventoryMovementService.php` (`34, 46-51, 160, 225, 259, 306, 310, 360-426`), `PaymentTransactionService.php` (`90, 99, 186, 312, 431-448`), `PaymentRefundService.php` (`61-62, 174-176, 263-265, 362-364, 443-458`), `PricingService.php` (`584`), `AdoptionCaseService.php` (`92, 135, 241, 251, 272`), `AdoptionInquiry.php` (`267`), and `RecruitmentService.php` (`399-470`).
  - **SQLite Behavior:** `lockForUpdate()` is ignored; concurrency relies on SQLite's database-wide write lock (causes `SQLITE_BUSY` under concurrent writes).
  - **MySQL 8.4 / MariaDB 11.4 Behavior:** Enforces true InnoDB row-level `SELECT ... FOR UPDATE` locks inside `DB::transaction()`.
- **Upsert (`app/Services/SettingsService.php:185`):** `Setting::query()->upsert($records, ['key'], ['value', 'group', 'updated_at'])` — portable across SQLite, MySQL 8.4, and MariaDB 11.4 (provided `settings.key` has a unique index).
- **Case Sensitivity (`LIKE` / `=`)**: SQLite `LIKE` is case-insensitive for ASCII only; MySQL/MariaDB `utf8mb4_unicode_ci` is case-insensitive for both `=` and `LIKE`. Authentication (`email`) and coupon codes should remain normalized lowercase in PHP.
- **Aggregate `toBase()` (`app/Services/SalesReportingService.php:181,210`):** Returns `stdClass` aggregate rows; portable across all 3 drivers.

---

## 7. Critical Business Transaction & Concurrency Analysis

| Workflow | Locking & Idempotency Mechanism | SQLite Suitability | MySQL 8.4 / MariaDB 11.4 Suitability |
|---|---|---|---|
| **A. Inventory** (deduction, reservation, release, returns, adjustments) | `DB::transaction()` + `Product::lockForUpdate()` + `InventoryMovement` unique `reference_key` (`InventoryMovementService.php`) | Local/demo only; `lockForUpdate()` is a no-op | **Required for production** (prevents overselling under concurrent checkout + POS) |
| **B. Orders & POS** (concurrent order creation, status transitions, POS sales) | `DB::transaction()` + `lockForUpdate()` + `pos_submission_key` / `online_submission_key` (`EmployeeSalesDeskService.php`, `OrderRequestController.php`) | Local/demo only | **Required for production** |
| **C. Payments & Refunds** (TxID uniqueness, maker-checker, partial refunds, concurrent refund requests) | `DB::transaction()` + `Order`, `PaymentTransaction`, `PaymentRefundTransaction` `lockForUpdate()` + `submission_key` (`PaymentTransactionService.php`, `PaymentRefundService.php`) | Local/demo only | **Required for production** (prevents double-refund race conditions) |
| **D. Multi-Branch Isolation** (`Company`, `Branch`, `BusinessMembership`) | `BusinessMembership` `lockForUpdate()` + DB triggers + composite FK `(branch_id, company_id)` | Local/demo only | **Required for production** (conditional on live trigger verification) |

**Database-Independent Race Consideration:** `PricingService.php:584` locks the campaign/coupon and reads `DiscountRedemption` counts; under `REPEATABLE READ` (InnoDB default), `SELECT ... FOR UPDATE` acquires gap/next-key locks, which prevents phantom redemptions on MySQL/MariaDB, whereas SQLite provides no row-level concurrency protection.

---

## 8. SQLite vs. MySQL 8.4 LTS vs. MariaDB 11.4 Comparison

| Criterion | SQLite | MySQL 8.4 LTS (InnoDB) | MariaDB 11.4 |
|---|---|---|---|
| **Setup Simplicity** | Highest (zero daemon) | Moderate (server/managed DB) | Moderate (server/managed DB) |
| **Concurrent POS + Web Writes** | **Poor** (single-writer file lock) | **Excellent** (InnoDB row locks) | **Excellent** (InnoDB row locks) |
| **Shared Hosting Availability** | Limited (file lock / NFS risks) | **Universal** | **Very High** |
| **Managed Cloud Availability** | Minimal | **Universal** (RDS, PlanetScale/Cloud SQL, DO) | Good (RDS, SkySQL) |
| **Trigger & Virtual Column Parity** | Verified (`RAISE(ABORT)`) | **Not yet tested** (`SIGNAL SQLSTATE`) | **Not yet tested** (`SIGNAL SQLSTATE`; MariaDB trigger/virtual-col nuances differ from MySQL) |
| **Commercial ERP Production Fit** | **Demo / Single-user only** | **Primary Production Fit** | **Secondary / Optional Fit** |

---

## 9. Deployment Scenario Comparison

| Strategy | Engineering Effort | Testing Complexity | Production Reliability | Commercial Buyer Experience |
|---|---|---|---|---|
| **A — SQLite-first (Prod)** | Low | Low | **Low** (contention under multi-user POS/ERP) | Simple install, high support risk |
| **B — MySQL-first (Dev+Prod)** | Medium | Medium | **High** | Harder local dev setup for contributors |
| **C — Hybrid (Recommended)** | **Medium** | **Medium (2-3 CI DBs)** | **High** | **Best** (SQLite for quick demo/eval; MySQL 8.4 for live business) |
| **D — Full Multi-DB Parity** | High | High | High (if tested) | Highest maintenance & QA burden |

---

## 10. Commercial Buyer Deployment Impact
- **Shared Hosting Trigger Privilege Risk (**High**):** `2026_11_15_000000_add_business_integrity_guards.php` executes `CREATE TRIGGER` on `business_memberships` and `invitations`. Many budget shared cPanel/MySQL hosts deny the `TRIGGER` privilege (or fail with binary-logging `log_bin_trust_function_creators` errors). Commercial buyers on shared hosting will hit migration failure unless triggers are optional/documented or replaced by application + FK guards where host privileges restrict triggers.
- **Fresh Install vs. Upgrade:** Buyers need `.env` database selection, pre-flight privilege checks (`CREATE`, `ALTER`, `INDEX`, `REFERENCES`, `TRIGGER`), and automated backup before `php artisan migrate`.

---

## 11. Disposable Proof-of-Concept Results
- **Disposable SQLite (verified in U0):** Fresh `35/35` migrations passed; upgrade copy (`28 -> 35`) passed (`PRAGMA integrity_check` = `ok`).
- **Disposable MySQL 8.4 LTS:** **NOT TESTED** (server not installed locally).
- **Disposable MariaDB 11.4:** **NOT TESTED** (server not installed locally).

---

## 12. Risk Register

| Risk ID | Severity | Finding | Evidence |
|---|---|---|---|
| **DB-RISK-01** | **Critical** | SQLite ignores `lockForUpdate()`, exposing concurrent POS/checkout/refunds to `SQLITE_BUSY` or race failures in multi-user production | `PricingService.php:583`, `PaymentRefundService.php`, `InventoryMovementService.php` |
| **DB-RISK-02** | **High** | `2026_11_15_000000_add_business_integrity_guards.php` triggers & `virtualAs()` columns are **untested at runtime** on MySQL 8.4 and MariaDB 11.4 | `2026_11_15_000000_add_business_integrity_guards.php:46-67,296-460` |
| **DB-RISK-03** | **High** | Shared hosting MySQL/MariaDB accounts often lack `TRIGGER` privilege, causing `2026_11_15_000000` to fail on buyer install | `2026_11_15_000000_add_business_integrity_guards.php:411,455` |
| **DB-RISK-04** | **Medium** | `StoreInvitationRequest.php:80` uses `whereRaw('LOWER(email) = ?')`, bypassing B-tree index on MySQL/MariaDB | `app/Http/Requests/Admin/StoreInvitationRequest.php:80` |
| **DB-RISK-05** | **Low** | `MigrationCompatibilityTest.php` only executes on SQLite `:memory:` in CI/local runs | `tests/Feature/MigrationCompatibilityTest.php:10-68`, `phpunit.xml:26-27` |

---

## 13. Recommended Database Strategy & Final Decision Gate

- **Recommended Strategy:** **Strategy C — Hybrid**
  - **SQLite:** Retain for **local development, quick single-user demo evaluation, and fast isolated PHPUnit runs**.
  - **MySQL 8.4 LTS (InnoDB):** Adopt as the **primary commercial production target** (mandatory for multi-user POS, concurrent checkout, and Phase U3 double-entry accounting).
  - **MariaDB 11.4:** Support **only as a separately verified optional target** (never assume MySQL and MariaDB are interchangeable without running the full suite against MariaDB 11.4).
- **Minimum Compatibility Requirements:** InnoDB engine, `utf8mb4_unicode_ci`, `strict => true`, `READ COMMITTED` or `REPEATABLE READ` isolation, and documented `TRIGGER` privilege (or fallback pre-flight check).
- **Required CI Database Matrix:**
  1. SQLite (`:memory:` / file) — fast PR gate
  2. MySQL 8.4 LTS (InnoDB) — mandatory release gate (full `migrate`, `migrate:rollback`, and concurrency/financial tests)
  3. MariaDB 11.4 (InnoDB) — mandatory only if MariaDB is officially advertised to buyers
- **Migration Remediation Effort Estimate:** **Small–Medium (2–4 engineering days)** once MySQL 8.4 / MariaDB 11.4 CI runners are provisioned (mainly verifying `2026_11_15_000000` triggers/virtual columns and adding a `TRIGGER`-privilege pre-flight check).
- **Risks to Resolve Before U1:**
  1. Owner decision confirming **Strategy C** (MySQL 8.4 LTS primary production target).
  2. Provision a MySQL 8.4 LTS test instance (e.g., CI or local Docker) and run all `35` migrations + `MigrationCompatibilityTest` + `PaymentRefundsTest` + `InventoryConcurrencyRegressionTest`.
- **Risks Addressable During U1 or Later:**
  - `TRIGGER` privilege fallback / installer pre-flight check (U1/U5).
  - MariaDB 11.4 independent CI verification (if MariaDB support is approved).
  - Accounting period-lock & ledger concurrency design in Phase U3 (built directly on InnoDB `lockForUpdate()`).

**Assessment Complete — No code or database files were modified, and Phase U1 has NOT been started.**
