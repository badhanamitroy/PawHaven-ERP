# 09 — Feature Classification Matrix

Classification key:
- **Reuse Directly:** Industry-neutral, production-grade core.
- **Generalize / Configure:** Reusable structure requiring vertical terminology, attributes, or UX completion.
- **Isolate as Optional Module:** Valid feature, but vertical-specific (Pet) or optional (HR).
- **Replace / Retire:** Proprietary or obsolete UI stack (`Flux`, `Volt`).
- **Build New:** Missing Universal ERP capabilities.

| Feature / Subsystem | Current Implementation | Classification | Notes |
|---|---|---|---|
| **Company & Multi-Branch RBAC** | `companies`, `branches`, `business_memberships`, `CompanyConfigService` | **Reuse Directly** | Verify MySQL/MariaDB parity for generated columns |
| **Authentication, 2FA, OTP, Passkeys, Devices** | Fortify + 18 React Inertia pages (`Auth/*`, `Settings/*`) | **Reuse Directly** | Commercial-safe React + HeadlessUI + Lucide |
| **Product Catalog & Categories** | `product_categories`, `products`, `branch_product_prices` | **Generalize / Configure** | Add variants (size/color), batch/expiry, serial/IMEI, multi-UOM; generalize `ingredients`/`storage_instructions` |
| **Promotions & Coupons** | `promotions`, `coupons`, `discount_redemptions` | **Reuse Directly** | Already supports `company_id`, `branch_id`, `sales_channel` |
| **Online Orders & Fulfilment** | `orders`, `order_items`, `order_fulfilment_events` | **Generalize / Configure** | Decouple nullable `pet_listing_id` / `seller_id` marketplace hooks |
| **POS Sales Desk** | `EmployeeSalesDeskController`, `pos_submission_key` | **Generalize / Configure** | Add cash register/shift closeout, barcode flow, React UI |
| **Inventory Stock Ledger** | `inventory_movements` (`InventoryMovementType`) | **Generalize / Configure** | Add unit-cost snapshot (`cost_minor`) for COGS/valuation & branch transfers |
| **Returns & Refunds** | `product_returns`, `payment_refund_transactions`, `PaymentRefundService` | **Reuse Directly** | Phase 2.2 `PartiallyRefunded` + `submission_key` solid |
| **Payment Ledger & MFS** | `payment_transactions`, `PaymentMethod` (`bkash`/`nagad`/`rocket`) | **Generalize / Configure** | Add receiver account config, online customer TxID/proof, duplicate TxID guard, verification queue |
| **HR & Recruitment** | `job_postings`, `job_applications`, `employment_offers` | **Isolate as Optional Module** | Industry-neutral; toggleable per business |
| **Pet Marketplace & Adoption Community** | `pet_listings`, `breeds`, `adoption_inquiries`, `adoption_case_*` | **Isolate as Optional Module** | Pet-vertical only; gate behind `modules.pet_marketplace` |
| **Public Storefront & Customer Dashboard** | `welcome.blade.php`, `dashboard.blade.php`, `marketplace/*` | **Generalize + Migrate to React** | Remove pet hardcoding, fix `show.blade.php`, migrate off Blade/Flux |
| **Admin, Seller & POS Blade/Volt/Flux Views** | `152` Flux usages, `8` Volt views | **Replace / Retire** | Migrate to React + TypeScript + Inertia v3; drop `livewire/flux` |
| **Double-Entry Accounting & GL** | *None* | **Build New** | COA, Journal Entries, Vouchers, Fiscal Years, Period Locks, Trial Balance, P&L, Balance Sheet |
| **Procurement, Suppliers & AP** | *None* | **Build New** | Suppliers, Purchase Orders, GRN receiving, Supplier Bills, AP payments |
| **B2B / Customer Credit & AR** | *None* | **Build New** | Customer directory/credit limits, AR invoices, aging, receipts |
| **Vertical / Business Profile Configurator** | *None* | **Build New** | Vertical presets (Retail, Fashion, Electronics, Grocery, Cosmetics, Wholesale, Pet) |
