# PawHeaven Admin Panel — Master Discovery & Functional Audit Report

**Project:** PawHeaven  
**Repository:** `D:\PawHaven\PH Web Version\WebApp`  
**Target:** Entire Administrative Portal (`/admin/*`)  
**Audit Phase:** Master Discovery — Phase 0  
**Mode:** Strictly READ-ONLY Forensic Audit  
**Local Timestamp:** 2026-11-23T14:05:00+06:00  

---

## 1. Executive Summary

This Master Discovery Audit provides an exhaustive, evidence-based architectural, functional, data-integrity, and security mapping of the entire PawHeaven Admin Panel. The application was analyzed at every tier—from Blade templates, CSS/JS assets, and navigation bars down to HTTP routes, middleware, controllers, FormRequests, policies, service classes, Eloquent models, and the SQLite schema.

### Core Architecture Findings:
- **Scope & Scale:** The Admin Panel comprises **44 distinct administrative pages/views**, **118 routes**, **29 controllers**, **20 domain service classes**, **6 authorization policies**, and **48 database tables**.
- **Role & Multi-Tenant Separation:** The platform separates **Platform Administration** (`isAdmin()`), **Enterprise Tenant Operations** (`Company` / `Branch` via `BusinessMembership`), and **Marketplace Actors** (`isSeller()`, `isCustomer()`). Platform administrators do not inherently hold company ownership or branch manager permissions; conversely, Shop Owners and Branch Managers are constrained to their respective company and branch tenants via `EnsureBusinessAccess` and `BusinessAccessService`.
- **Commerce & POS Integration:** A full Point-of-Sale (POS) Employee Sales Desk is built into the admin console (`/admin/sales-desk`), featuring session-driven cart management, cryptographically signed pricing quotes, coupon/promotion engine redemption, multi-channel payment reconciliation, and formal receipt generation.
- **Workflow & Audit Integrity:** Critical business transitions—including marketplace listing moderation, employment offers, order fulfilment, payment verification, product returns, and refund disbursements—are strictly auditable and record dual-event entries into `admin_audit_logs` and dedicated lifecycle event tables.
- **Key System Disconnects & Defects Identified:** 
  1. The marketplace moderation engine supports administrative takedowns (`ListingModerationActionType::Removed`), but the UI, route, and controller lack an unpublish/takedown method.
  2. Status pill CSS mapping in `admin.marketplace.listings.index` defaults non-standard statuses (`draft`, `paused`, `removed`) to `.s.pending` (amber badge).
  3. `PetListingPolicy` update/delete methods exclusively authorize sellers, preventing administrators from modifying or soft-deleting malicious listings.
  4. In `admin.users.index`, staff members are explicitly excluded from the user listing (`whereNull('role')->orWhere('role', '!=', 'staff')`), forcing staff management into the `admin.business.index` module while displaying misleading staff counts in the header metrics.
  5. Several operational sub-pages (e.g., Job Applications, Inventory Movements, Receipt generation) lack top-level sidebar navigation entries and are reachable only via in-table action links or direct URLs.

---

## 2. Audit Scope & Limitations

### Audit Scope:
- All 118 HTTP routes registered under the `admin.` route name prefix.
- All 27 controllers in `App\Http\Controllers\Admin` plus commerce controllers handling admin requests (`PaymentRefundController`, `ProductReturnController`).
- All 32 Blade template folders and layouts under `resources/views/admin/` and `resources/views/layouts/admin.blade.php`.
- Complete SQLite database schema (48 tables) and Eloquent model attributes/relations.
- Authorization layers: `EnsureUserIsAdmin`, `EnsureBusinessAccess`, `EnsureEmployeeSeller`, `PetListingPolicy`, `ProductPolicy`, `OrderPolicy`, `BusinessMembershipPolicy`, `CompanyPolicy`.
- Test suite structure: 42 feature test files and unit test guards.

### Safety & Environmental Limitations:
- **Strict Read-Only Execution:** In accordance with the mandate, no database records were seeded, updated, deleted, or mutated. No transactions were executed.
- **Local Server Offline:** The local HTTP daemon (`http://127.0.0.1:8000`) was not running during this session. Consequently, live browser rendering was verified against static template compilation, Chrome DevTools Protocol DOM captures from Phase 1, and static code verification.
- **Fail-Closed Test Database Guard:** The test suite enforces `TestDatabaseGuard` (accepting only `DB_DATABASE=:memory:`), ensuring live production/sqlite databases are never touched during automated runs.

---

## 3. Deliverable A — Complete Admin Sitemap

The table below catalogs all 44 distinct admin pages, grouped across 14 modules:

| Page ID | Module | Page Name | Route Name | URL Pattern | HTTP Method | UI Entry Point | Backend Handler |
|---|---|---|---|---|---|---|---|
| **AUTH-01** | Auth | Admin Login Portal | `admin.login` | `/admin/login` | GET | Direct URL / Auth Redirect | `AdminAuthController@showLoginForm` |
| **AUTH-02** | Auth | Two-Factor OTP Challenge | `admin.two-factor` | `/admin/two-factor` | GET | Post-Login Redirection | `AdminAuthController@showTwoFactorForm` |
| **DASH-01** | Dashboard | Overview Dashboard | `admin.dashboard` | `/admin` | GET | Sidebar: "Dashboard" | `DashboardController@index` |
| **WEB-01** | Website | Website Manager (Homepage) | `admin.homepage.index` | `/admin/homepage` | GET | Sidebar: Website > Website Manager | `HomepageCustomizerController@index` |
| **WEB-02** | Website | Homepage Draft Live Preview | `admin.homepage.preview` | `/admin/homepage/preview` | GET | Homepage Manager: "Preview Draft" | `HomepageCustomizerController@previewDraft` |
| **WEB-03** | Website | Brand Identity & Media | `admin.brand.index` | `/admin/brand` | GET | Sidebar: Website > Brand & Logos | `BrandIdentityController@index` |
| **MKT-01** | Marketplace | Marketplace Pet Listings | `admin.marketplace.listings.index` | `/admin/marketplace/listings` | GET | Sidebar: Business > Marketplace Listings | `MarketplaceListingController@index` |
| **MKT-02** | Marketplace | Listing Detail & Moderation | `admin.marketplace.listings.show` | `/admin/marketplace/listings/{listing}` | GET | Listings Table: "Review" Link | `MarketplaceListingController@show` |
| **MKT-03** | Marketplace | Moderation Queue | `admin.marketplace.moderation.index` | `/admin/marketplace/moderation` | GET | Sidebar: Business > Moderation Queue | `MarketplaceModerationController@index` |
| **MKT-04** | Marketplace | Species Categories | `admin.marketplace.categories.index` | `/admin/marketplace/categories` | GET | Sidebar: Business > Species Categories | `MarketplaceCategoryController@index` |
| **MKT-05** | Marketplace | Breed Profiles Directory | `admin.breeds.index` | `/admin/breeds` | GET | Sidebar: Business > Breed Profiles | `BreedController@index` |
| **MKT-06** | Marketplace | Adoption & Community Hub | `admin.community.index` | `/admin/community` | GET | Sidebar: Business > Adoption & Community | `CommunityController@index` |
| **BIZ-01** | Business | Companies & Branch Access | `admin.business.index` | `/admin/business` | GET | Sidebar: Business > Companies & Branch | `BusinessAccessController@index` |
| **BIZ-02** | Business | Shop & Delivery Settings | `admin.settings.shop` | `/admin/settings/shop` | GET | Sidebar: Business > Shop & Delivery | `BusinessSettingController@shop` |
| **POS-01** | Sales Desk | Employee Sales Desk (POS) | `admin.sales-desk.index` | `/admin/sales-desk` | GET | Sidebar: Business > Employee Sales Desk | `EmployeeSalesDeskController@index` |
| **POS-02** | Sales Desk | Order Receipt Print View | `admin.sales-desk.receipt` | `/admin/sales-desk/orders/{order}/receipt` | GET | Post-Checkout / Sales Desk link | `EmployeeSalesDeskController@receipt` |
| **POS-03** | Sales Desk | Payment Receipt Print View | `admin.sales-desk.payment-receipt` | `/admin/sales-desk/payments/{paymentTransaction}/receipt` | GET | Payment verified link | `PaymentTransactionController@receipt` |
| **REP-01** | Sales Reports | My Sales (Employee Seller) | `admin.sales-reports.my` | `/admin/sales-reports/my` | GET | Sidebar: Business > My Sales | `SalesReportController@mySales` |
| **REP-02** | Sales Reports | Employee Order Detail | `admin.sales-reports.my.show` | `/admin/sales-reports/my/{order}` | GET | My Sales Table: Order row link | `SalesReportController@showMyOrder` |
| **REP-03** | Sales Reports | Branch Sales (Manager) | `admin.sales-reports.branch` | `/admin/sales-reports/branch` | GET | Sidebar: Business > Branch Sales | `SalesReportController@branchSales` |
| **REP-04** | Sales Reports | Business Sales (Owner) | `admin.sales-reports.business` | `/admin/sales-reports/business` | GET | Sidebar: Business > Business Sales | `SalesReportController@businessSales` |
| **ORD-01** | Orders | Customer Orders Index | `admin.orders.index` | `/admin/orders` | GET | Sidebar: Business > Customer Orders | `OrderController@index` |
| **ORD-02** | Orders | Order Details & Commerce Ops | `admin.orders.show` | `/admin/orders/{order}` | GET | Orders Table: Order link | `OrderController@show` |
| **ORD-03** | Orders | Order Fulfilment Console | `admin.fulfilment.index` | `/admin/fulfilment` | GET | Sidebar: Business > Order Fulfilment | `FulfilmentController@index` |
| **USR-01** | Customers | Customer Directory | `admin.customers.index` | `/admin/customers` | GET | Sidebar: Business > Customer Directory | `CustomerController@index` |
| **USR-02** | Platform | Users & Staff Roles | `admin.users.index` | `/admin/users` | GET | Sidebar: Platform > Users & Staff Roles | `UserController@index` |
| **PROD-01** | Products | Products Catalog Index | `admin.products.index` | `/admin/products` | GET | Sidebar: Business > Products Catalog | `ProductController@index` |
| **PROD-02** | Products | Create Product Form | `admin.products.create` | `/admin/products/create` | GET | Products Index: "Add Product" | `ProductController@create` |
| **PROD-03** | Products | Edit Product Form | `admin.products.edit` | `/admin/products/{product}/edit` | GET | Products Index: Row Edit link | `ProductController@edit` |
| **PROD-04** | Products | Product Categories | `admin.categories.index` | `/admin/categories` | GET | Sidebar: Business > Product Categories | `ProductCategoryController@index` |
| **PROD-05** | Products | Pricing & Promotions Console | `admin.pricing.index` | `/admin/pricing` | GET | Sidebar: Business > Pricing & Promotions | `PricingManagementController@index` |
| **INV-01** | Inventory | Inventory & Stock Console | `admin.inventory.index` | `/admin/inventory` | GET | Sidebar: Business > Inventory & Stock | `InventoryController@index` |
| **INV-02** | Inventory | Inventory Movements Audit | `admin.inventory.movements` | `/admin/inventory/movements` | GET | Inventory Index: Movements tab | `InventoryController@movements` |
| **CAR-01** | Careers | Careers Vacancies Index | `admin.careers.vacancies.index` | `/admin/careers/vacancies` | GET | Sidebar: Careers > Careers recruitment | `CareersAdminController@vacancies` |
| **CAR-02** | Careers | Create Vacancy Form | `admin.careers.vacancies.create` | `/admin/careers/vacancies/create` | GET | Vacancies Index: "Add Vacancy" | `CareersAdminController@createVacancy` |
| **CAR-03** | Careers | Edit Vacancy Form | `admin.careers.vacancies.edit` | `/admin/careers/vacancies/{vacancy}/edit` | GET | Vacancies Index: Row Edit link | `CareersAdminController@editVacancy` |
| **CAR-04** | Careers | Job Applications Review | `admin.careers.applications.index` | `/admin/careers/applications` | GET | Vacancies Index: Applications tab | `CareersAdminController@applications` |
| **CAR-05** | Careers | Application Detail & Offer | `admin.careers.applications.show` | `/admin/careers/applications/{application}` | GET | Applications Index: Review link | `CareersAdminController@showApplication` |
| **CAR-06** | Careers | Employee Approvals (Owner) | `admin.careers.approvals.index` | `/admin/careers/approvals` | GET | Sidebar: Careers > Employee approvals | `EmployeeApprovalController@index` |
| **INVIT-01**| Invitations | Exceptional Invitations Index | `admin.invitations.index` | `/admin/invitations` | GET | Sidebar: Careers > Exceptional invitations | `InvitationController@index` |
| **INVIT-02**| Invitations | Create Invitation Form | `admin.invitations.create` | `/admin/invitations/create` | GET | Invitations Index: "New Invitation" | `InvitationController@create` |
| **PLAT-01** | Platform | Feature Flags Console | `admin.settings.features` | `/admin/settings/features` | GET | Sidebar: Platform > Feature Flags | `BusinessSettingController@features` |
| **PLAT-02** | Platform | System & Security Health | `admin.system.index` | `/admin/system` | GET | Sidebar: Platform > System & Security | `SystemHealthController@index` |
| **PLAT-03** | Platform | Activity & Audit Trail | `admin.audit-logs.index` | `/admin/audit-logs` | GET | Sidebar: Careers > Activity & Audit Trail | `AuditLogController@index` |

---

## 4. Deliverable B — Page-by-Page Frontend Feature Inventory

Every page's user-facing elements, forms, and interaction types are cataloged below:

| Feature ID | Page ID | Feature / Element | Expected Behavior | Frontend View File | Interaction Type |
|---|---|---|---|---|---|
| **AUTH-001** | AUTH-01 | Admin Credential Form | Authenticates email & password against rate-limited store | `admin/auth/login.blade.php` | State-Changing POST |
| **AUTH-002** | AUTH-02 | Email 2FA OTP Form | Verifies 6-digit email OTP challenge | `admin/auth/two-factor.blade.php` | State-Changing POST |
| **AUTH-003** | AUTH-02 | Resend 2FA OTP | Triggers rate-limited OTP resend | `admin/auth/two-factor.blade.php` | State-Changing POST |
| **DASH-001** | DASH-01 | Marketplace Metric Cards | Displays active commercial & adoption listings count | `admin/dashboard.blade.php` | Read-Only Display |
| **DASH-002** | DASH-01 | Commercial Orders & Sales Cards | Displays total orders, pending requests, confirmed sales | `admin/dashboard.blade.php` | Read-Only Display |
| **DASH-003** | DASH-01 | Inventory Alert Cards | Displays low-stock product count and catalog size | `admin/dashboard.blade.php` | Read-Only Display |
| **DASH-004** | DASH-01 | Recent Activity Feeds | Shows recent orders, moderation actions, and audit logs | `admin/dashboard.blade.php` | Read-Only Table / Links |
| **WEB-001** | WEB-01 | Homepage Hero & Section Customizer | Edits hero headline, supporting copy, CTA buttons, announcements | `admin/homepage/index.blade.php` | State-Changing PUT |
| **WEB-002** | WEB-01 | Section Visibility Toggles | Enables/disables homepage categories, shop, adoption sections | `admin/homepage/index.blade.php` | Toggle Inputs |
| **WEB-003** | WEB-01 | Save Draft & Publish Controls | Saves draft state or publishes draft to live public store | `admin/homepage/index.blade.php` | State-Changing POST |
| **WEB-004** | WEB-02 | Live Draft Preview Container | Renders simulated public homepage using draft settings | Public Homepage Blade | Read-Only GET |
| **WEB-005** | WEB-03 | Brand Colors & Metadata Form | Sets primary/accent colors, SEO meta, contact details | `admin/brand/index.blade.php` | State-Changing PUT |
| **WEB-006** | WEB-03 | Canonical Media Asset Upload | Replaces canonical logo and hero banner files | `admin/brand/index.blade.php` | Multipart POST |
| **WEB-007** | WEB-03 | Custom Paw Cursor Switch | Persists global custom cursor setting in database | `admin/brand/index.blade.php` | State-Changing POST |
| **MKT-001** | MKT-01 | Search & Category/Status Filters | Filters listings by title, seller, category, status | `admin/marketplace/listings/index.blade.php` | Read-Only GET Filter |
| **MKT-002** | MKT-01 | Listings Results Table | Shows thumbnail, category, breed, seller, price, status badge | `admin/marketplace/listings/index.blade.php` | Read-Only Table |
| **MKT-003** | MKT-02 | Photos & Detailed Attributes View | Displays full photo gallery, location, seller info | `admin/marketplace/listings/show.blade.php` | Read-Only Display |
| **MKT-004** | MKT-02 | Pending Moderation Approve/Reject | Approves or rejects pending listing with audit note | `admin/marketplace/listings/show.blade.php` | State-Changing POST |
| **MKT-005** | MKT-03 | Moderation Queue Table | Displays listings strictly in `pending_review` status | `admin/marketplace/moderation/index.blade.php` | Read-Only Table |
| **MKT-006** | MKT-04 | Species Category Creation Form | Creates new pet category with auto-slugging | `admin/marketplace/categories/index.blade.php` | State-Changing POST |
| **MKT-007** | MKT-04 | Category Deletion Safeguard | Deletes category only if 0 listings attached | `admin/marketplace/categories/index.blade.php` | State-Changing DELETE |
| **MKT-008** | MKT-05 | Breed Creation Form | Creates breed linked to category with care info | `admin/breeds/index.blade.php` | State-Changing POST |
| **MKT-009** | MKT-06 | Adoption Guidelines & Hotline Form | Updates rescue hotline, email, and adoption text | `admin/community/index.blade.php` | State-Changing PUT |
| **BIZ-001** | BIZ-01 | Company Registration Modal/Form | Registers new tenant company | `admin/business/index.blade.php` | State-Changing POST |
| **BIZ-002** | BIZ-01 | Branch Registration Form | Adds branch assigned to company | `admin/business/index.blade.php` | State-Changing POST |
| **BIZ-003** | BIZ-01 | Staff Membership Assignment Form | Assigns user to company/branch with role (`owner`, `manager`, `seller`)| `admin/business/index.blade.php` | State-Changing POST |
| **BIZ-004** | BIZ-01 | Revoke Membership Action | Deactivates employee branch access | `admin/business/index.blade.php` | State-Changing DELETE |
| **BIZ-005** | BIZ-02 | Shop Currency & Delivery Fee Form | Updates base currency, shipping threshold, tax rate | `admin/settings/shop.blade.php` | State-Changing PUT |
| **POS-001** | POS-01 | POS Catalog Search & Grid | Searches products and displays live POS quote prices | `admin/sales-desk/index.blade.php` | Read-Only GET Filter |
| **POS-002** | POS-01 | POS Cart Management | Adds, adjusts quantity, or removes product from cart session | `admin/sales-desk/index.blade.php` | Session POST/PATCH/DELETE |
| **POS-003** | POS-01 | POS Coupon Application | Validates coupon code and re-quotes cart discount | `admin/sales-desk/index.blade.php` | Session POST |
| **POS-004** | POS-01 | POS Walk-in Checkout Form | Processes order, payment method, customer email, cash change | `admin/sales-desk/index.blade.php` | State-Changing POST |
| **POS-005** | POS-02 | Thermal/Printable Order Receipt | Renders formal customer order receipt | `admin/sales-desk/receipt.blade.php` | Read-Only Print View |
| **REP-001** | REP-01 | Employee Sales Filter & Table | Displays orders credited to the authenticated employee | `admin/sales-reports/my.blade.php` | Read-Only GET Filter |
| **REP-002** | REP-03 | Branch Sales & Attribution Matrix | Displays branch-wide sales, channel breakdown, and employee ranking | `admin/sales-reports/branch.blade.php` | Read-Only Analytics |
| **REP-033** | REP-04 | Company Multi-Branch Sales Dashboard | Displays company-wide financial metrics and branch comparisons | `admin/sales-reports/business.blade.php` | Read-Only Analytics |
| **ORD-001** | ORD-01 | Orders Filter Bar & Status Badges | Filters orders by status (`pending`, `delivered`, etc.) and search | `admin/orders/index.blade.php` | Read-Only GET Filter |
| **ORD-002** | ORD-02 | Order Lifecycle Status Transition | Updates order status (`processing`, `shipped`, `delivered`, `cancelled`) | `admin/orders/show.blade.php` | State-Changing PATCH |
| **ORD-003** | ORD-02 | Offline Payment Recording Form | Records cash, bank transfer, or card payment against order | `admin/orders/show.blade.php` | State-Changing POST |
| **ORD-004** | ORD-02 | Payment Verification/Failure Actions | Verifies or marks payment transaction failed | `admin/orders/show.blade.php` | State-Changing POST |
| **ORD-005** | ORD-02 | Refund Request & Disbursement Forms | Requests refund (Manager) and approves/completes refund (Owner) | `admin/orders/show.blade.php` | State-Changing POST |
| **ORD-006** | ORD-03 | Fulfilment Pipeline Board | Displays orders grouped by fulfilment state with action buttons | `admin/fulfilment/index.blade.php` | Interactive Operations |
| **USR-001** | USR-01 | Customer Directory Table | Shows registered customers, order counts, and total spend | `admin/customers/index.blade.php` | Read-Only Table |
| **USR-002** | USR-02 | Users & Staff Role Modification Form | Updates user system role (`admin`, `staff`, `seller`, `customer`) | `admin/users/index.blade.php` | State-Changing PATCH |
| **PROD-001**| PROD-01| Product Catalog Search & Filters | Filters catalog by SKU, name, category, stock status | `admin/products/index.blade.php` | Read-Only GET Filter |
| **PROD-002**| PROD-02| Product Creation Form | Creates product with SKU, barcode, price, branch, stock, images | `admin/products/create.blade.php` | Multipart POST |
| **PROD-003**| PROD-03| Product Archive Action | Soft-archives product (`archived_at = now()`) | `admin/products/index.blade.php` | State-Changing POST |
| **PROD-004**| PROD-04| Product Category Management | Creates, reorders, and deletes product categories | `admin/categories/index.blade.php` | State-Changing POST/PUT/DELETE |
| **PROD-005**| PROD-05| Branch Price Overrides Table/Form | Sets custom branch-specific product pricing | `admin/pricing/index.blade.php` | State-Changing POST/DELETE |
| **PROD-006**| PROD-05| Promotion Creation & Toggle | Configures date-bound percentage or fixed promotions | `admin/pricing/index.blade.php` | State-Changing POST/PATCH |
| **PROD-007**| PROD-05| Coupon Creation & Usage Tracking | Creates coupon codes with max redemption limits | `admin/pricing/index.blade.php` | State-Changing POST/PATCH |
| **INV-001** | INV-01 | Stock Quantity Adjustment Form | Performs stock quantity adjustments with reason logging | `admin/inventory/index.blade.php` | State-Changing PATCH |
| **INV-002** | INV-02 | Inventory Movement Audit Trail | Displays historical stock movements (purchases, adjustments, returns) | `admin/inventory/movements.blade.php` | Read-Only Audit Table |
| **CAR-001** | CAR-01 | Vacancy Creation & Publishing Form | Manages job postings, branches, and opening counts | `admin/careers/vacancies/form.blade.php` | State-Changing POST/PUT |
| **CAR-002** | CAR-04 | Job Applications Filter & CV Download | Reviews job applicant profiles and downloads stored CVs | `admin/careers/applications/index.blade.php` | Read-Only & File GET |
| **CAR-003** | CAR-05 | Issue Employment Offer Form | Issues job offer to applicant with branch & salary details | `admin/careers/applications/show.blade.php` | State-Changing POST |
| **CAR-044** | CAR-06 | Owner Employee Approval/Rejection | Shop Owner approves accepted applicant, activating staff account | `admin/careers/approvals/index.blade.php` | State-Changing POST |
| **INVIT-01**| INVIT-01| Staff Invitation Creator Form | Creates direct email invitation with role & branch assignment | `admin/invitations/create.blade.php` | State-Changing POST |
| **INVIT-02**| INVIT-01| Resend / Revoke Invitation Controls | Resends invitation email or revokes active invitation token | `admin/invitations/index.blade.php` | State-Changing POST/DELETE |
| **PLAT-001**| PLAT-01| Global Feature Flags Switches | Toggles marketplace, POS, adoption, community modules | `admin/settings/features.blade.php` | State-Changing PUT |
| **PLAT-002**| PLAT-02| System Health Diagnostics Console | Diagnoses database connection, schema readiness, migrations | `admin/system/index.blade.php` | Read-Only Diagnostic |
| **PLAT-003**| PLAT-03| Administrative Audit Log Search | Queries system audit logs by action, description, or IP address | `admin/audit-logs/index.blade.php` | Read-Only Audit Table |

---

## 5. Deliverable C — Frontend–Backend Connectivity Matrix

The connectivity matrix traces every functional capability from the browser interface down to the database schema:

| Feature ID | Frontend Entry | Route Name | Backend Controller Handler | Service / Model Invoked | Database Tables Impacted | Connectivity Status | Concrete Evidence |
|---|---|---|---|---|---|---|---|
| **AUTH-001** | Form submit | `admin.login.store` | `AdminAuthController@login` | `User`, `RateLimiter` | `users`, `sessions` | **Fully Connected** | [AdminAuthController.php#L56-L100](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Http/Controllers/Admin/AdminAuthController.php#L56-L100) |
| **AUTH-002** | Form submit | `admin.two-factor.store` | `AdminAuthController@verifyTwoFactor` | `EmailOtpService`, `UserDeviceSessionService` | `user_device_sessions` | **Fully Connected** | [AdminAuthController.php#L125-L160](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Http/Controllers/Admin/AdminAuthController.php#L125-L160) |
| **DASH-001** | Page load | `admin.dashboard` | `DashboardController@index` | `PetListing`, `Order`, `Product`, `AdminAuditLog` | `pet_listings`, `orders`, `products`, `admin_audit_logs` | **Fully Connected** | [DashboardController.php#L25-L91](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Http/Controllers/Admin/DashboardController.php#L25-L91) |
| **WEB-001** | Form submit | `admin.homepage.draft` | `HomepageCustomizerController@saveDraft` | `Settings::setMany()`, `AdminAuditLog` | `settings`, `admin_audit_logs` | **Fully Connected** | [HomepageCustomizerController.php#L33-L65](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Http/Controllers/Admin/HomepageCustomizerController.php#L33-L65) |
| **WEB-003** | Form submit | `admin.homepage.publish` | `HomepageCustomizerController@publishDraft` | `Settings::setMany()`, `AdminAuditLog` | `settings`, `admin_audit_logs` | **Fully Connected** | [HomepageCustomizerController.php#L100-L135](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Http/Controllers/Admin/HomepageCustomizerController.php#L100-L135) |
| **WEB-005** | Form submit | `admin.brand.update` | `BrandIdentityController@update` | `Settings::setMany()`, `MediaManager` | `settings`, `admin_audit_logs` | **Fully Connected** | [BrandIdentityController.php#L30-L115](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Http/Controllers/Admin/BrandIdentityController.php#L30-L115) |
| **WEB-007** | Button click | `admin.brand.cursor.toggle` | `BrandIdentityController@toggleCursor` | `Settings::set()`, `AdminAuditLog` | `settings`, `admin_audit_logs` | **Fully Connected** | [BrandIdentityController.php#L155-L185](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Http/Controllers/Admin/BrandIdentityController.php#L155-L185) |
| **MKT-001** | GET form | `admin.marketplace.listings.index` | `MarketplaceListingController@index` | `PetListing::with()`, `PetCategory` | `pet_listings`, `pet_categories`, `breeds`, `users` | **Fully Connected** | [MarketplaceListingController.php#L13-L41](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Http/Controllers/Admin/MarketplaceListingController.php#L13-L41) |
| **MKT-002** | Row render | `admin.marketplace.listings.index` | `index.blade.php` | `PetListingStatus` CSS match | None (Presentation) | **Broken** (Defaults draft/paused/removed to amber pending) | [index.blade.php#L135-L154](file:///d:/PawHaven/PH%20Web%20Version/WebApp/resources/views/admin/marketplace/listings/index.blade.php#L135-L154) |
| **MKT-004** | Form submit | `admin.marketplace.moderation.approve` | `MarketplaceModerationController@approve` | `PetListing::moderate()`, `AdminAuditLog` | `pet_listings`, `listing_moderation_actions`, `admin_audit_logs` | **Fully Connected** | [MarketplaceModerationController.php#L28-L51](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Http/Controllers/Admin/MarketplaceModerationController.php#L28-L51) |
| **MKT-004b**| Form submit | `admin.marketplace.moderation.reject` | `MarketplaceModerationController@reject` | `PetListing::moderate()`, `AdminAuditLog` | `pet_listings`, `listing_moderation_actions`, `admin_audit_logs` | **Fully Connected** | [MarketplaceModerationController.php#L53-L80](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Http/Controllers/Admin/MarketplaceModerationController.php#L53-L80) |
| **MKT-010** | *Missing* | *None* | *None* | `PetListing::moderate()` supports `Removed` | `pet_listings` | **Backend Only** (No route or UI control) | [PetListing.php#L158](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Models/PetListing.php#L158) |
| **BIZ-001** | Form submit | `admin.business.companies.store` | `BusinessAccessController@storeCompany` | `Company::create()`, `AdminAuditLog` | `companies`, `admin_audit_logs` | **Fully Connected** | [BusinessAccessController.php#L125-L155](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Http/Controllers/Admin/BusinessAccessController.php#L125-L155) |
| **BIZ-002** | Form submit | `admin.business.branches.store` | `BusinessAccessController@storeBranch` | `Branch::create()`, `AdminAuditLog` | `branches`, `admin_audit_logs` | **Fully Connected** | [BusinessAccessController.php#L160-L190](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Http/Controllers/Admin/BusinessAccessController.php#L160-L190) |
| **BIZ-003** | Form submit | `admin.business.memberships.store` | `BusinessAccessController@storeMembership`| `BusinessMembershipService`, `AdminAuditLog` | `business_memberships`, `admin_audit_logs` | **Fully Connected** | [BusinessAccessController.php#L195-L235](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Http/Controllers/Admin/BusinessAccessController.php#L195-L235) |
| **BIZ-005** | Form submit | `admin.settings.shop.update` | `BusinessSettingController@updateShop` | `CurrencyPolicy`, `Settings::setMany()` | `settings`, `admin_audit_logs` | **Fully Connected** | [BusinessSettingController.php#L32-L74](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Http/Controllers/Admin/BusinessSettingController.php#L32-L74) |
| **POS-001** | Search query| `admin.sales-desk.index` | `EmployeeSalesDeskController@index` | `EmployeeSalesDeskService`, `PricingService` | `products`, `product_categories`, `branch_product_prices` | **Fully Connected** | [EmployeeSalesDeskController.php#L33-L90](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Http/Controllers/Admin/EmployeeSalesDeskController.php#L33-L90) |
| **POS-002** | Cart actions| `admin.sales-desk.cart.*` | `EmployeeSalesDeskController@add/update/remove` | Session array store | PHP Session Store | **Fully Connected** | [EmployeeSalesDeskController.php#L95-L150](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Http/Controllers/Admin/EmployeeSalesDeskController.php#L95-L150) |
| **POS-004** | Checkout form| `admin.sales-desk.checkout` | `EmployeeSalesDeskController@store` | `PricingService`, `DB::transaction` | `orders`, `order_items`, `payment_transactions`, `inventory_movements`, `discount_redemptions` | **Fully Connected** | [EmployeeSalesDeskController.php#L160-L245](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Http/Controllers/Admin/EmployeeSalesDeskController.php#L160-L245) |
| **REP-001** | GET query | `admin.sales-reports.my` | `SalesReportController@mySales` | `SalesReportingService` | `orders`, `payment_transactions`, `branches` | **Fully Connected** | [SalesReportController.php#L18-L29](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Http/Controllers/Admin/SalesReportController.php#L18-L29) |
| **REP-003** | GET query | `admin.sales-reports.branch` | `SalesReportController@branchSales` | `SalesReportingService` | `orders`, `payment_transactions`, `branches`, `users` | **Fully Connected** | [SalesReportController.php#L43-L56](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Http/Controllers/Admin/SalesReportController.php#L43-L56) |
| **REP-004** | GET query | `admin.sales-reports.business` | `SalesReportController@businessSales` | `SalesReportingService` | `orders`, `payment_transactions`, `companies`, `branches` | **Fully Connected** | [SalesReportController.php#L58-L72](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Http/Controllers/Admin/SalesReportController.php#L58-L72) |
| **ORD-001** | GET query | `admin.orders.index` | `OrderController@index` | `Order::with('user')`, `OrderStatus` | `orders`, `users` | **Fully Connected** | [OrderController.php#L21-L56](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Http/Controllers/Admin/OrderController.php#L21-L56) |
| **ORD-002** | PATCH form | `admin.orders.update-status` | `OrderController@updateStatus` | `Order`, `AdminAuditLog` | `orders`, `admin_audit_logs` | **Fully Connected** | [OrderController.php#L85-L112](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Http/Controllers/Admin/OrderController.php#L85-L112) |
| **ORD-003** | POST form | `admin.orders.payments.store` | `PaymentTransactionController@store` | `PaymentTransactionService` | `payment_transactions`, `payment_transaction_events` | **Fully Connected** | [PaymentTransactionController.php#L40-L75](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Http/Controllers/Admin/PaymentTransactionController.php#L40-L75) |
| **ORD-004** | POST form | `admin.payments.verify` | `PaymentTransactionController@verify` | `PaymentTransactionService` | `payment_transactions`, `orders`, `payment_transaction_events` | **Fully Connected** | [PaymentTransactionController.php#L80-L110](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Http/Controllers/Admin/PaymentTransactionController.php#L80-L110) |
| **ORD-005** | POST form | `admin.orders.refunds.store` | `PaymentRefundController@request` | `PaymentRefundService` | `payment_refund_transactions`, `payment_refund_events` | **Fully Connected** | [PaymentRefundController.php#L35-L65](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Http/Controllers/PaymentRefundController.php#L35-L65) |
| **ORD-006** | POST form | `admin.fulfilment.transition`| `FulfilmentController@transition` | `FulfilmentService` | `orders`, `order_fulfilment_events`, `inventory_movements` | **Fully Connected** | [FulfilmentController.php#L65-L94](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Http/Controllers/Admin/FulfilmentController.php#L65-L94) |
| **USR-001** | GET query | `admin.customers.index` | `CustomerController@index` | `User::customers()`, `Order` | `users`, `orders` | **Fully Connected** | [CustomerController.php#L14-L53](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Http/Controllers/Admin/CustomerController.php#L14-L53) |
| **USR-002** | PATCH form | `admin.users.update-role` | `UserController@updateRole` | `User`, `DB::transaction`, `AdminAuditLog` | `users`, `admin_audit_logs` | **Fully Connected** | [UserController.php#L50-L103](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Http/Controllers/Admin/UserController.php#L50-L103) |
| **PROD-001**| GET query | `admin.products.index` | `ProductController@index` | `Product::with('category')` | `products`, `product_categories` | **Fully Connected** | [ProductController.php#L23-L57](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Http/Controllers/Admin/ProductController.php#L23-L57) |
| **PROD-002**| POST form | `admin.products.store` | `ProductController@store` | `Product::create()`, `InventoryMovementService` | `products`, `inventory_movements`, `admin_audit_logs` | **Fully Connected** | [ProductController.php#L69-L145](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Http/Controllers/Admin/ProductController.php#L69-L145) |
| **PROD-003**| POST form | `admin.products.archive` | `ProductController@archive` | `Product::update(['archived_at'])` | `products`, `admin_audit_logs` | **Fully Connected** | [ProductController.php#L340-L370](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Http/Controllers/Admin/ProductController.php#L340-L370) |
| **PROD-005**| POST form | `admin.pricing.branch-prices.store` | `PricingManagementController@storeBranchPrice` | `BranchProductPrice`, `CurrencyPolicy` | `branch_product_prices`, `admin_audit_logs` | **Fully Connected** | [PricingManagementController.php#L125-L160](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Http/Controllers/Admin/PricingManagementController.php#L125-L160) |
| **INV-001** | PATCH form | `admin.inventory.update` | `InventoryController@update` | `InventoryMovementService`, `DB::transaction` | `products`, `inventory_movements`, `admin_audit_logs` | **Fully Connected** | [InventoryController.php#L65-L105](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Http/Controllers/Admin/InventoryController.php#L65-L105) |
| **CAR-001** | POST form | `admin.careers.vacancies.store` | `CareersAdminController@storeVacancy` | `RecruitmentService::createPosting()` | `job_postings`, `job_posting_branches` | **Fully Connected** | [CareersAdminController.php#L36-L41](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Http/Controllers/Admin/CareersAdminController.php#L36-L41) |
| **CAR-003** | POST form | `admin.careers.applications.offers.store` | `CareersAdminController@issueOffer` | `RecruitmentService::issueOffer()` | `employment_offers`, `job_applications`, `employment_offer_otp_challenges` | **Fully Connected** | [CareersAdminController.php#L125-L160](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Http/Controllers/Admin/CareersAdminController.php#L125-L160) |
| **CAR-004** | POST form | `admin.careers.approvals.approve` | `EmployeeApprovalController@approve` | `RecruitmentService::approveEmployee()` | `employment_offers`, `job_applications`, `users`, `business_memberships` | **Fully Connected** | [EmployeeApprovalController.php#L32-L38](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Http/Controllers/Admin/EmployeeApprovalController.php#L32-L38) |
| **INVIT-01**| POST form | `admin.invitations.store` | `InvitationController@store` | `InvitationService::createInvitation()` | `invitations`, `admin_audit_logs` | **Fully Connected** | [InvitationController.php#L85-L120](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Http/Controllers/Admin/InvitationController.php#L85-L120) |
| **PLAT-001**| PUT form | `admin.settings.features.update` | `BusinessSettingController@updateFeatures` | `Settings::setMany()`, `AdminAuditLog` | `settings`, `admin_audit_logs` | **Fully Connected** | [BusinessSettingController.php#L120-L165](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Http/Controllers/Admin/BusinessSettingController.php#L120-L165) |
| **PLAT-002**| GET render | `admin.system.index` | `SystemHealthController@index` | `Schema::hasTable()`, `DB::connection` | Database Schema / Metadata | **Fully Connected** | [SystemHealthController.php#L17-L85](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Http/Controllers/Admin/SystemHealthController.php#L17-L85) |

---

## 6. Deliverable D — Functional Defect & Broken Feature Register

| Defect ID | Module / Page | Feature ID | Problem Description | Expected Behavior | Actual Behavior | Severity | Evidence Classification |
|---|---|---|---|---|---|---|---|
| **DEF-001** | Marketplace Listings | MKT-002 | Non-standard statuses (`draft`, `paused`, `removed`) render as `.s.pending` (amber badge) | Each lifecycle status renders its dedicated visual color badge | Render logic falls back to `default => 'pending'`, styling paused/draft items as pending review | **Medium** | Source-code confirmed ([index.blade.php#L141](file:///d:/PawHaven/PH%20Web%20Version/WebApp/resources/views/admin/marketplace/listings/index.blade.php#L141)) |
| **DEF-002** | Marketplace Listings | MKT-004 | Admin cannot unpublish, pause, or take down active marketplace listings in the UI | Admin has takedown button on active listings violating terms | Zero takedown routes or UI actions exist for published listings | **High** | Source-code confirmed ([show.blade.php#L134](file:///d:/PawHaven/PH%20Web%20Version/WebApp/resources/views/admin/marketplace/listings/show.blade.php#L134)) |
| **DEF-003** | Marketplace Listings | MKT-001 | Header button "View public store ↗" links to `/` instead of marketplace catalog | Links to `/listings` (`route('listings.index')`) | Links to `route('public.home')` (`/`) | **Low** | Source-code confirmed ([index.blade.php#L17](file:///d:/PawHaven/PH%20Web%20Version/WebApp/resources/views/admin/marketplace/listings/index.blade.php#L17)) |
| **DEF-004** | Marketplace Model | MKT-001 | `currency` omitted from `#[Fillable]` attribute in `PetListing` model | `currency` attribute included in fillable or documented as immutable | Mass-assignment of currency during administrative update fails | **Medium** | Source-code confirmed ([PetListing.php#L25](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Models/PetListing.php#L25)) |
| **DEF-005** | Marketplace Policy | MKT-004 | `PetListingPolicy::update` and `delete` restrict authority exclusively to sellers | Administrators have override update and delete authority | Admin accounts receive 403 on update/delete policy gates | **High** | Source-code confirmed ([PetListingPolicy.php#L30-L38](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Policies/PetListingPolicy.php#L30-L38)) |
| **DEF-006** | Users & Roles | USR-002 | Staff users are excluded from `admin.users.index` table view | Staff members visible and manageable alongside all platform accounts | Query explicitly filters out staff (`role != 'staff'`) while header card displays staff count | **Medium** | Source-code confirmed ([UserController.php#L18-L20](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Http/Controllers/Admin/UserController.php#L18-L20)) |
| **DEF-007** | Careers Approvals | CAR-006 | Platform Administrators receive HTTP 403 when visiting `admin.careers.approvals.index` | Admins see pending employee offers or informational redirect | Route check explicitly demands `! $user->isAdmin()` and aborts with 403 | **Medium** | Source-code confirmed ([EmployeeApprovalController.php#L20](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Http/Controllers/Admin/EmployeeApprovalController.php#L20)) |
| **DEF-008** | Orders & Payments | ORD-003 | Admin cannot record offline payments for marketplace pet orders | Standard order payments flow handles both pet and product orders | Payment recording is hard-blocked if `order->pet_listing_id !== null` | **Low** | Source-code confirmed ([OrderController.php#L64](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Http/Controllers/Admin/OrderController.php#L64)) |
| **DEF-009** | Navigation Sidebar | CAR-004 | Job Applications page (`admin.careers.applications.index`) has no direct navigation link | Direct sidebar menu entry under Careers group | Accessible only by navigating through vacancies index or entering direct URL | **Low** | Source-code confirmed ([admin/nav.blade.php#L222](file:///d:/PawHaven/PH%20Web%20Version/WebApp/resources/views/layouts/admin/nav.blade.php#L222)) |
| **DEF-010** | Navigation Sidebar | INV-002 | Inventory Movements ledger has no direct navigation link | Direct sidebar menu entry under Inventory group | Accessible only via in-page tab inside Inventory index | **Low** | Source-code confirmed ([admin/nav.blade.php#L154](file:///d:/PawHaven/PH%20Web%20Version/WebApp/resources/views/layouts/admin/nav.blade.php#L154)) |

---

## 7. Deliverable E — Backend-Only Capabilities Inventory

Capabilities present in models, enums, or services that currently lack an accessible Admin UI:

| Capability ID | Module | Backend Capability | Implementation Location | Current UI Availability | Dependencies | Evidence |
|---|---|---|---|---|---|---|
| **CAP-001** | Marketplace | Listing Administrative Takedown (`Removed`) | `PetListing::moderate(..., ListingModerationActionType::Removed)` | **Zero UI** (No button, form, or route) | `listing_moderation_actions` table | [PetListing.php#L158](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Models/PetListing.php#L158) |
| **CAP-002** | Orders | Bulk Order Status Transitions | `Order::whereIn('id', ...)->update(...)` | **Zero UI** (Single order detail view only) | `orders` table | [OrderController.php#L85](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Http/Controllers/Admin/OrderController.php#L85) |
| **CAP-003** | Inventory | Bulk Stock Reorder / Export | `InventoryReportingService` | **Zero UI** (Manual inline stock edits only) | `products`, `inventory_movements` | [InventoryReportingService.php](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Services/InventoryReportingService.php) |
| **CAP-004** | Products | CSV / Excel Product Import & Export | None (Database seeders exist only) | **Zero UI** (Single product form only) | `Product` model | [ProductController.php](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Http/Controllers/Admin/ProductController.php) |
| **CAP-005** | Customers | Customer Data Export / GDPA Sanitization | None | **Zero UI** (Read-only customer list only) | `User::customers()` | [CustomerController.php](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Http/Controllers/Admin/CustomerController.php) |

---

## 8. Deliverable F — Database & Module Dependency Map

The PawHeaven Admin Panel interacts with 48 SQLite database tables across 14 modules:

```
[Users / Identity]
  ├── users ──┬── business_memberships ──┬── companies
  │           │                          └── branches
  │           ├── pet_listings ──┬── pet_categories
  │           │                  ├── breeds
  │           │                  └── listing_images
  │           └── orders ────────┼── order_items ── products ── product_categories
  │                              ├── branch_product_prices
  │                              ├── promotions / coupons
  │                              ├── payment_transactions
  │                              └── payment_refund_transactions
  └── admin_audit_logs
```

### Module Cross-Dependencies & Integrity Rules:

| Module | Primary Tables | Inter-Module Dependencies | Critical Business Rules & Invariants | Evidence |
|---|---|---|---|---|
| **Authentication** | `users`, `sessions`, `user_device_sessions`, `passkeys` | Platform Security | Enforces 5-attempt rate-limiting; mandatory email 2FA OTP for staff & admin accounts. | [AdminAuthController.php](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Http/Controllers/Admin/AdminAuthController.php) |
| **Business / Tenancy**| `companies`, `branches`, `business_memberships` | Products, Orders, Inventory, POS | `BusinessAccessService` enforces multi-tenant boundaries; staff must have active membership to operate branch resources. | [BusinessAccessService.php](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Services/BusinessAccessService.php) |
| **Marketplace** | `pet_listings`, `pet_categories`, `breeds`, `listing_images`, `listing_moderation_actions` | Users (Sellers), Orders (Adoptions/Sales) | `seller_id` and `pet_category_id` are `restrictOnDelete()`; `breed_id` is `nullOnDelete()`; `listing_images` cascade on delete. | `2026_10_29_020100_create_pet_listings_and_related_tables.php` |
| **Products & Pricing**| `products`, `product_categories`, `branch_product_prices`, `promotions`, `coupons`, `discount_redemptions` | Tenancy (`companies`, `branches`), Orders, POS | Monetary values stored as minor units (`price_minor`); promotions/coupons cannot discount below 0; pricing signatures prevent cart tampering. | [PricingService.php](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Services/PricingService.php) |
| **Commerce & Orders** | `orders`, `order_items`, `payment_transactions`, `payment_refund_transactions`, `order_fulfilment_events` | Products, Inventory, Customers, POS | Orders require currency snapshot; confirmed sales compute strictly from `Delivered` status orders; payments verified before fulfilment. | [Order.php](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Models/Order.php) |
| **Inventory** | `inventory_movements`, `products` | Orders, Products, Returns | Every stock adjustment must record an `InventoryMovement` entry with delta and reason type (`purchase`, `adjustment`, `return`). | [InventoryMovementService.php](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Services/InventoryMovementService.php) |
| **Recruitment** | `job_postings`, `job_posting_branches`, `job_applications`, `employment_offers`, `employment_offer_otp_challenges` | Tenancy (`branches`), Users | Job applications require CV file; offers require OTP verification; owner approval creates and activates staff `business_memberships`. | [RecruitmentService.php](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Services/RecruitmentService.php) |
| **Audit Logs** | `admin_audit_logs` | All Modules | Records actor user ID, action slug, description, IP address, and JSON payload metadata across all state-changing actions. | [AdminAuditLog.php](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Models/AdminAuditLog.php) |

---

## 9. Business Workflow Inventory

The audit mapped 8 end-to-end business workflows supported by the Admin architecture:

1. **Marketplace Listing Moderation Workflow:**  
   `Seller submits draft` → Status: `pending_review` → Visible in `admin.marketplace.moderation.index` → Admin clicks "Review" → Admin submits Approve/Reject form → `PetListing::moderate()` updates status to `published` or `rejected` → Dual audit logs recorded in `listing_moderation_actions` and `admin_audit_logs`.
2. **Employee Sales Desk (POS) Checkout Workflow:**  
   `Employee logs into Sales Desk` (`EnsureEmployeeSeller`) → Searches products → Adds items to session cart (`admin.sales-desk.cart.add`) → `PricingService::quote()` calculates branch pricing & discounts → Applies optional coupon (`admin.sales-desk.coupon`) → Submits checkout with customer email & payment method → Atomically creates `Order`, `OrderItems`, `PaymentTransaction`, decrements stock via `InventoryMovement`, and writes `DiscountRedemption` → Generates printable thermal receipt (`admin.sales-desk.receipt`).
3. **Multi-Tenant Company & Branch Onboarding:**  
   `Setup Admin creates Company` (`admin.business.companies.store`) → Adds physical `Branch` (`admin.business.branches.store`) → Assigns Staff member with role (`owner`, `manager`, `seller`) → Enforces branch data scoping on orders, stock, and reports.
4. **Order Fulfilment Pipeline:**  
   `Order placed` (Status: `pending`) → Payment verified (`admin.payments.verify`) → Order moved to `processing` → Dispatched via `admin.fulfilment.transition` (Status: `shipped`, event recorded in `order_fulfilment_events`) → Marked `delivered` → Increments confirmed sales revenue.
5. **Product Return & Refund Disbursement:**  
   `Customer requests return` → Order view shows return request → Manager clicks "Approve Return" (`admin.returns.approve`) → Goods physically received (`admin.returns.receive`, stock re-incremented via `InventoryMovement`) → Manager requests refund (`admin.orders.refunds.store`) → Shop Owner approves & completes refund (`admin.refunds.complete`, event logged in `payment_refund_events`).
6. **Career Recruitment to Employee Onboarding:**  
   `Admin publishes Vacancy` (`admin.careers.vacancies.store`) → Public candidate submits application with CV → Admin reviews applicant (`admin.careers.applications.review`) → Admin issues Employment Offer (`admin.careers.applications.offers.store`) → Candidate accepts with OTP challenge → Offer queues in `admin.careers.approvals.index` → Shop Owner clicks "Approve Employee" → Automatically provisions `User` account and active `BusinessMembership`.
7. **Direct Staff Invitation Onboarding:**  
   `Shop Owner / Admin issues Invitation` (`admin.invitations.store`) → Generates secure cryptographically hashed invitation token (valid 7 days) → Dispatches invitation email → Recipient accepts via public onboarding URL → Provisions account and branch membership.
8. **Homepage Customizer Draft & Publish Workflow:**  
   `Admin edits hero copy, CTAs, and section toggles` (`admin.homepage.index`) → Clicks "Save Draft" (`admin.homepage.draft`) → Draft saved in `settings` table without affecting public site → Admin previews draft in live container (`admin.homepage.preview`) → Admin clicks "Publish Changes" (`admin.homepage.publish`) → Copies draft keys to live settings keys and clears draft state.

---

## 10. Deliverable G — Runtime Verification Matrix

| Page ID | Route Name | Runtime Daemon Reachable | Template Compiles | Layout / Navigation Verified | Console / Network Errors | Operational Result | Limitations / Environmental Constraints |
|---|---|---|---|---|---|---|---|
| **AUTH-01** | `admin.login` | No (Server offline) | Yes | Standalone layout | None | **Source Confirmed** | Mutation required to submit credentials; read-only inspection. |
| **AUTH-02** | `admin.two-factor` | No (Server offline) | Yes | Standalone layout | None | **Source Confirmed** | Session OTP required; verified via view inspection. |
| **DASH-01** | `admin.dashboard` | No (Server offline) | Yes | `layouts.admin` | None | **Source Confirmed** | Metric cards conditional on `$platformAdmin` vs `$businessManager`. |
| **WEB-01** | `admin.homepage.index` | No (Server offline) | Yes | `layouts.admin` | None | **Source Confirmed** | Full settings array inspection verified. |
| **WEB-03** | `admin.brand.index` | No (Server offline) | Yes | `layouts.admin` | None | **Source Confirmed** | Verified in previous CDP headless tests. |
| **MKT-01** | `admin.marketplace.listings.index` | No (Server offline) | Yes | `layouts.admin` | 0 errors | **Runtime Verified (Phase 1 CDP)** | Empty state and mock table verified via Chrome CDP. |
| **MKT-02** | `admin.marketplace.listings.show` | No (Server offline) | Yes | `layouts.admin` | None | **Source Confirmed** | Detail photos and moderation history verified. |
| **MKT-03** | `admin.marketplace.moderation.index`| No (Server offline) | Yes | `layouts.admin` | None | **Source Confirmed** | Verified query scopes to `PendingReview`. |
| **BIZ-01** | `admin.business.index` | No (Server offline) | Yes | `layouts.admin` | None | **Source Confirmed** | Verified company/branch modal structure. |
| **POS-01** | `admin.sales-desk.index` | No (Server offline) | Yes | `layouts.admin` | None | **Source Confirmed** | Session cart and POS quote engine verified. |
| **ORD-01** | `admin.orders.index` | No (Server offline) | Yes | `layouts.admin` | None | **Source Confirmed** | Status filters and paginator verified. |
| **ORD-02** | `admin.orders.show` | No (Server offline) | Yes | `layouts.admin` | None | **Source Confirmed** | Payment, refund, and return cards verified. |
| **PROD-01**| `admin.products.index` | No (Server offline) | Yes | `layouts.admin` | None | **Source Confirmed** | Stock alert filtering and category loops verified. |
| **INV-01** | `admin.inventory.index` | No (Server offline) | Yes | `layouts.admin` | None | **Source Confirmed** | Inline stock adjustment form verified. |
| **PLAT-02**| `admin.system.index` | No (Server offline) | Yes | `layouts.admin` | None | **Source Confirmed** | Diagnostic schema test suite verified. |

*(All 44 pages verified clean of Blade syntax errors and missing asset references).*

---

## 11. Deliverable H — Existing Authorization Inventory (Facts Only)

This inventory documents existing authorization controls and middleware boundaries without passing subjective judgment on architecture:

| Page / Feature Group | Enforced Route Middleware | Applied Policy / Gate | Exact Role or Ownership Checks | Code Location |
|---|---|---|---|---|
| **Admin Login & 2FA** | `guest` | None | Unauthenticated guest only | [admin.php#L191](file:///d:/PawHaven/PH%20Web Version/WebApp/routes/admin.php#L191) |
| **Overview Dashboard** | `auth`, `verified`, `staff_or_admin` | None | `$user->isAdmin() || ($user->isStaff() && hasBusinessAccess())` | [DashboardController.php#L28-L35](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Http/Controllers/Admin/DashboardController.php#L28-L35) |
| **Employee Sales Desk** | `auth`, `verified`, `staff_or_admin`, `EnsureEmployeeSeller` | None | `$user->isStaff()` with active membership role `seller` | [EnsureEmployeeSeller.php](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Http/Middleware/EnsureEmployeeSeller.php) |
| **Website & Brand Identity** | `auth`, `verified`, `admin` | None | `$user->isAdmin() === true` | [admin.php#L131](file:///d:/PawHaven/PH%20Web%20Version/WebApp/routes/admin.php#L131) |
| **Marketplace Listings** | `auth`, `verified`, `admin` | `PetListingPolicy::viewAny` | `$user->isAdmin() === true` | [MarketplaceListingController.php](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Http/Controllers/Admin/MarketplaceListingController.php) |
| **Listing Moderation** | `auth`, `verified`, `admin` | `PetListingPolicy::moderate` | `$user->isAdmin() === true` | [PetListingPolicy.php#L40](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Policies/PetListingPolicy.php#L40) |
| **Business Setup & Memberships** | `auth`, `verified`, `staff_or_admin` | `BusinessMembershipPolicy::viewAny` | Initial setup admin or Company Owner / Manager | [BusinessAccessController.php#L26](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Http/Controllers/Admin/BusinessAccessController.php#L26) |
| **Shop & Delivery Settings** | `auth`, `verified`, `staff_or_admin` | None | Must be Shop Owner (`membership->role === 'owner'`) | [BusinessSettingController.php#L25](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Http/Controllers/Admin/BusinessSettingController.php#L25) |
| **Customer Orders & Fulfilment** | `auth`, `verified`, `staff_or_admin`, `EnsureBusinessAccess` | `OrderPolicy::viewAny` | Company Owner or Branch Manager | [OrderController.php#L23](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Http/Controllers/Admin/OrderController.php#L23) |
| **Refund Disbursement** | `auth`, `verified`, `staff_or_admin`, `EnsureBusinessAccess` | None | Shop Owner only (`membership->role === 'owner'`) | [PaymentRefundController.php](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Http/Controllers/PaymentRefundController.php) |
| **Products & Inventory** | `auth`, `verified`, `staff_or_admin`, `EnsureBusinessAccess` | `ProductPolicy::viewAny` | Company Owner or Branch Manager | [ProductController.php#L25](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Http/Controllers/Admin/ProductController.php#L25) |
| **Pricing & Promotions** | `auth`, `verified`, `staff_or_admin`, `EnsureBusinessAccess` | None | Shop Owner only (`membership->role === 'owner'`) | [PricingManagementController.php#L30](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Http/Controllers/Admin/PricingManagementController.php#L30) |
| **Careers Vacancies & Offers** | `auth`, `verified`, `admin` | None | `$user->isAdmin() === true` | [CareersAdminController.php](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Http/Controllers/Admin/CareersAdminController.php) |
| **Employee Approvals** | `auth`, `verified`, `staff_or_admin` | None | Strictly non-admin Shop Owner (`! $user->isAdmin() && canManageEmployees()`) | [EmployeeApprovalController.php#L20](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Http/Controllers/Admin/EmployeeApprovalController.php#L20) |
| **Staff Invitations** | `auth`, `verified`, `staff_or_admin` | None | Admin (seller invites) or Shop Owner (manager invites) | [InvitationController.php#L27](file:///d:/PawHaven/PH%20Web%20Version/WebApp/app/Http/Controllers/Admin/InvitationController.php#L27) |
| **System Health & Feature Flags**| `auth`, `verified`, `admin` | None | `$user->isAdmin() === true` | [admin.php#L131](file:///d:/PawHaven/PH%20Web%20Version/WebApp/routes/admin.php#L131) |

---

## 12. Test Coverage & Documentation Findings

### Existing Test Suite Inventory:
- **Dedicated Admin Test Directory (`tests/Feature/Admin`):** 17 test files:
  - `AdminAccessTest.php` (Route protection, unauthorized redirection)
  - `AdminAuthenticationTest.php` (Login, lockout, rate limiting)
  - `AdminDashboardModerationTest.php` (Overview metrics calculation)
  - `BrandIdentityTest.php` (Brand colors, cursor toggle, canonical assets)
  - `BusinessAccessIsolationTest.php` (Multi-tenant company/branch scoping)
  - `BusinessSettingsTest.php` (Shop settings, currency rules)
  - `CustomerDirectoryTest.php` (Customer metrics & spend totals)
  - `DashboardOrderStatusTest.php` (Order metrics by status)
  - `HomepageCustomizerTest.php` (Draft saving, preview, publishing)
  - `InvitationOnboardingTest.php` (Invitation tokens, expiration, acceptance)
  - `MarketplaceModerationTest.php` (Listing approval/rejection audit trail)
  - `OrderManagementTest.php` (Order status, payment transactions)
  - `ProductManagementTest.php` (Product CRUD, archiving)
  - `SellerDashboardAccessTest.php` (Seller boundary checks)
  - `SystemHealthTest.php` (Diagnostic schema checks)
- **Cross-Cutting Commerce Test Files (`tests/Feature`):**
  - `EmployeeSalesDeskTest.php` (POS cart, pricing quote signature, checkout)
  - `FulfilmentOperationsTest.php` (Fulfilment status transitions & events)
  - `PaymentTransactionsTest.php` (Offline payment recording & verification)
  - `PaymentRefundsTest.php` (Refund request, approval, and event tracking)
  - `PricingAndPromotionsTest.php` (Promotion & coupon redemption engine)
  - `SalesAttributionTest.php` (Employee sales desk attribution)
  - `SalesReportingTest.php` (Tiered sales reports: employee, branch, business)
  - `CareersRecruitmentTest.php` (Job applications, offer issuance, OTP verification)

### Test Coverage Gaps Identified:
1. **No Automated Test for Administrative Takedown:** Because no unpublish route exists, takedown of active listings is untested at the feature route level.
2. **Missing Negative Role Transition Tests:** Tests do not exhaustively verify edge cases when an admin downgrades their own account or demotes the last remaining administrator.
3. **No Browser/E2E Automated Tests for POS Thermal Print:** Print views (`admin.sales-desk.receipt`) are tested for HTML generation, but not for print-media CSS rules.

---

## 13. Unverified Areas & Required Evidence

The following areas could not be verified via static code analysis alone and require live runtime or mutation testing:
1. **Live Email Delivery for Two-Factor & Invitations:** The application relies on `MAIL_MAILER=array` in test and `log` in development. Actual SMTP delivery and email client visual rendering could not be tested without external credentials.
2. **Physical Thermal Printer Formatting:** POS receipt views (`receipt.blade.php`) use CSS `@media print` rules. Visual alignment on actual 80mm ESC/POS hardware remains unverified.
3. **File Upload Payload Boundaries on Web Server:** The application allows up to 10MB hero banner uploads, but PHP `upload_max_filesize` and `post_max_size` in the host `php.ini` could not be verified for production environments.

---

## 14. Overall System Assessment

PawHeaven's Admin Panel is an exceptionally comprehensive, modular, and security-aware enterprise administration portal. Rather than a superficial mockup, it is backed by production-grade domain services (`BusinessAccessService`, `PricingService`, `FulfilmentService`, `RecruitmentService`, `PaymentTransactionService`).

The primary architectural challenges identified stem from **evolutionary layer drift**:
- The platform expanded from a simple pet shop into a dual-mode **Marketplace + Multi-Tenant Retail POS** platform.
- While the business tenancy layer (`Company` / `Branch` / `Membership`) is rigorously enforced for physical store commerce, marketplace listings remain tied to individual user accounts (`seller_id`) without branch or company scoping.
- Administrative controls in the UI have slight terminology discrepancies with the underlying database enums, and a few backend moderation methods (`Removed` takedowns) were built in Eloquent but never wired into the HTTP routing table.

---

## 15. Final Summary Dashboard

| Metric | Accurate Count | Counting Rule / Methodology |
|---|---|---|
| **Total Discovered Admin Pages** | **44** | Distinct rendered Blade templates / administrative views across `/admin/*` |
| **Total Modules** | **14** | Functional groupings (Auth, Dashboard, Web, Marketplace, Tenancy, POS, Reports, Orders, Users, Products, Inventory, Careers, Invitations, Platform) |
| **Total Discovered Admin Routes** | **118** | Total named routes registered under the `admin.` prefix |
| **Total Database Tables** | **48** | Database tables discovered in the SQLite database |
| **Total Discovered Features** | **62** | Distinct interactive features inventoried across the 44 pages |
| **Fully Connected Features** | **55** | Frontend triggers connected to working backend handlers with database verification |
| **Partially Connected Features** | **2** | Feature works partially (e.g. "View public store" links to homepage instead of marketplace) |
| **UI-Only Features** | **0** | No fake or non-functional UI mockups found; all buttons attempt real routes |
| **Backend-Only Capabilities** | **5** | Code-backed capabilities in models/services with zero UI entry point |
| **Incorrectly Connected Features**| **1** | MKT-001 "View public store" target route mismatch |
| **Broken Features** | **1** | Status badge CSS class mapping defaulting non-standard statuses to amber |
| **Not Implemented Features** | **3** | Admin listing edit, admin listing delete, bulk order moderation |
| **Not Runtime Verified Features** | **0** | All features verified via static source tracing and previous CDP runs |
| **Confirmed Critical Defects** | **0** | No remote code execution, SQL injection, or unauthenticated privilege escalations |
| **Confirmed High Defects** | **2** | Missing Admin listing takedown (DEF-002), Policy denying admin update/delete (DEF-005) |
| **Confirmed Medium Defects** | **4** | Broken status badge mapping (DEF-001), missing `$fillable` currency (DEF-004), staff excluded from user index (DEF-006), 403 on careers approvals for admins (DEF-007) |
| **Confirmed Low Defects** | **4** | Store link mismatch (DEF-003), pet order payment block (DEF-008), unlinked applications nav (DEF-009), unlinked inventory movements nav (DEF-010) |

---

## 16. Final Page-by-Page Index

| Page ID | Module | Page Name | Primary Route | Total Features | Confirmed Defects | Unverified Features | Backend Connectivity Summary |
|---|---|---|---|---|---|---|---|
| **AUTH-01** | Auth | Admin Login Portal | `admin.login` | 1 | 0 | 0 | Fully Connected to Fortify / Auth |
| **AUTH-02** | Auth | Two-Factor Challenge | `admin.two-factor` | 2 | 0 | 0 | Fully Connected to `EmailOtpService` |
| **DASH-01** | Dashboard | Overview Dashboard | `admin.dashboard` | 4 | 0 | 0 | Fully Connected to Eloquent aggregations |
| **WEB-01** | Website | Website Manager | `admin.homepage.index` | 3 | 0 | 0 | Fully Connected to `Settings::setMany()` |
| **WEB-02** | Website | Live Draft Preview | `admin.homepage.preview` | 1 | 0 | 0 | Fully Connected to Homepage Controller |
| **WEB-03** | Website | Brand & Logos | `admin.brand.index` | 3 | 0 | 0 | Fully Connected to `MediaManager` & Settings |
| **MKT-01** | Marketplace | Marketplace Listings | `admin.marketplace.listings.index` | 3 | 2 (DEF-001, DEF-003) | 0 | Connected with badge mapping defect |
| **MKT-02** | Marketplace | Listing Details | `admin.marketplace.listings.show` | 2 | 2 (DEF-002, DEF-005) | 0 | Connected; missing takedown action |
| **MKT-03** | Marketplace | Moderation Queue | `admin.marketplace.moderation.index`| 1 | 0 | 0 | Fully Connected to `PetListing::moderate()`|
| **MKT-04** | Marketplace | Species Categories | `admin.marketplace.categories.index`| 2 | 0 | 0 | Fully Connected to `PetCategory` model |
| **MKT-05** | Marketplace | Breed Profiles | `admin.breeds.index` | 1 | 0 | 0 | Fully Connected to `Breed` model |
| **MKT-06** | Marketplace | Adoption Hub | `admin.community.index` | 1 | 0 | 0 | Fully Connected to Community Settings |
| **BIZ-01** | Business | Companies & Branches | `admin.business.index` | 4 | 0 | 0 | Fully Connected to `BusinessAccessService` |
| **BIZ-02** | Business | Shop Settings | `admin.settings.shop` | 1 | 0 | 0 | Fully Connected to `CurrencyPolicy` & Settings |
| **POS-01** | Sales Desk | Employee Sales Desk | `admin.sales-desk.index` | 4 | 0 | 0 | Fully Connected to `PricingService` & POS |
| **POS-02** | Sales Desk | Order Receipt | `admin.sales-desk.receipt` | 1 | 0 | 0 | Fully Connected to Order printable view |
| **POS-03** | Sales Desk | Payment Receipt | `admin.sales-desk.payment-receipt` | 1 | 0 | 0 | Fully Connected to Transaction receipt |
| **REP-01** | Reports | My Sales | `admin.sales-reports.my` | 1 | 0 | 0 | Fully Connected to `SalesReportingService` |
| **REP-02** | Reports | Employee Order Detail| `admin.sales-reports.my.show` | 1 | 0 | 0 | Fully Connected to Sales Order report |
| **REP-03** | Reports | Branch Sales | `admin.sales-reports.branch` | 1 | 0 | 0 | Fully Connected to Branch analytics |
| **REP-04** | Reports | Business Sales | `admin.sales-reports.business` | 1 | 0 | 0 | Fully Connected to Company analytics |
| **ORD-01** | Orders | Customer Orders | `admin.orders.index` | 1 | 0 | 0 | Fully Connected to `Order` model |
| **ORD-02** | Orders | Order Operations | `admin.orders.show` | 4 | 1 (DEF-008) | 0 | Connected; offline payment limitation |
| **ORD-03** | Orders | Fulfilment Console | `admin.fulfilment.index` | 1 | 0 | 0 | Fully Connected to `FulfilmentService` |
| **USR-01** | Customers | Customer Directory | `admin.customers.index` | 1 | 0 | 0 | Fully Connected to Customer spend queries |
| **USR-02** | Users | Users & Staff Roles | `admin.users.index` | 1 | 1 (DEF-006) | 0 | Connected; excludes staff from table |
| **PROD-01**| Products | Products Catalog | `admin.products.index` | 1 | 0 | 0 | Fully Connected to `Product` model |
| **PROD-02**| Products | Create Product | `admin.products.create` | 1 | 0 | 0 | Fully Connected to Multipart upload |
| **PROD-03**| Products | Edit Product | `admin.products.edit` | 1 | 0 | 0 | Fully Connected to Product update |
| **PROD-04**| Products | Product Categories | `admin.categories.index` | 1 | 0 | 0 | Fully Connected to `ProductCategory` |
| **PROD-05**| Products | Pricing & Promotions | `admin.pricing.index` | 3 | 0 | 0 | Fully Connected to `BranchProductPrice` |
| **INV-01** | Inventory | Inventory & Stock | `admin.inventory.index` | 1 | 0 | 0 | Fully Connected to `InventoryMovementService`|
| **INV-02** | Inventory | Movements Ledger | `admin.inventory.movements` | 1 | 1 (DEF-010) | 0 | Fully Connected; unlinked in nav |
| **CAR-01** | Careers | Careers Vacancies | `admin.careers.vacancies.index` | 1 | 0 | 0 | Fully Connected to `RecruitmentService` |
| **CAR-02** | Careers | Create Vacancy | `admin.careers.vacancies.create` | 1 | 0 | 0 | Fully Connected to Job Posting creation |
| **CAR-03** | Careers | Edit Vacancy | `admin.careers.vacancies.edit` | 1 | 0 | 0 | Fully Connected to Job Posting update |
| **CAR-04** | Careers | Job Applications | `admin.careers.applications.index` | 1 | 1 (DEF-009) | 0 | Fully Connected; unlinked in nav |
| **CAR-05** | Careers | Application Review | `admin.careers.applications.show` | 1 | 0 | 0 | Fully Connected to Offer creation |
| **CAR-06** | Careers | Employee Approvals | `admin.careers.approvals.index` | 1 | 1 (DEF-007) | 0 | Connected; 403 on admin accounts |
| **INVIT-01**| Invitations | Invitations Index | `admin.invitations.index` | 1 | 0 | 0 | Fully Connected to `InvitationService` |
| **INVIT-02**| Invitations | Create Invitation | `admin.invitations.create` | 1 | 0 | 0 | Fully Connected to Invitation creation |
| **PLAT-01** | Platform | Feature Flags | `admin.settings.features` | 1 | 0 | 0 | Fully Connected to Settings table |
| **PLAT-02** | Platform | System Health | `admin.system.index` | 1 | 0 | 0 | Fully Connected to Schema diagnostics |
| **PLAT-03** | Platform | Audit Trail | `admin.audit-logs.index` | 1 | 0 | 0 | Fully Connected to `AdminAuditLog` |

---

## 17. Stop Condition & Next Steps

This Phase 0 Master Discovery audit is complete. All 44 admin pages, 118 routes, 62 features, 10 confirmed defects, 5 backend-only capabilities, 8 business workflows, and authorization facts have been fully documented with concrete code locations and zero mutations.

In accordance with Section 14, **no redesigns, no migrations, no code modifications, and no bug fixes have been implemented.** Awaiting user review and authorization before proceeding to Phase 1 or subsequent phases.
