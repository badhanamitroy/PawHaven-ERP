# 03 — Database Schema Inventory

**Source:** Direct read-only inspection of `database/database.sqlite` (`50` tables, `28` applied migrations) and pending migrations in `database/migrations/` (`7` unapplied in persistent SQLite, including Phase 3B adoption & notification tables).

---

## 1. Persistent SQLite Table Inventory (50 Tables)

### Organization, Auth & System (11 Tables)
- `users` (7 rows in persistent DB): includes `role`, `two_factor_*`, `appearance_preference`, `notification_preferences`, `avatar_path`.
- `companies` (1 row): single-installation guard (`installation_guard integer as (1)`).
- `branches` (0 rows): `company_id`, `code`, `name`, `city`, `is_active`.
- `business_memberships` (1 row): `user_id`, `company_id`, `branch_id`, `role`, `is_active`, generated columns `active_assignment_user_id`, `active_owner_company_id`, composite FK `(branch_id, company_id)`.
- `company_settings`, `settings`, `invitations`, `admin_audit_logs`, `passkeys`, `user_device_sessions`, `password_reset_tokens`, `sessions`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `migrations` (`28` rows).

### Commerce, Catalog, Pricing & Inventory (11 Tables)
- `product_categories` (5 rows): `company_id`, `parent_id` (hierarchical), `slug`, `order`, `is_active`, `image_path`, SEO fields.
- `products` (6 rows): `product_category_id`, `company_id`, `branch_id`, `sku`, `price_minor`, `sale_price_minor`, `cost_price_minor`, `tax_rate_bps`, `currency`, `stock_quantity`, `low_stock_threshold`, `is_physical`, `weight_grams`, `length_mm`, `width_mm`, `height_mm`, `ingredients`, `storage_instructions`, `archived_at`.
- `branch_product_prices`: per-branch price overrides (`price_minor`, `currency`).
- `promotions`, `promotion_categories`, `promotion_products`
- `coupons`, `coupon_categories`, `coupon_products`, `discount_redemptions`
- `inventory_movements` (6 rows): append-only ledger (`movement_type`, `quantity_delta`, `quantity_after`, `reference_key`, `order_id`, `order_item_id`, `product_return_id`, `actor_user_id`, `branch_id`, `activity_branch_id`).

### Orders, Fulfilment, Returns & Payments (8 Tables)
- `orders` (0 rows): supports both `online` and `pos` (`sales_channel`), `pos_submission_key`, `online_submission_key`, `company_id`, `branch_id`, `employee_seller_id`, `seller_id`, `pet_listing_id`, `subtotal_minor`, `delivery_fee_minor`, `promotion_discount_minor`, `coupon_discount_minor`, `total_minor`, `currency`, `payment_method`, `payment_status`, `fulfilment_status`, delivery timestamps.
- `order_items`: `product_id`, `sku`, `price_minor`, `base_price_minor`, `resolved_price_minor`, `promotion_discount_minor`, `coupon_discount_minor`, `quantity`, `subtotal_minor`.
- `order_fulfilment_events`: immutable audit log of status transitions.
- `product_returns`, `product_return_events`: return requests, inspection (`resellable_quantity`, `damaged_quantity`), and audit trail.
- `payment_transactions` (0 rows): `order_id`, `submission_key`, `transaction_reference`, `reference_hash`, `payment_method`, `amount_minor`, `currency`, `status`, `source`, `recorded_by_user_id`, `verified_by_user_id`, `verified_at`.
- `payment_transaction_events`
- `payment_refund_transactions` (0 rows) & `payment_refund_events`: refund requests, approvals, `submission_key` idempotency, `original_transaction_reference`.

### HR & Recruitment (5 Tables)
- `job_postings`, `job_posting_branches`, `job_applications`, `employment_offers`, `employment_offer_otp_challenges`.

### Pet Marketplace & Legacy Adoption Tables in Persistent DB (5 Tables)
- `pet_categories`, `breeds`, `pet_listings` (0 rows — missing `owner_role` in persistent DB until pending migrations run), `listing_images`, `listing_moderation_actions`, `saved_pets`.

---

## 2. Pending Migrations (Not Yet Applied to `database/database.sqlite`)

`7` migrations exist in `database/migrations/` that are not yet in the persistent `migrations` table (which is why hitting `/dashboard` on the persistent DB caused `no such table: adoption_inquiries`):
- `owner_role` addition to `pet_listings` (`2026_12_08_000100`)
- `adoption_inquiries` & `adoption_inquiry_messages` (`2026_12_08_000200`)
- `branch_id` & coordinator fields on adoption tables (`2026_12_08_000300`)
- `adoption_case_assignments` & `adoption_case_notes` (`2026_12_08_000400`)
- `in_app_notifications` and related pending schema updates.

---

## 3. Schema Strengths & Gaps for Universal ERP

- **Strengths:** Integer minor-unit currency (`*_minor` + `currency`), `tax_rate_bps` & `cost_price_minor` already present on `products`, `restrict` foreign keys protecting financial/order/inventory history, and `submission_key` idempotency columns on orders, payments, refunds, returns, and inventory movements.
- **Gaps:**
  1. **Zero accounting tables** (`accounts`, `journal_entries`, `journal_lines`, `fiscal_years`, `accounting_periods`, `vouchers`).
  2. **Zero supplier/procurement tables** (`suppliers`, `purchase_orders`, `purchase_order_items`, `goods_receipts`, `supplier_bills`).
  3. **Zero customer CRM/credit-ledger tables** (`customers` directory separate from `users` or `customer_ledger_entries` for B2B/wholesale credit).
  4. **Pet-specific columns on `products`:** `ingredients` and `storage_instructions` (useful for food/grocery/cosmetics, neutral if renamed or generalized into `attributes`/`specifications`).
  5. **SQLite-specific virtual columns** on `companies` and `business_memberships` need DDL verification for MySQL/MariaDB production targets.
