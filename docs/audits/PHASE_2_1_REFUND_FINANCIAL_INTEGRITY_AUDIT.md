# PawHeaven — Phase 2.1: Refund Financial Integrity & Migration Compatibility Audit

**Audit Date:** 2026-12-06  
**Workspace:** `D:\PawHaven\PH Web Version\WebApp`  
**Audit Scope:** Strictly read-only audit of the two-step refund workflow (`Requested -> Approved -> Refunded`, `Requested -> Rejected`, `Approved -> Rejected`), reservation math, authorization boundaries, concurrency/idempotency, accounting representation, MariaDB 11.4 migration compatibility, regression checks, and persistent DB/Git safety. No source, migration, test, or config files were modified.

---

## 1. Executive Summary

- **Reservation Math & Over-Refund Prevention:** **PASS.** Both `PaymentRefundService::request()`, `approve()`, and `complete()` sum `payment_refund_transactions.amount_minor` across `requested`, `approved`, and `refunded` statuses inside `DB::transaction(..., 3)` with `lockForUpdate()` on `Order`, `PaymentTransaction`, and `PaymentRefundTransaction`. The mandatory `$100` scenario and edge cases (zero, negative, 3-decimal, over-balance, simultaneous pending/approved, and rejection release) passed on disposable SQLite.
- **Maker-Checker & Role/Company/Branch Authorization:** **PASS.** Service-level (`PaymentRefundService::authorizeRequester()`, `authorizeApprover()`, `lockedMembership()`) and controller-level (`RefundController::index()`, `OrderController::show()`, `OrderPolicy`) boundaries enforce Shop Owner company-wide access, Branch Manager branch-only access, maker-checker (`initiated_by_user_id !== actor_id` on `approve`, `complete`, and `reject`), Platform Admin isolation, Employee Seller/Marketplace exclusion, and inactive membership/branch fail-closed behavior.
- **Concurrency & Idempotency:** **PARTIAL PASS / SQLite-Only.** Idempotency via unique `submission_key` UUID, strict parent-to-child `lockForUpdate()` ordering (`Order -> PaymentTransaction -> PaymentRefundTransaction`), transaction rollback, and `DB::afterCommit()` notifications are verified in code and on SQLite. True multi-connection InnoDB row-lock contention remains **unverified** on MariaDB/MySQL because the MariaDB service is offline.
- **Accounting / Financial Record Representation:** **MEDIUM FINDING.** `Order.payment_status` (`App\Enums\PaymentStatus`) has only `pending` (`Pending Collection`), `paid` (`Paid`), and `refunded` (`Refunded`). Completing a partial refund (e.g., `$80` refunded on a `$100` paid order) sets `Order.payment_status = pending` (`Pending Collection`), creating an accounting ambiguity where a partially refunded order is labeled identically to an unpaid/uncollected order.
- **MariaDB 11.4 Migration Compatibility:** **BLOCKED.** `D:\mariadb\bin\mysql.exe -h 127.0.0.1 -u root` failed with `ERROR 2002 (HY000): Can't connect to server on '127.0.0.1' (10061)`. Static schema review shows compliant column types, nullable columns, 34-character index name (`<= 64` limit), and proper `dropIndex` + `dropConstrainedForeignId` ordering in `down()`, but live MariaDB execution is **BLOCKED**.
- **Persistent DB & Git Preservation:** **PASS.** `database/database.sqlite` (`integrity=ok`, `migrations=28`, `orders=0`, `refunds=0`, `refund_events=0`) and Git state (`master`, `edff4ff41761135cb560c54834adb51ed0c5b03c`, `git_total=236`, `staged=104`, `unstaged=114`, `untracked=50` prior to creating this report) remained completely unchanged.

---

## 2. Exact Files and Code Paths Inspected

- `app/Services/PaymentRefundService.php` (`request()`, `approve()`, `complete()`, `reject()`, `authorizeRequester()`, `authorizeApprover()`, `lockedMembership()`, `assertAuthenticatedActor()`, `event()`)
- `app/Enums/PaymentRefundStatus.php` (`Requested`, `Approved`, `Refunded`, `Rejected`, `isActiveReservation()`)
- `app/Enums/PaymentStatus.php` (`Pending`, `Paid`, `Refunded`)
- `app/Models/PaymentRefundTransaction.php` (`$fillable`, `casts()`, `booted()` immutability guard, `paymentTransaction()`, `initiatedBy()`, `approvedBy()`, `completedBy()`, `rejectedBy()`, `events()`)
- `app/Http/Controllers/PaymentRefundController.php` (`request()`, `approve()`, `complete()`, `reject()`, `redirectAfterAction()`)
- `app/Http/Controllers/Admin/RefundController.php` (`index()`)
- `app/Http/Controllers/Admin/OrderController.php` (`show()` `$canReviewRefunds`, `$canRequestRefund`)
- `app/Policies/OrderPolicy.php` (`viewAny()`, `view()`, `update()`, `cancel()`)
- `app/Http/Middleware/EnsureBusinessAccess.php` (`handle()`)
- `app/Services/PaymentTransactionService.php` (`totalsForOrder()`, `refundedForOrder()`, `amountToMinor()`)
- `app/Services/SalesReportingService.php` (`summary()` `$refundedByOrder`)
- `app/Services/InAppNotificationService.php` (`send()`, `sendToMany()`, `shopOwners()`, `branchManagers()`, `notifyOrderStatusUpdated()`)
- `routes/admin.php` (`admin.refunds.index`, `admin.refunds.approve`, `admin.refunds.complete`, `admin.refunds.reject`, `admin.orders.refunds.store`)
- `routes/web.php` (`orders.refunds.store`)
- `database/migrations/2026_12_06_000000_enhance_payment_refund_transactions_for_two_step_workflow.php` (`up()`, `down()`)
- `tests/Feature/PaymentRefundsTest.php`

---

## 3. Refund Reservation Calculation & Scenario Results

### Reservation Balance Formula (Traced in Code)
- **Total refundable amount on a payment:** `$lockedPayment->amount_minor` where `$lockedPayment->status === PaymentTransactionStatus::Verified` and `$lockedPayment->currency === $order->currency` (`PaymentRefundService.php:68-72`).
- **Reserved amount (`Requested + Approved + Refunded`):**
  `PaymentRefundTransaction::query()->where('payment_transaction_id', $payment->getKey())->whereIn('status', [PaymentRefundStatus::Requested->value, PaymentRefundStatus::Approved->value, PaymentRefundStatus::Refunded->value])->sum('amount_minor')` (`PaymentRefundService.php:86-93`, `176-184`, `248-256`).
- **Completed/refunded amount for order:** `PaymentRefundTransaction` rows with `status = 'refunded'` joined to `Verified` `PaymentTransaction` rows (`PaymentRefundService.php:271-274`; `SalesReportingService.php:112-115`).
- **Remaining refundable balance:** `$lockedPayment->amount_minor - $reserved`.
- **UI Reservation Check:** `resources/views/admin/orders/show.blade.php:350-356` and `resources/views/dashboard.blade.php:158-163` both sum `[Requested, Approved, Refunded]`.

### Executed Disposable SQLite Scenario Results (`$100.00` = `10000` minor)

| Step / Edge Case | Expected Behavior | Observed Result | Status |
| :--- | :--- | :--- | :--- |
| 1. Request Refund A (`$30.00`) | Accepted as `requested`; reserves `$30.00` | `requested` | PASS |
| 2. Approve Refund A | Transitions to `approved`; still reserves `$30.00` | `approved` | PASS |
| 3. Attempt Refund B (`$80.00`) | Rejected (`$30 + $80 > $100`) | `ValidationException` (`REJECTED`) | PASS |
| 5. Reject Refund A before payout | Transitions to `rejected`; releases `$30.00` | `rejected` | PASS |
| 7. Request Refund C (`$80.00`) | Accepted as `requested` | `requested` | PASS |
| 9. Approve & Complete Refund C (`$80.00`) | Transitions to `refunded` | `refunded` (`order.payment_status = pending`) | PASS (see Finding #1) |
| 10. Attempt Refund D (`$30.00`) | Rejected (`$80 + $30 > $100`) | `ValidationException` (`REJECTED`) | PASS |
| Zero (`0`) & Negative (`-500`) amounts | Rejected (`amountMinor < 1`) | `ValidationException` (`REJECTED`) | PASS |
| 3-decimal input (`12.345`) | Rejected by `amountToMinor()` regex | `ValidationException` (`REJECTED`) | PASS |
| Two simultaneous `Requested` (`$10 + $10`) | Both accepted (`$80 + $20 <= $100`) | `requested+requested` | PASS |
| Two simultaneous `Approved` (`$10 + $10`) | Both approved (`$80 + $20 <= $100`) | `approved+approved` | PASS |
| Approve after Reject / Repeat Reject / Repeat Complete / Reject after Complete | All blocked by status guards | All `ValidationException` (`REJECTED`) | PASS |

---

## 4. Authorization Matrix

| Role | `/admin/refunds` Queue | Initiate Refund | Approve / Reject (`Requested` or `Approved`) | Complete Payout (`Approved -> Refunded`) | Enforcement Layer |
| :--- | :--- | :--- | :--- | :--- | :--- |
| **Customer (Order Owner)** | Denied (`403`) | Allowed (`orders.refunds.store`, own order) | Denied (`403`) | Denied (`403`) | `staff_or_admin` + `EnsureBusinessAccess` + `OrderPolicy::view` |
| **Shop Owner (Active)** | Allowed (company-wide, branch + branchless) | Allowed (company-wide, branch + branchless) | Allowed (company-wide, except self-initiated) | Allowed (company-wide, except self-initiated) | `RefundController` + `PaymentRefundService` + `OrderController` |
| **Branch Manager (Active, Assigned Branch)** | Allowed (assigned branch only) | Denied (`403`) | Allowed (assigned branch only, except self-initiated) | Allowed (assigned branch only, except self-initiated) | `RefundController` + `PaymentRefundService` + `OrderController` |
| **Branch Manager (Other Branch / Branchless)** | Scoped out (empty) | Denied (`403`) | Denied (`403`) | Denied (`403`) | `PaymentRefundService::authorizeApprover()` + `RefundController` |
| **Employee Seller** | Denied (`403`) | Denied (`403`) | Denied (`403`) | Denied (`403`) | `RefundController` + `PaymentRefundService::lockedMembership()` |
| **Secondary Platform Admin (No Membership)** | Denied (`403`) | Denied (`403`) | Denied (`403`) | Denied (`403`) | `EnsureBusinessAccess` + `lockedMembership()` |
| **Marketplace Seller** | Denied (`403`) | Denied (`403`) | Denied (`403`) | Denied (`403`) | `staff_or_admin` + `seller_id !== null` guard |
| **Inactive Membership / Inactive Branch** | Denied (`403`) | Denied (`403`) | Denied (`403`) | Denied (`403`) | `BusinessAccessService::activeMemberships()` + `lockedMembership()` |

**Controller vs. Service Parity:** `RefundController::index()`, `OrderController::show()`, and `PaymentRefundService` enforce identical `OWNER` (company-wide) and `MANAGER` (company + active non-null branch) scoping. `EnsureBusinessAccess` permits `EMPLOYEE_SELLER` at the route-middleware layer, but `RefundController` and `PaymentRefundService` immediately reject `EMPLOYEE_SELLER` with `403`.

---

## 5. Concurrency & Idempotency Results

- **Transaction & Lock Ordering:** `request()` locks `Order -> PaymentTransaction`. `approve()`, `complete()`, and `reject()` resolve foreign keys first and acquire `lockForUpdate()` in strict parent-to-child order (`Order -> PaymentTransaction -> PaymentRefundTransaction`) inside `DB::transaction(..., 3)`. This prevents deadlocks and double-transition races under row-level locking.
- **Idempotency:** `submission_key` has a `UNIQUE` constraint (`2026_11_20_000000_add_currency_snapshots_and_refund_transactions.php:26`). `request()` checks for an existing `submission_key` inside the transaction and also catches `QueryException` (`PaymentRefundService.php:74-84, 124-135`), returning the existing record if parameters match.
- **Notifications & Rollback:** `AdminAuditLog::record()` and `PaymentRefundTransactionEvent::create()` execute inside `DB::transaction()`. `InAppNotificationService::send()` wraps inserts in `DB::afterCommit()`, preventing phantom notifications on rollback, and uses `dedupe_key` (`insertOrIgnore`) to prevent duplicate notifications.
- **Limitation:** SQLite in-memory/single-connection tests do not exercise true multi-connection InnoDB row-level lock contention; MariaDB/MySQL concurrency remains unverified until MariaDB is running.

---

## 6. Financial Record & Payment-Status Findings

- **Timestamps & Actors:**
  - `approve()`: sets `approved_by_user_id`, `approved_at`, `approval_note`; leaves `refunded_at` null.
  - `complete()`: requires `status === Approved`, validates `refund_method` against `PAYOUT_METHODS`, requires non-empty `external_reference` when `refund_method !== 'cash'`, sets `completed_by_user_id`, `completion_note`, `refunded_at`.
  - `reject()`: allowed from `Requested` or `Approved` (`refunded_at === null`), sets `rejected_by_user_id`, `rejected_at`, `rejection_note`, preserving any prior `approved_*` fields.
- **Accounting Ambiguity (Medium):** `Order.payment_status` (`PaymentStatus` enum) has only `pending`, `paid`, and `refunded`. After a partial refund (e.g., `$80` refunded on a `$100` paid order), `PaymentRefundService.php:276-282` sets `Order.payment_status = PaymentStatus::Pending` (`"Pending Collection"`), which is indistinguishable from an unpaid order.

---

## 7. MariaDB 11.4 Migration Verification Results

- **Live Execution Status:** **BLOCKED.**
  - Command: `D:\mariadb\bin\mysql.exe -h 127.0.0.1 -u root -e "SELECT VERSION();"`
  - Result: `ERROR 2002 (HY000): Can't connect to server on '127.0.0.1' (10061)`. MariaDB service is not running, and per safety rules no system service reconfiguration was performed.
- **Static Inspection of `2026_12_06_000000_enhance_payment_refund_transactions_for_two_step_workflow.php`:**
  - `up()`: All 7 new columns are nullable (`refund_method`, `external_reference`, `completed_by_user_id`, `completion_note`, `rejected_by_user_id`, `rejected_at`, `rejection_note`), preserving existing rows.
  - Index name `payment_refunds_status_created_index` is 34 characters (well within MySQL/MariaDB's 64-character identifier limit).
  - `down()`: Drops `payment_refunds_status_created_index`, calls `dropConstrainedForeignId('rejected_by_user_id')` and `dropConstrainedForeignId('completed_by_user_id')` before `dropColumn(...)`, avoiding MySQL/MariaDB foreign-key drop errors.

---

## 8. PHPUnit, PHPStan, and Syntax Results

| Check | Command | Result | Details |
| :--- | :--- | :--- | :--- |
| **PHP Syntax (`php -l`)** | `D:\php85\php.exe -l` on 9 refund/route/migration/test files | **PASS** | 0 syntax errors across all 9 files |
| **Refund Feature Tests** | `D:\php85\php.exe vendor/bin/phpunit tests/Feature/PaymentRefundsTest.php` | **PASS** | 9 tests, 9 passed, 110 assertions, 0 failures, 0 skipped (5.03s) |
| **Full PHPUnit Suite** | `D:\php85\php.exe vendor/bin/phpunit` | **PASS** | 477 tests, 477 passed, 3,686 assertions, 0 failures, 0 skipped (61.27s) |
| **PHPStan Static Analysis** | `D:\php85\php.exe vendor/bin/phpstan analyse --no-progress` | **0 new errors** | 12 pre-existing baseline errors in `FulfilmentService.php` (2), `PricingService.php` (1), `SalesReportingService.php` (5), `2026_11_15_000000_add_business_integrity_guards.php` (1), and 3 seeders (`DemoAccountsSeeder.php`, `MarketplaceSeeder.php`, `ShopSeeder.php`). 0 errors in refund files. |

---

## 9. Persistent Database Before/After Comparison

| Metric | Before Audit | After Audit | Status |
| :--- | :--- | :--- | :--- |
| `PRAGMA integrity_check` | `ok` | `ok` | Unchanged |
| `migrations` count | `28` | `28` | Unchanged |
| `orders` count | `0` | `0` | Unchanged |
| `payment_refund_transactions` count | `0` | `0` | Unchanged |
| `payment_refund_events` count | `0` | `0` | Unchanged |

---

## 10. Git State Before/After Comparison

| Metric | Before Audit | After Audit (Before Writing Report) | Status |
| :--- | :--- | :--- | :--- |
| Branch | `master` | `master` | Unchanged |
| HEAD | `edff4ff41761135cb560c54834adb51ed0c5b03c` | `edff4ff41761135cb560c54834adb51ed0c5b03c` | Unchanged |
| `git status --short` total | `236` (`staged=104`, `unstaged=114`, `untracked=50`) | `236` (`staged=104`, `unstaged=114`, `untracked=50`) | Unchanged (only this report added afterward) |

---

## 11. Findings by Severity

### CRITICAL
*None identified.*

### HIGH
*None identified.*

### MEDIUM
1. **Partial Refund `Order.payment_status` Accounting Ambiguity (`PaymentStatus::Pending`)**
   - **Location:** `app/Enums/PaymentStatus.php:5-18`, `app/Services/PaymentRefundService.php:276-282`
   - **Reproduction:** Pay `$100.00` on an order (`payment_status = paid`), then approve and complete an `$80.00` partial refund (`netCollected = 2000`).
   - **Expected:** Order payment status clearly reflects a partial refund (e.g., `partially_refunded` or distinct net-settled label).
   - **Actual:** `PaymentRefundService::complete()` sets `$order->payment_status = PaymentStatus::Pending` (`"Pending Collection"`), making a partially refunded order indistinguishable from an unpaid order in `Order` status badges/filters.
   - **Evidence:** Disposable SQLite scenario step 9 returned `"9_complete_C_80": "refunded|order=pending"`.

2. **MariaDB 11.4 Live Migration & InnoDB Concurrency Unverified (BLOCKED)**
   - **Location:** `database/migrations/2026_12_06_000000_enhance_payment_refund_transactions_for_two_step_workflow.php`
   - **Reproduction:** Connect to `127.0.0.1:3306` via `D:\mariadb\bin\mysql.exe`.
   - **Expected:** Verify `up`, schema, `down`, re-`up`, foreign keys, indexes, and multi-connection `FOR UPDATE` locking on MariaDB 11.4.
   - **Actual:** `ERROR 2002 (HY000): Can't connect to server on '127.0.0.1' (10061)`.

### LOW
3. **Concurrent Idempotency Key Mismatch Throws `QueryException` Instead of `ValidationException`**
   - **Location:** `app/Services/PaymentRefundService.php:74-84, 124-135`
   - **Reproduction:** Two concurrent requests reuse the same `submission_key` with different parameters and race past line 74 into `INSERT` -> `QueryException`.
   - **Expected:** Consistent `ValidationException` (`'This refund form was already used for a different request.'`) as at line 80.
   - **Actual:** Line 134 rethrows raw `QueryException` (`500` instead of `422`) when parameters mismatch.

### INFORMATIONAL
4. **Route Middleware vs. Service-Layer Employee Seller Filtering**
   - **Location:** `routes/admin.php:73-118`, `app/Http/Middleware/EnsureBusinessAccess.php:20-24`, `app/Http/Controllers/Admin/RefundController.php:18-24`
   - **Detail:** `EnsureBusinessAccess` allows `EMPLOYEE_SELLER` through the route group, and `RefundController` / `PaymentRefundService` reject them with `403`. Behavior is fail-closed and safe.

---

## 12. Explicit Limitations & Unverified Scenarios

- **MariaDB 11.4 Migration Execution:** Blocked due to MariaDB service being offline.
- **True Multi-Connection InnoDB Row-Lock Contention:** Not tested; only single-connection SQLite transactions and unit/feature tests were executed.
- **Persistent Database Migration:** Intentionally not executed per safety rules (`database/database.sqlite` remains at 28 migrations).

---

## 13. Prioritized Remediation Plan

1. **[MEDIUM — Product/Accounting Decision]** Decide whether to add `PaymentStatus::PartiallyRefunded = 'partially_refunded'` (and update `PaymentRefundService::complete()` + order filters) so partial refunds do not display as `"Pending Collection"`.
2. **[MEDIUM — Release Gate]** Start MariaDB 11.4 on a disposable database and execute `migrate`, schema/FK/index inspection, `migrate:rollback --step=1`, `migrate`, and a two-connection `FOR UPDATE` concurrency test.
3. **[LOW — Code Hygiene]** In `PaymentRefundService::request()`'s `catch (QueryException)` block (lines 125–135), throw `ValidationException::withMessages(['refund_submission_key' => ...])` when `$existing` exists with mismatched parameters instead of rethrowing raw `QueryException`.
