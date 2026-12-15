# PawHeaven Phase 2 — Refund Management Completion
## Stage 1: Read-Only Architecture & Workflow Audit

**Audit Date:** 2026-12-06  
**Workspace:** `D:\PawHaven\PH Web Version\WebApp`  
**Scope:** Strictly read-only inspection of the existing refund management architecture, authorization boundaries, UI, notifications, audit logging, and regression tests. No application code, configuration, migrations, or database state were modified.

---

## 1. Executive Summary

PawHeaven already has a substantial, concurrency-safe refund foundation (`PaymentRefundTransaction`, `PaymentRefundTransactionEvent`, `PaymentRefundService`, `PaymentRefundController`, database migration `2026_11_20_000000_add_currency_snapshots_and_refund_transactions.php`, customer/admin UI blocks, and `tests/Feature/PaymentRefundsTest.php`). However, **an authorized Shop Owner cannot review, approve, complete, or reject refund requests on branch-assigned orders** due to hardcoded role exclusivity in both the service layer and the admin order controller.

Specifically:
1. **Hardcoded Branch-Manager-Only Review on Branch Orders (Critical):** `PaymentRefundService::authorizeApprover()` (`app/Services/PaymentRefundService.php:297-305`) and `Admin\OrderController::show()` (`app/Http/Controllers/Admin/OrderController.php:66-69`) enforce `$requiredRole = $order->branch_id === null ? BusinessAccessService::OWNER : BusinessAccessService::MANAGER;`. When an order has a `branch_id`, a **Shop Owner** is forbidden (`403`) from calling `admin.refunds.complete` or `admin.refunds.reject`, and the review controls are hidden in `resources/views/admin/orders/show.blade.php:324-331`. If a branch has no active Branch Manager, **no user in the company can complete or reject the refund**.
2. **Notification Targeting Contradicts Authorization (High):** `PaymentRefundService::request()` (`app/Services/PaymentRefundService.php:108-120`) dispatches the `InAppNotification` for a new refund request exclusively to `shopOwners($order->company_id)`. For branch-assigned orders, the Shop Owner receives the notification, clicks through to `/admin/orders/{order}`, and is blocked from acting on it, while Branch Managers—the only role currently permitted to review branch refunds—receive no notification.
3. **One-Step Completion vs. Two-Step Approve-Then-Issue (Medium):** `PaymentRefundStatus` (`app/Enums/PaymentRefundStatus.php:1-19`) only defines `requested`, `refunded`, and `rejected`. Calling `admin.refunds.complete` immediately sets `status = refunded`, `approved_at = now()`, and `refunded_at = now()`. There is no intermediate `approved` state and no structured payout reference/method field beyond free-text `approval_note`.

---

## 2. Architecture Inventory

| Layer | File | Key Symbols / Purpose | Lines |
| :--- | :--- | :--- | :--- |
| **Enum** | `app/Enums/PaymentRefundStatus.php` | `Requested` (`requested`), `Refunded` (`refunded`), `Rejected` (`rejected`) | L1–19 |
| **Models** | `app/Models/PaymentRefundTransaction.php` | Refund record; `booted()` blocks `updating` and `deleting` with `LogicException` (service uses `saveQuietly()`) | L1–98 |
| | `app/Models/PaymentRefundTransactionEvent.php` | Immutable audit trail of status transitions (`from_status`, `to_status`, `note`, `actor_user_id`) | — |
| **Migration** | `database/migrations/2026_11_20_000000_add_currency_snapshots_and_refund_transactions.php` | Creates `payment_refund_transactions` and `payment_refund_events` tables, plus `currency` snapshot columns | L1–61 |
| **Service** | `app/Services/PaymentRefundService.php` | `request()`, `approve()`, `reject()`, `authorizeRequester()`, `authorizeApprover()`, `lockedMembership()`, `assertAuthenticatedActor()`, `event()` | L1–364 |
| **Controllers** | `app/Http/Controllers/PaymentRefundController.php` | `request()`, `complete()`, `reject()` | L1–56 |
| | `app/Http/Controllers/Admin/OrderController.php` | `show()` computes `$canReviewRefunds` and `$canRequestRefund` for the Blade view | L58–113 |
| **Routes** | `routes/web.php` | Customer `POST orders/{order}/refunds` (`orders.refunds.store`) | L219 |
| | `routes/admin.php` | Admin `POST orders/{order}/refunds` (`admin.orders.refunds.store`), `POST refunds/{refund}/complete` (`admin.refunds.complete`), `POST refunds/{refund}/reject` (`admin.refunds.reject`) inside `staff_or_admin` + `EnsureBusinessAccess` | L112, L115–116 |
| **Views** | `resources/views/admin/orders/show.blade.php` | Admin order detail refund request & review forms (`Confirm refund issued`, `Reject request`) | L260–353 |
| | `resources/views/dashboard.blade.php` | Customer dashboard `"Request refund"` form (`orders.refunds.store`) and refund status display | L153–177 |
| **Tests** | `tests/Feature/PaymentRefundsTest.php` | Covers partial/full refunds, maker-checker, idempotency, unverified payment guard, branch isolation, branchless owner review, platform admin isolation | L1–363 |

---

## 3. End-to-End Current State Trace

1. **Refund Initiation (`PaymentRefundController::request` -> `PaymentRefundService::request`):**
   - Route: `orders.refunds.store` (`routes/web.php:219`) or `admin.orders.refunds.store` (`routes/admin.php:112`).
   - Controller checks `Gate::authorize('view', $order)` and validates `payment_transaction_id`, `refund_submission_key` (UUID), `refund_amount` (decimal with up to 2 fractional digits), and `reason` (`max:1000`).
   - Service runs inside `DB::transaction(..., 3)` with `lockForUpdate()` on `Order` and `PaymentTransaction`.
   - Blocks marketplace orders (`$order->seller_id !== null || $order->pet_listing_id !== null`).
   - Requires `PaymentTransactionStatus::Verified` and matching `currency`.
   - Enforces UUID `submission_key` idempotency (including duplicate-key catch on `QueryException`).
   - Sums existing `Requested` + `Refunded` refund amounts for that `PaymentTransaction` and rejects amounts exceeding `$lockedPayment->amount_minor`.
   - Creates `PaymentRefundTransaction` (`status = Requested`) and `PaymentRefundTransactionEvent` (`from_status = null`, `to_status = requested`).
   - Records `AdminAuditLog::record('payment.refund.requested', ...)`.
   - Notifies `shopOwners($order->company_id)` via `InAppNotificationService` (`dedupeKey: "refund:{$refund->id}:requested"`).

2. **Refund Completion (`PaymentRefundController::complete` -> `PaymentRefundService::approve`):**
   - Route: `admin.refunds.complete` (`routes/admin.php:115`).
   - Validates `approval_note` (`required|string|max:1000`).
   - Service locks `Order`, `PaymentTransaction`, and `PaymentRefundTransaction`.
   - Calls `authorizeApprover($actor, $order)` (which restricts branch orders strictly to `MANAGER` and branchless orders strictly to `OWNER`).
   - Enforces maker-checker: `(int) $locked->initiated_by_user_id === (int) $actor->getKey()` throws `AuthorizationException`.
   - Requires `status === PaymentRefundStatus::Requested` and re-verifies reserved sum `<= $payment->amount_minor`.
   - Updates `status = Refunded`, `approved_by_user_id`, `approved_at = now()`, `approval_note`, `refunded_at = now()` via `saveQuietly()`, and logs `PaymentRefundTransactionEvent`.
   - Recomputes order `payment_status`: `Paid` if `netCollected >= total_minor`, `Refunded` if `netCollected === 0`, otherwise `Pending`.
   - Records `AdminAuditLog::record('payment.refund.completed', ...)`.
   - Calls `InAppNotificationService::notifyOrderStatusUpdated()` for the customer (`refund_completed:{$locked->id}`).

3. **Refund Rejection (`PaymentRefundController::reject` -> `PaymentRefundService::reject`):**
   - Route: `admin.refunds.reject` (`routes/admin.php:116`).
   - Validates `approval_note` (`required|string|max:1000`).
   - Runs identical locking, `authorizeApprover()`, maker-checker, and `Requested` state check.
   - Updates `status = Rejected`, `approved_by_user_id`, `approved_at = now()`, `approval_note` via `saveQuietly()`, and logs `PaymentRefundTransactionEvent`.
   - Records `AdminAuditLog::record('payment.refund.rejected', ...)`.
   - Calls `InAppNotificationService::notifyOrderStatusUpdated()` for the customer.

---

## 4. Role & Scope Matrix (Current State)

| Role | Branch Order: Initiate | Branch Order: Review (`complete` / `reject`) | Branchless Order: Initiate | Branchless Order: Review | Marketplace Order |
| :--- | :--- | :--- | :--- | :--- | :--- |
| **Customer (Order Owner)** | Allowed (`web.php`) | Denied (`staff_or_admin` + `EnsureBusinessAccess`) | Allowed (`web.php`) | Denied | Blocked in `PaymentRefundService` |
| **Shop Owner** | Allowed (`$canRequestRefund = true`) | **BLOCKED** (`authorizeApprover` requires `MANAGER`; `$canReviewRefunds = false`) | **BLOCKED** (`authorizeRequester` blocks Owner when `branch_id === null`) | Allowed (`OWNER` required) | Blocked in `PaymentRefundService` |
| **Branch Manager (Same Branch)** | **BLOCKED** (`authorizeRequester` blocks `MANAGER`) | Allowed (only if not initiator) | **BLOCKED** | **BLOCKED** (`authorizeApprover` requires `OWNER`) | Blocked |
| **Branch Manager (Other Branch)** | Denied | Denied (`branch_id` mismatch) | Denied | Denied | Blocked |
| **Employee Seller** | Denied | Denied | Denied | Denied | Blocked |
| **Secondary Platform Admin (No Membership)** | Denied (`EnsureBusinessAccess` + `lockedMembership`) | Denied | Denied | Denied | Denied |
| **Marketplace Seller** | Denied | Denied | Denied | Denied | Blocked (`seller_id !== null`) |

---

## 5. Confirmed Defects & Gaps

1. **[CRITICAL] Shop Owner Blocked from Reviewing Branch-Order Refunds**
   - **Evidence:** `app/Services/PaymentRefundService.php:297-305` (`authorizeApprover`) and `app/Http/Controllers/Admin/OrderController.php:66-69` (`$canReviewRefunds`).
   - **Impact:** On any order with `branch_id !== null`, Shop Owner cannot approve/complete or reject a refund request. In single-owner businesses or branches without a Branch Manager, customer-initiated refunds are permanently stuck in `requested`.

2. **[HIGH] Notification Recipient Mismatch on Refund Request**
   - **Evidence:** `app/Services/PaymentRefundService.php:108-120` notifies `shopOwners($order->company_id)` for every refund request, even when `$order->branch_id !== null`.
   - **Impact:** Branch Managers are not notified of branch refund requests they are expected to review, while Shop Owners receive notifications for branch refunds they are blocked from reviewing.

3. **[MEDIUM] Branchless Order Initiation & Single-Owner Maker-Checker Deadlock**
   - **Evidence:** `app/Services/PaymentRefundService.php:292-294` blocks Shop Owner from initiating refunds on branchless orders (`$order->branch_id === null`), and `app/Http/Controllers/Admin/OrderController.php:70-72` sets `$canRequestRefund = $order->branch_id !== null && ...`.
   - **Impact:** A Shop Owner cannot initiate a refund on behalf of a customer for an online/branchless order (e.g., phone/email support cancellation), and if a company has only one Shop Owner and no Branch Manager, there is no second reviewer for maker-checker.

4. **[MEDIUM] Missing Intermediate `Approved` State & Structured Payout Evidence**
   - **Evidence:** `app/Enums/PaymentRefundStatus.php:1-19`, `database/migrations/2026_11_20_000000_add_currency_snapshots_and_refund_transactions.php:23-39`, `resources/views/admin/orders/show.blade.php:324-331`.
   - **Impact:** Approval and financial payout completion are collapsed into a single `complete` action (`Requested -> Refunded`). There is no way to record "Approved for payout" separately from "Payout executed" with structured payout method / external transfer reference columns.

5. **[LOW / UX] No Central Refund Management Queue**
   - **Evidence:** `routes/admin.php:108-116` exposes no `admin.refunds.index` route; refunds can only be viewed and acted upon by opening each individual `admin/orders/{order}` page.

---

## 6. Security & Authorization Assessment

| Check | Current Implementation | Status | Severity if Regressed |
| :--- | :--- | :--- | :--- |
| **Cross-Company Isolation** | `lockedMembership()` + `(int) $membership->company_id !== (int) $order->company_id` | Enforced | Critical |
| **Cross-Branch Isolation** | `EnsureBusinessAccess` + `(int) $membership->branch_id !== (int) $order->branch_id` for `MANAGER` | Enforced | High |
| **Platform Admin Isolation** | `EnsureBusinessAccess` + `lockedMembership()` rejects users without active business membership; tested in `PaymentRefundsTest.php:268-284` | Enforced | Critical |
| **Maker-Checker Segregation** | `(int) $locked->initiated_by_user_id === (int) $actor->getKey()` throws `AuthorizationException` | Enforced | High |
| **Concurrency & Over-Refund Guard** | `DB::transaction(..., 3)` + `lockForUpdate()` on `Order`, `PaymentTransaction`, `PaymentRefundTransaction` + sum check | Enforced | Critical |
| **Idempotency** | Unique `submission_key` UUID + `QueryException` duplicate lookup | Enforced | Medium |
| **Model Immutability Guard** | `PaymentRefundTransaction::booted()` blocks `updating` / `deleting`; mutations go through `saveQuietly()` inside service | Enforced | Medium |
| **Marketplace Order Exclusion** | `$order->seller_id !== null || $order->pet_listing_id !== null` rejected | Enforced | High |

---

## 7. Recommended Target State & Transition Diagram

### Recommended Authorization Rule
- **Branch-assigned orders (`branch_id !== null`):** Allow both **Shop Owner** (for the order's `company_id`) AND **Branch Manager** (for the order's `company_id` and `branch_id`) to review (`approve`/`complete`/`reject`) refund requests, while preserving maker-checker (`initiated_by_user_id !== actor_id`) when initiated by staff.
- **Branchless orders (`branch_id === null`):** Keep restricted to **Shop Owner** (for the order's `company_id`); Branch Managers remain excluded.
- **Platform Admin without active business membership:** Remains strictly forbidden (`403`).

### State Machine (Recommended Option B vs. Current Option A)

```mermaid
stateDiagram-v2
    [*] --> Requested: Customer or Staff initiates\n(reserves amount_minor)
    Requested --> Approved: Owner or Branch Manager approves\n(optional 2-step flow)
    Requested --> Refunded: Owner or Branch Manager confirms issued\n(current 1-step flow)
    Approved --> Refunded: Confirm payout issued + reference\n(sets refunded_at & updates Order.payment_status)
    Requested --> Rejected: Owner or Branch Manager rejects\n(releases reserved amount)
    Approved --> Rejected: Owner or Branch Manager cancels before payout
    Refunded --> [*]
    Rejected --> [*]
```

---

## 8. Notification & Audit Log Alignment Plan

1. **On `request()`:**
   - If `$order->branch_id === null`: notify `shopOwners($order->company_id)`.
   - If `$order->branch_id !== null`: notify **both** `shopOwners($order->company_id)` and active `branchManagers($order->company_id, $order->branch_id)` (excluding the initiator if staff-initiated).
2. **On `approve()` / `complete()` / `reject()`:**
   - Continue notifying the customer via `InAppNotificationService::notifyOrderStatusUpdated()` with deep link to the customer order/dashboard view.
   - Continue recording `PaymentRefundTransactionEvent` and `AdminAuditLog::record(...)` with `company_id`, `branch_id`, `order_id`, `payment_transaction_id`, and `payment_refund_transaction_id`.

---

## 9. Explicit Product-Owner Decisions Required Before Stage 2

1. **Workflow Granularity:** Keep the existing 1-step `Requested -> Refunded / Rejected` flow (fast, zero migration risk) OR add an intermediate `Approved` state (`Requested -> Approved -> Refunded / Rejected`) with structured `refund_method` / `external_reference` columns?
2. **Branchless Staff Initiation:** Should Shop Owners also be allowed to initiate refunds on branchless online orders (`branch_id === null`), or should branchless initiation remain customer-only?
3. **Single-Owner Maker-Checker Exception:** For customer-initiated refunds, maker-checker already passes (`customer !== owner`). If a single-owner company has no Branch Manager and the Shop Owner initiates a refund on a branch order, should a second reviewer still be strictly required, or should customer-initiated requests remain the standard path?
4. **Admin Refund Queue Page:** Should Stage 2 add a dedicated `/admin/refunds` queue page (with status filters), or keep refund management inside `/admin/orders/{order}`?

---

## 10. Recommended Stage 2 Implementation Plan (Minimal & Scoped)

1. Update `PaymentRefundService::authorizeApprover()` (`app/Services/PaymentRefundService.php:297-305`) so `Shop Owner` (matching `company_id`) is authorized for both branchless and branch-assigned orders, while `Branch Manager` remains scoped to matching `company_id` + `branch_id`.
2. Update `Admin\OrderController::show()` (`app/Http/Controllers/Admin/OrderController.php:66-69`) so `$canReviewRefunds` matches `authorizeApprover()` (`OWNER` for any order in the company, or `MANAGER` for matching `branch_id`).
3. Update `PaymentRefundService::request()` notification dispatch (`app/Services/PaymentRefundService.php:108-120`) to notify `branchManagers()` in addition to `shopOwners()` on branch orders.
4. Optionally (pending Product-Owner Decision #1 & #4): add `Approved` status / payout reference fields and/or `/admin/refunds` index route + view.

---

## 11. Regression Test Plan

Add/update tests in `tests/Feature/PaymentRefundsTest.php` to verify:
1. **Shop Owner can complete and reject a branch-order refund** initiated by a customer (and sees review controls on `admin.orders.show`).
2. **Shop Owner cannot review a branch-order refund for a different company** (`403`).
3. **Branch Manager of the same branch can still complete/reject**, while **Branch Manager of another branch is forbidden (`403`)**.
4. **Maker-checker remains enforced** when Shop Owner or Branch Manager initiates a refund (cannot self-complete or self-reject).
5. **Secondary Platform Admin without active business membership remains forbidden (`403`)**.
6. **In-app notifications** reach Shop Owner and same-branch Manager on branch refund request, and reach Customer on completion/rejection.

---

## 12. Preservation & Verification Evidence

- **Scope Compliance:** Strictly read-only inspection; no source files, config, `.env`, or database records were modified.
- **Deliverable Created:** `docs/audits/PHASE_2_REFUND_MANAGEMENT_AUDIT.md`.

---

## 13. Sign-Off / Next Step Gate

Stage 1 Read-Only Audit is complete. Awaiting Product-Owner decisions on Section 9 before authorizing **Stage 2: Refund Management Implementation**.
