# 02 — Business Domain Audit

PawHeaven spans **four distinct business domains** inside a single codebase. Understanding their boundaries is critical for Universal ERP extraction.

---

## 1. Domain Map & Maturity

| Domain | Core Entities | Current Maturity | Universal ERP Alignment |
|---|---|---|---|
| **A. Multi-Branch Organization & RBAC** | `companies`, `branches`, `business_memberships`, `company_settings`, `invitations`, `admin_audit_logs` | **Production-grade** | **100% Core** — directly reusable as the multi-branch tenant/company backbone |
| **B. Retail Commerce, POS & Inventory** | `product_categories`, `products`, `branch_product_prices`, `promotions`, `coupons`, `discount_redemptions`, `orders`, `order_items`, `order_fulfilment_events`, `inventory_movements`, `product_returns`, `product_return_events` | **Production-grade** | **90% Core** — industry-neutral commerce & stock engine; needs procurement/suppliers & multi-UOM |
| **C. Payments & Refunds** | `payment_transactions`, `payment_transaction_events`, `payment_refund_transactions`, `payment_refund_events` | **Solid ledger, partial MFS UX** | **80% Core** — lacks customer online MFS TxID submission & double-entry GL posting |
| **D. HR & Recruitment** | `job_postings`, `job_posting_branches`, `job_applications`, `employment_offers`, `employment_offer_otp_challenges` | **Functional** | **Optional ERP Module** — industry-neutral recruitment; can be toggled per business |
| **E. Pet Marketplace & Adoption Community** | `pet_categories`, `breeds`, `pet_listings`, `listing_images`, `listing_moderation_actions`, `saved_pets`, `adoption_inquiries`, `adoption_inquiry_messages`, `adoption_case_assignments`, `adoption_case_notes` | **Phase 3B partially verified** | **Vertical-Only** — specific to Pet businesses; must be isolated from universal ERP core |

---

## 2. Role & Permission Boundaries

PawHeaven enforces strict role separation across `users.role` and `business_memberships`:

1. **Public Guest:** Browses storefront, product catalog, pet listings, and careers; cannot submit purchase/adoption inquiries without verified authentication.
2. **Customer (`role=customer`):** Shops online, tracks orders/returns, manages account/security/passkeys, and (via Phase 1–3B) submits customer-owned adoption/rehoming listings and adoption applications.
3. **Marketplace Seller:** Manages commercial/adoption `pet_listings` (`owner_role=seller`) and seller `orders`; isolated from internal POS and company ERP operations.
4. **Employee Seller:** Branch-scoped POS sales desk (`EmployeeSalesDeskController`); intentionally blocked from `/admin/inventory` (returns `403`).
5. **Branch Manager:** Branch-scoped inventory, fulfilment, returns, and (in Phase 3B) coordinator-mediated adoption cases for their assigned branch only.
6. **Central Admin / Shop Owner (Admin with active `BusinessMembership` `role=owner`, `branch_id=null`):** Full company-wide oversight across all branches, settings, pricing, promotions, refunds, HR offers, and final adoption case authorization.
7. **Platform / Secondary Admin (`users.role=admin` without active company Owner membership):** Restricted from company-wide operational/adoption authority unless explicitly granted membership.

---

## 3. Key Domain Observations

- **No Accounting Domain Yet:** Revenue, refunds, and inventory cost (`cost_price_minor` exists on `products`) are tracked operationally, not via balanced debit/credit ledger accounts.
- **No Procurement / Supplier Domain Yet:** Stock enters via manual adjustments (`inventory_movements`), not via Vendors, Purchase Orders, Goods Receipt Notes (GRN), or Accounts Payable bills.
- **Single-Company Installation Guard:** `companies.installation_guard` enforces a single company per installation, while `branches` supports multi-branch operations within that company. Converting to SaaS multi-tenancy later would require lifting `installation_guard`, whereas single-business ERP buyers benefit from this simplicity.
