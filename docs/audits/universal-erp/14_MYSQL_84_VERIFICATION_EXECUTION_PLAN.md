# 14 — MySQL 8.4 Verification Readiness & Execution Plan

**Audit Date:** 2026-12-14  
**Mode:** Strictly Read-Only Planning & Readiness Audit (no MySQL/Docker installation, no code/migration/config changes, no U1 work started)  
**Provisional Target Architecture:** SQLite (local dev/testing/demo) + **MySQL 8.4 LTS InnoDB** (proposed primary commercial production target) + MariaDB 11.4 (optional future target)

---

## 1. Fresh Baseline (2026-12-14)
- **Git Branch & HEAD:** `master` @ `edff4ff41761135cb560c54834adb51ed0c5b03c`
- **Git Working Tree (`git status --short`):** `296` entries (all preserved)
- **Persistent SQLite (`database/database.sqlite`):**
  - Size: `856,064` bytes
  - Last Modified: `2026-12-11 22:40:03`
  - SHA-256: `2F227585EA061F10BDD18812A0CEAE5DE237FD9FA4192E7B260B7B080038F613`
  - `PRAGMA integrity_check`: `ok`
  - Applied Migrations: `28` | Pending Migrations: `7` | Total Migration Files: `35`

---

## 2. Environment Readiness Assessment (Windows 11 Local Machine)

| Capability | Verified Evidence | Status |
|---|---|---|
| **CPU & Virtualization** | `11th Gen Intel(R) Core(TM) i5-1135G7 @ 2.40GHz`, `VirtualizationFirmwareEnabled = False` | **VT-x disabled in firmware** |
| **Memory (RAM)** | `12,011 MB` total (~12 GB), `1,027 MB` free at inspection | **Constrained for local Docker + IDE + PHPUnit** |
| **D: Drive Space** | `260,373,704,704` bytes (~242.5 GB) free | **Sufficient** |
| **Docker Desktop** | `where.exe docker` returned empty | **Not Installed** |
| **WSL2** | `C:\Windows\System32\wsl.exe` present | **Binary present** (unusable for Docker Desktop without firmware VT-x) |
| **Local MySQL / MariaDB** | `where.exe mysql/mariadb/mysqld` empty; `netstat -an` `:3306` not listening | **Not Installed / Not Running** |
| **PHP 8.5 Extensions** | `D:\php85\php.exe -m` shows `PDO`, `pdo_mysql`, `mysqli`, `mysqlnd`, `pdo_sqlite`, `sqlite3` (`D:\php85\ext\php_pdo_mysql.dll` present) | **Ready** |
| **Laravel `config/database.php`** | `mysql` connection configured (`utf8mb4`, `utf8mb4_unicode_ci`, `strict => true`, `Mysql::ATTR_SSL_CA`) at lines `47-65` | **Ready** |

### Recommended Test-Environment Option
**Recommended: GitHub Actions `services: mysql:8.4` container** (already supported by `.github/workflows/tests.yml` and `.github/workflows/release-verification.yml`).
- **Why:** Firmware virtualization (`VIRT=False`) blocks Docker Desktop locally without a BIOS change, and only ~1 GB RAM is currently free. GitHub Actions `ubuntu-latest` provides clean disposable MySQL 8.4 LTS containers with zero local resource pressure and automated PR gating.
- **Alternative:** A separate disposable MySQL 8.4 instance (cloud/LAN test host) reachable via `DB_HOST` for manual debugging from `D:\php85\php.exe` (since `pdo_mysql` is already enabled).

---

## 3. Existing Test Inventory

| Test File | Existing Coverage | Current DB | Reusable for MySQL? | Missing Behavior (for MySQL 8.4) |
|---|---|---|---|---|
| `tests/Feature/MigrationCompatibilityTest.php` (`14-68`) | MySQL 64-char identifier limit check; 15-step rollback/re-migrate (`eo_otp_offer_exp_cons_inv_idx`) | SQLite `:memory:` | **Yes** | Full 35-migration rollback/re-migrate + live trigger & virtual-column DDL inspection |
| `tests/Feature/InventoryConcurrencyRegressionTest.php` (`86,146,210`) | **Exists** — opening balance race, POS & online checkout stock/idempotency, cancellation rollback | SQLite `:memory:` | **Yes (sequential)** | True multi-connection/multi-process concurrent `lockForUpdate()` contention |
| `tests/Feature/InventoryReconciliationTest.php` (`68+`) | Return ownership, quantity cap, restock review & receipt | SQLite `:memory:` | **Yes** | Concurrent return receipt race on same order item |
| `tests/Feature/EmployeeSalesDeskTest.php` | POS sales, `pos_submission_key` idempotency, employee attribution | SQLite `:memory:` | **Yes** | Concurrent POS deductions on same limited SKU |
| `tests/Feature/ShopStorefrontCheckoutTest.php` | Online checkout, `online_submission_key`, stock reservation | SQLite `:memory:` | **Yes** | Simultaneous two-buyer checkout for last unit |
| `tests/Feature/PaymentTransactionsTest.php` | Payment recording, verification, `reference_hash` | SQLite `:memory:` | **Yes** | Concurrent duplicate TxID race across two connections |
| `tests/Feature/PaymentRefundsTest.php` | Two-step refund request/approve/reject, `PartiallyRefunded`, maker-checker | SQLite `:memory:` | **Yes** | Competing refund requests for same refundable balance; approve vs. reject race |
| `tests/Feature/PricingAndPromotionsTest.php` | Promotions, coupons, `discount_redemptions`, limits | SQLite `:memory:` | **Yes** | Concurrent last-redemption race (`PricingService.php:584`) |
| `tests/Feature/Admin/BusinessAccessIsolationTest.php` | Company/branch scope, role boundaries | SQLite `:memory:` | **Yes** | Concurrent membership/invitation updates testing DB triggers |
| `tests/Feature/Admin/InvitationOnboardingTest.php` | Invitation creation, acceptance, branch consistency | SQLite `:memory:` | **Yes** | Concurrent invitation acceptance & `invitations_branch_company_guard_*` trigger |
| *Proposed:* `MySqlConcurrencySuite` | **Missing** | — | — | Two-connection / multi-process InnoDB `lockForUpdate()`, deadlock & retry tests |

---

## 4. Migration Verification Plan (`35` Migrations)

1. **Create disposable database:** `CREATE DATABASE pawhaven_verify_u0 CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;`
2. **Verify engine & charset:** `SHOW VARIABLES LIKE 'default_storage_engine';` (`InnoDB`), `SELECT DEFAULT_CHARACTER_SET_NAME, DEFAULT_COLLATION_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = 'pawhaven_verify_u0';`
3. **Run fresh migrations:** `php artisan migrate --force` (with `DB_CONNECTION=mysql`, `DB_DATABASE=pawhaven_verify_u0`).
4. **Inspect `2026_11_15_000000_add_business_integrity_guards.php` artifacts:**
   - **Generated columns (`information_schema.COLUMNS`):**
     - `companies.installation_guard` (`VIRTUAL GENERATED`, `1`) — line `46`
     - `business_memberships.active_assignment_user_id` (`VIRTUAL GENERATED`) — line `61`
     - `business_memberships.active_owner_company_id` (`VIRTUAL GENERATED`) — line `62`
   - **Unique indexes (`information_schema.STATISTICS`):**
     - `companies_single_installation_unique` (line `47`)
     - `business_memberships_one_active_user_unique` (line `65`)
     - `business_memberships_one_active_owner_unique` (line `66`)
     - `branches_id_company_unique` (line `72`)
   - **Composite FKs (`information_schema.REFERENTIAL_CONSTRAINTS`):** `business_memberships_branch_company_fk` and sibling tables (lines `76-80, 395-406`).
   - **Triggers (`information_schema.TRIGGERS`):**
     - `business_memberships_guard_insert`, `business_memberships_guard_update` (`BEFORE INSERT/UPDATE`, `SIGNAL SQLSTATE '45000'`, lines `409-420`)
     - `invitations_branch_company_guard_insert`, `invitations_branch_company_guard_update` (`BEFORE INSERT/UPDATE`, lines `454-459`)
5. **Test full rollback & re-migration:** `php artisan migrate:rollback --step=35 --force` (verify triggers dropped cleanly via `dropTriggers()` lines `462-482` and `2026_12_02_000000` `down()` lines `68-76` drops `parent_id` FK cleanly), then `php artisan migrate --force`.

### Required MySQL Privileges
- **Installer / Migration Account:** `CREATE`, `ALTER`, `INDEX`, `REFERENCES`, `TRIGGER`, `DROP`, `SELECT`, `INSERT`, `UPDATE`, `DELETE` (on target schema only).
- **Application Runtime Account (least privilege):** `SELECT`, `INSERT`, `UPDATE`, `DELETE` (no `CREATE`, `ALTER`, `DROP`, `TRIGGER`).

---

## 5. Financial & Inventory Concurrency Test Design (Two-Connection / Multi-Process)

*Note: All tests below are **proposed future tests** using two independent PDO/MySQL connections or parallel PHP worker processes (`Symfony\Component\Process\Process`) against a disposable MySQL 8.4 schema.*

| Scenario | Setup | Concurrent Actions | Expected DB Result | Existing Coverage | New Test Required |
|---|---|---|---|---|---|
| **A1. Simultaneous Checkout on Last Stock** | Product `stock_quantity = 1` | 2 connections run `OrderRequestController` checkout concurrently | Exactly 1 order succeeds (`stock_quantity = 0`); 2nd fails validation; `inventory_movements` has 1 deduction | Sequential only (`InventoryConcurrencyRegressionTest:146`) | **Yes** |
| **A2. Simultaneous POS Deductions** | Product `stock_quantity = 2` | 2 POS requests each buy `2` units simultaneously | 1 succeeds, 1 rejected; `stock_quantity = 0`, never negative | Sequential only (`EmployeeSalesDeskTest`) | **Yes** |
| **A3. Concurrent Return Receipt** | Delivered order item qty `2` | 2 manager receipt submissions hit `ProductReturn` simultaneously | Only 1 restock `InventoryMovement` created (`reference_key` unique) | Sequential only (`InventoryReconciliationTest`) | **Yes** |
| **B1. POS Idempotency Collision** | Valid cart + same `pos_submission_key` | 2 parallel POS requests with identical `pos_submission_key` | Exactly 1 `Order` created; 2nd returns/reuses idempotent record or rejects | Sequential only (`EmployeeSalesDeskTest`) | **Yes** |
| **C1. Duplicate Online TxID** | Paid/pending `payment_transactions` | 2 concurrent payment submissions with same `transaction_reference` | Unique `reference_hash` / lock rejects duplicate; 1 active record | Sequential (`PaymentTransactionsTest`) | **Yes** |
| **C2. Competing Refund Requests** | Paid order `10000` minor | 2 concurrent refund requests for `6000` minor each | Sum of requested/approved refunds `<= 10000`; 2nd rejected | Sequential (`PaymentRefundsTest`) | **Yes** |
| **C3. Refund Approve vs. Reject Race** | Requested refund `5000` minor | Admin A approves while Admin B rejects simultaneously | `lockForUpdate()` serializes; final state is either `approved` or `rejected`, never mixed; maker-checker intact | Sequential (`PaymentRefundsTest`) | **Yes** |
| **D1. Coupon Global Cap Race** | Coupon `usage_limit = 1` | 2 buyers apply & checkout concurrently | Exactly 1 `DiscountRedemption` committed; 2nd fails cap check | Sequential (`PricingAndPromotionsTest`) | **Yes** |
| **E1. Branch Membership / Invitation Race** | Branch A & B, 1 pending invite | Simultaneous membership activation + branch reassignment | Triggers + `active_assignment_user_id` unique index enforce at most 1 active assignment; invalid branch/company aborted (`SQLSTATE 45000`) | Sequential (`BusinessAccessIsolationTest`) | **Yes** |

---

## 6. Transaction Isolation & Locking Plan (MySQL 8.4 InnoDB)
- **Default Recommendation:** Keep Laravel's default MySQL InnoDB isolation level (**`REPEATABLE READ`**) initially rather than switching blindly to `READ COMMITTED`.
  - **Why:** `PricingService.php:584` (`lockForUpdate()->get(['id'])->count()`), `PaymentRefundService`, and `InventoryMovementService` rely on consistent reads + InnoDB next-key/gap locks under `REPEATABLE READ` to prevent phantom coupon redemptions and over-refunds.
  - **Deadlock & Lock Wait Handling:** High-contention rows (`products`, `coupons`, `orders`) can experience InnoDB `SQLSTATE 40001` (deadlock) or `1205` (lock wait timeout). Lock ordering must remain consistent (`Order` -> `PaymentTransaction` -> `PaymentRefundTransaction`, as already structured in `PaymentRefundService.php:174-176`), and future concurrency tests should verify whether `DB::transaction($callback, $attempts = 3)` retry is needed on `OrderRequestController` / `EmployeeSalesDeskService` (never retrying non-idempotent side effects outside transactions).

---

## 7. Shared Hosting Privilege Risk (`2026_11_15_000000`)
- **Model A — Full Privilege Installation (Recommended Standard):** Installer/migration DB user has `CREATE, ALTER, INDEX, REFERENCES, TRIGGER, DROP` + DML; runtime `.env` user has DML only (`SELECT, INSERT, UPDATE, DELETE`).
- **Model B — Restricted Shared Hosting (No `TRIGGER` Privilege):** Migration `2026_11_15_000000` **will fail** at `CREATE TRIGGER` (`lines 411, 455`). Do **not** silently skip triggers. Either:
  1. Explicitly document MySQL 8.4 with `TRIGGER` privilege as a **minimum commercial hosting requirement** and fail fast in pre-flight checks, **or**
  2. In a separately approved future task, evaluate whether composite FKs + generated columns alone enforce enough invariants without triggers (noting that `role='owner' AND branch_id IS NULL` vs. `role IN ('manager','seller') AND branch_id IS NOT NULL` currently relies on triggers or `CHECK` constraints—MySQL 8.0.16+/8.4 supports `CHECK` constraints natively, unlike older MySQL 5.7!).

---

## 8. Future CI Database Matrix

| Environment | Purpose | Required Tests | Release Status |
|---|---|---|---|
| **SQLite (`:memory:`)** | Fast PR & dev feedback | Fast PHPUnit suite, `MigrationCompatibilityTest`, Pint, PHPStan, `tsc`, `vp build` | **Mandatory** |
| **MySQL 8.4 LTS (InnoDB)** | Primary commercial target | Full `migrate`, `migrate:rollback`, schema/trigger inspection, full PHPUnit + concurrency suite | **Mandatory (for commercial release)** |
| **MariaDB 11.4** | Optional secondary target | Full `migrate`, `migrate:rollback`, full PHPUnit | **Required only if MariaDB is advertised** |

*CI must use ephemeral service containers (`services: mysql:8.4`) and never touch `database/database.sqlite`.*

---

## 9. Dependency-Ordered Execution Roadmap (Future Approved Execution)

| Stage | Preconditions | Exact Commands / Actions | Expected Outcome & Failure Criteria | Approval Required |
|---|---|---|---|---|
| **0. Provisioning** | Owner approves MySQL 8.4 verification | Enable GitHub Actions `mysql:8.4` service or provision disposable MySQL 8.4 host; verify `pdo_mysql` | `SELECT VERSION()` = `8.4.x`, `InnoDB` active. Fail if unreachable | **Yes (Owner)** |
| **1. Migration Compatibility** | Stage 0 passed | `DB_CONNECTION=mysql DB_DATABASE=<disposable_db> DB_USERNAME=<installer_user> DB_PASSWORD=<secret> php artisan migrate --force` -> inspect `information_schema` -> `php artisan migrate:rollback --step=35 --force` -> `php artisan migrate --force` | All `35` migrations, `3` virtual columns, `4` triggers, and FKs succeed and roll back cleanly | Implicit in Stage 0 approval |
| **2. Functional Regression** | Stage 1 passed | `DB_CONNECTION=mysql DB_DATABASE=<disposable_db> php artisan test` (excluding `:memory:` override via dedicated `phpunit.mysql.xml` or `--configuration`) | Domain suites pass without MySQL SQL/strict-mode errors. Any fix requires separate approval | **Fixes require approval** |
| **3. Concurrency Verification** | Stage 2 passed | Run proposed multi-connection/multi-process concurrency suite (`A1–E1`) | Zero negative stock, zero over-refunds, zero duplicate TxIDs/redemptions | **New test code requires approval** |
| **4. Deployment & Privileges** | Stage 3 passed | Test least-privilege runtime user (`SELECT,INSERT,UPDATE,DELETE`) + `mysqldump` backup/restore | App runs with DML-only user; backup restores cleanly | No |
| **5. Architecture Decision** | Stages 1–4 evidence | Review MySQL 8.4 results, finalize MariaDB scope, authorize **Phase U1** | Formal sign-off to begin U1 | **Yes (Owner)** |

---

## 10. Effort & Resource Estimate (Evidence-Based)

| Workstream | Category | Estimate | Basis |
|---|---|---|---|
| GitHub Actions `mysql:8.4` workflow + `phpunit.mysql.xml` | Test Infrastructure | **0.5–1 day** | `.github/workflows/tests.yml` already exists |
| Stage 1–2 migration & functional verification + any MySQL DDL fixes | Engineering Remediation | **1–2 days** | `2026_11_15_000000` already has MySQL trigger/virtual-col branches, reducing rewrite risk |
| Multi-connection concurrency suite (`A1–E1`) | Test Infrastructure + Engineering | **2–3 days** | Existing `InventoryConcurrencyRegressionTest` is single-connection SQLite |
| Least-privilege & backup/restore validation | Deployment Validation | **0.5–1 day** | Standard `mysqldump` + privilege grant testing |
| **Total** | — | **4–7 engineering days** | Replaces earlier unverified 2–4 day guess |

---

## 11. Risks, Unresolved Questions & Owner Approval Gates

### Unresolved Questions
1. Will commercial buyers be required to use **MySQL 8.4+** with `TRIGGER` privilege (or should `2026_11_15_000000` triggers be evaluated against MySQL 8.4 `CHECK` constraints for shared hosting)?
2. Should **MariaDB 11.4** be officially supported in Phase U1 or deferred until after MySQL 8.4 passes?
3. Should the **8 pre-existing `302` customer-redirect test failures** from U0 be resolved before running the MySQL 8.4 functional regression gate?

### Explicit Owner Approval Gates
- **Gate 1:** Approve **Stage 0** (provisioning a GitHub Actions `mysql:8.4` CI job or disposable MySQL 8.4 test host).
- **Gate 2:** Approve any MySQL-specific migration/code remediation discovered in **Stage 1–2**.
- **Gate 3:** Approve **Phase U1** start only after **Stage 5** sign-off.
