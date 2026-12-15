# 10 — Transformation Gap Analysis

## 1. Architectural Gaps (PawHeaven → Universal ERP)

| Gap ID | Area | Current State | Target Universal ERP State | Severity |
|---|---|---|---|---|
| **GAP-01** | **Double-Entry Accounting** | Operational sales/refund/stock logs only; zero GL tables | Full COA, balanced Journal Entries, Vouchers, Fiscal Periods, Period Locks, AR/AP, Trial Balance, P&L, Balance Sheet | **Critical** |
| **GAP-02** | **Proprietary UI Dependency** | `152` `livewire/flux` (`v2.20.1` proprietary) references & `8` Volt views | 100% React 19 + TypeScript + Inertia v3 + MIT/ISC primitives; `livewire/flux` removed | **Critical** |
| **GAP-03** | **Procurement & Suppliers** | Manual stock adjustments only; no vendor/PO/GRN tables | Suppliers, Purchase Orders, Goods Receipts (GRN → `inventory_movements`), Supplier Bills, AP | **High** |
| **GAP-04** | **Industry Neutrality & Vertical Presets** | Hardcoded PawHeaven branding & pet sections in `welcome.blade.php`, `dashboard.blade.php`, `routes/web.php` | Vertical preset engine + modular feature flags (`pet_marketplace` optional) | **High** |
| **GAP-05** | **Catalog Extensions (Variants, Lot/Expiry, Serial, UOM)** | Flat `products` table with `ingredients`/`storage_instructions` | Product Variants (Fashion), Batch/Expiry (Grocery/Cosmetics), Serial/IMEI (Electronics), Multi-UOM | **High** |
| **GAP-06** | **Online Manual MFS & Gateway Flow** | MFS works in POS; missing online receiver config, customer TxID submission, & verification queue | Full online MFS submission + duplicate TxID protection + maker-checker verification + gateway adapter | **High** |
| **GAP-07** | **Inventory Costing & COGS** | Single mutable `products.cost_price_minor` | Immutable unit-cost snapshots on `inventory_movements` & `order_items` (Weighted Avg / FIFO) | **High** |
| **GAP-08** | **Existing Quality & Migration Debt** | `marketplace/show.blade.php` Blade `ParseError`, `15` PHPStan errors, `3` Pint issues, `7` pending migrations on persistent SQLite | Clean PHPUnit, PHPStan, Pint, `tsc --noEmit`, and synchronized migrations | **Blocker (Pre-U1)** |
| **GAP-09** | **MySQL/MariaDB DDL Parity** | SQLite virtual columns on `companies` and `business_memberships` | Tested migrations & CI matrix for SQLite, MySQL 8+, and MariaDB | **Medium** |
| **GAP-10** | **POS Shift & Cash Register Control** | Per-order POS recording without shift open/close reconciliation | `pos_registers` / `pos_shifts` with opening float, cash drops, and Z-report reconciliation | **Medium** |
