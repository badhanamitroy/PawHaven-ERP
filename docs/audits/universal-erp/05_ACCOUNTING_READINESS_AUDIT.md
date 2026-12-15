# 05 — Accounting Readiness Audit

## 1. Current Financial & Inventory Recording Capabilities

PawHeaven has **operational sub-ledgers** for stock, payments, refunds, and sales reporting, **but zero double-entry general ledger (GL) accounting**.

### What Exists Today
1. **Minor-Unit Monetary Discipline:** Orders, order items, products (`price_minor`, `sale_price_minor`, `cost_price_minor`, `tax_rate_bps`), promotions, coupons, payments, and refunds all store amounts as integer minor units (`*_minor`) paired with a `currency` code (`USD` default).
2. **Append-Only Stock Ledger (`inventory_movements`):** Tracks `quantity_delta`, `quantity_after`, `movement_type` (`InventoryMovementType`), `reference_key`, `order_id`, `product_return_id`, `branch_id`, and `activity_branch_id`.
3. **Payment & Refund Ledger (`payment_transactions`, `payment_refund_transactions`):** Tracks payment methods, amounts, verification status, refund approvals, and immutable event logs (`payment_transaction_events`, `payment_refund_events`).
4. **Operational Sales Reporting (`SalesReportingService`):** Aggregates order revenue, discounts, and refunds operationally from `orders` and `payment_refund_transactions`.

---

## 2. Missing ERP Accounting Components

Every foundational double-entry accounting component is currently **Missing**:

| Accounting Component | Current Status | Required for Universal ERP |
|---|---|---|
| **Chart of Accounts (COA)** | Missing | Hierarchical `Asset`, `Liability`, `Equity`, `Revenue`, `Expense` accounts per company |
| **Journal Entries & Lines** | Missing | Balanced `debit_minor == credit_minor` headers + immutable posted lines + reversal entries |
| **Accounting Vouchers** | Missing | Payment, Receipt, Journal, Contra, Sales, Purchase, Credit/Debit Note vouchers |
| **Financial Years & Period Locks** | Missing | Fiscal calendar, open/closed/locked periods preventing backdated edits |
| **Cost Centres / Branch Accounting** | Missing | Branch-level P&L and cost-center tagging on journal lines |
| **Accounts Receivable (AR)** | Missing | Customer invoices, credit sales, aging reports, payment allocation |
| **Accounts Payable (AP)** | Missing | Supplier bills, purchase receipts, vendor aging, bill payments |
| **Inventory Valuation / COGS Posting** | Missing | FIFO / Weighted Average costing posting `Dr COGS / Cr Inventory` on sale/return |
| **Tax / VAT Ledger** | Partial (`tax_rate_bps` column only) | Output VAT payable, Input VAT receivable, tax summary reports |
| **Financial Statements** | Missing | `Trial Balance`, `Profit & Loss (Income Statement)`, `Balance Sheet`, `Cash Flow` |

---

## 3. Readiness & Architectural Recommendations

- **Good News:** Because `orders`, `payment_transactions`, `payment_refund_transactions`, `product_returns`, and `inventory_movements` already have `company_id`, `branch_id`, `*_minor` integer amounts, and idempotency `submission_key`s, an automated **Accounting Posting Engine** can subscribe to domain events/services without rewriting commerce workflows.
- **Critical Rule:** Never allow direct deletion or mutation of posted `journal_entries`. Corrections must create reversing journal entries, and closed fiscal periods must reject posting at the service and database-check layers.
- **Costing Gap:** `products.cost_price_minor` is currently a single mutable column on `products`. Accurate ERP COGS requires storing unit cost snapshots on `inventory_movements` and `order_items` (weighted average or FIFO lot layers).
