# 06 — Payment & Financial Audit

## 1. Supported Payment Architecture

### Enums & Ledger Tables
- **`App\Enums\PaymentMethod`:** `cash`, `card`, `bkash`, `nagad`, `rocket`, `online_gateway` (plus `cod` default on `orders.payment_method`).
- **`App\Enums\PaymentStatus`:** `pending`, `paid`, `partially_refunded`, `refunded`.
- **`App\Enums\PaymentRefundStatus`:** `requested`, `approved`, `refunded`, `rejected`.
- **Tables:**
  - `payment_transactions`: `order_id`, `submission_key`, `transaction_reference`, `reference_hash`, `payment_method`, `amount_minor`, `currency`, `status`, `source`, `recorded_by_user_id`, `verified_by_user_id`, `verified_at`, `verification_note`.
  - `payment_transaction_events`: immutable status-transition audit trail.
  - `payment_refund_transactions`: `payment_transaction_id`, `submission_key`, `original_transaction_reference`, `amount_minor`, `currency`, `status`, `reason`, `initiated_by_user_id`, `approved_by_user_id`, `approved_at`, `approval_note`, `refunded_at`.
  - `payment_refund_events`: immutable refund status-transition audit trail.

---

## 2. Phase 2.2 Refund Accounting Corrections (Verified Baseline)

Per `docs/audits/PHASE_2_2_REFUND_ACCOUNTING_CORRECTIONS.md` and `App\Services\PaymentRefundService`:
- `PaymentStatus::PartiallyRefunded` (`partially_refunded`) was added so partial refunds do not prematurely mark an order/payment fully `refunded`.
- `submission_key` idempotency and race-condition handling protect against duplicate refund requests/approvals.
- `original_transaction_reference` links refunds back to the original payment reference for reconciliation.

---

## 3. POS vs. Online MFS (bKash / Nagad / Rocket) Gap Analysis

| Capability | POS Sales Desk (`EmployeeSalesDeskController`) | Online Storefront Checkout |
|---|---|---|
| **MFS Payment Methods (`bkash`, `nagad`, `rocket`)** | **Supported** — staff records reference at POS | **Incomplete** — enum exists, but customer online MFS workflow is missing |
| **Configurable Receiver Accounts (Central / Branch)** | Not applicable / missing | **Missing** — no table or settings UI for merchant bKash/Nagad/Rocket numbers & instructions |
| **Customer TxID & Screenshot Submission** | Not applicable | **Missing** — checkout lacks manual MFS TxID, sender phone, and proof upload |
| **Duplicate TxID Replay Protection** | `reference_hash` column exists on `payment_transactions` | **Partial** — needs strict unique/scoped duplicate-TxID enforcement across pending/verified online payments |
| **Staff Verification Queue (Maker-Checker)** | Recorded directly by cashier | **Missing** — needs admin/branch manager verification queue (`submitted` → `verified` / `rejected`) before order confirmation |

---

## 4. Financial Integrity Risks Identified

1. **Unapplied Migrations in Persistent DB:** `orders`, `payment_transactions`, and `payment_refund_transactions` all have `0` rows in `database/database.sqlite`, and 7 migrations are pending; environment parity must be verified before any financial testing.
2. **Gateway Integration Stub:** `PaymentMethod::OnlineGateway` exists in the enum without a live multi-gateway adapter (SSLCommerz / Stripe / bKash Merchant API) abstraction.
3. **No Cash Drawer / Shift Reconciliation:** POS supports cash/card/MFS per order, but lacks `cash_registers` / `pos_shifts` (opening float, cash drops, expected vs. counted closing balance).
