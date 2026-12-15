# 11 — Proposed Implementation Roadmap

> **Note:** This roadmap is a planning blueprint only. **Phase U1 has NOT been started.**

---

## Phase U0 — Pre-Transformation Stabilization (Mandatory Gate)
- Fix the `resources/views/marketplace/show.blade.php` Blade `@endif` parse error (`ListingImageUrlTest` & `ListingVisibilityAndFavoritesTest`).
- Clear the `15` PHPStan errors and `3` Pint unused-import issues from Phase 3B.
- Complete Phase 3B coordinator-mediated adoption browser acceptance on a disposable database.
- Reconcile and apply the `7` pending migrations cleanly after backing up `database/database.sqlite`.

## Phase U1 — Universal Domain Abstraction & Module Isolation
- Introduce `business_profile` / vertical presets (`retail`, `fashion`, `electronics`, `grocery`, `cosmetics`, `wholesale`, `pet`) in `company_settings`.
- Gate Pet Marketplace & Adoption routes/UI behind `EnsureModuleEnabled:pet_marketplace`.
- Externalize all remaining hardcoded `"PawHaven"` strings and pet-only copy in `welcome.blade.php`, `dashboard.blade.php`, and notifications.
- Verify MySQL 8 / MariaDB DDL parity for `companies` and `business_memberships` generated columns.

## Phase U2 — Procurement, Suppliers & Extended Catalog
- Add `suppliers`, `purchase_orders`, `purchase_order_items`, `goods_receipts`, and `supplier_bills`.
- Add `product_variants` (size/color/attributes), `units_of_measure` (multi-UOM conversion), `product_batches` (lot/expiry), and `product_serials` (IMEI/serial) — enabled conditionally by vertical preset.
- Add unit-cost tracking (`unit_cost_minor`, `total_cost_minor`) to `inventory_movements` for Weighted Average / FIFO COGS.

## Phase U3 — Double-Entry Accounting & Financial Statements Core
- Build `fiscal_years`, `accounting_periods` (with period locks), `chart_of_accounts`, `journal_entries`, `journal_lines`, and `accounting_vouchers`.
- Implement automated `AccountingPostingService` listeners/hooks for:
  - POS & Online Sales (`Dr Cash/Bank/AR`, `Cr Sales Revenue`, `Cr Output Tax`; `Dr COGS`, `Cr Inventory`)
  - Customer Returns & Refunds (`PaymentRefundService` + `product_returns`)
  - Purchase Receipts & Supplier Payments (`Dr Inventory`, `Cr AP` → `Dr AP`, `Cr Cash/Bank`)
- Deliver `Trial Balance`, `Profit & Loss`, `Balance Sheet`, `General Ledger`, `AR Aging`, and `AP Aging` reports with branch cost-center filtering.

## Phase U4 — Online MFS Verification & POS Shift Controls
- Add central/branch MFS receiver account settings (`bkash`, `nagad`, `rocket`).
- Implement customer checkout MFS TxID + sender phone + screenshot upload with strict duplicate-TxID/hash replay protection.
- Build admin/branch-manager payment verification queue (`submitted` → `verified` / `rejected`).
- Add POS cash register shifts (`pos_shifts`) and end-of-day Z-report reconciliation.

## Phase U5 — Complete React + TypeScript Migration & Commercial Packaging
- Migrate remaining Blade/Volt/Flux pages (Storefront, Customer Dashboard, POS, Inventory, Admin, Accounting, Seller) to React 19 + TypeScript + Inertia v3.
- Remove `livewire/flux` and `livewire/livewire` from `composer.json`.
- Re-run full transitive npm & Composer license audit (`docs/release/THIRD_PARTY_LICENSES.md`).
- Build buyer onboarding/vertical-selection installer and verify full PHPUnit, PHPStan, Pint, `tsc --noEmit`, Vite build, and desktop/mobile browser acceptance.
