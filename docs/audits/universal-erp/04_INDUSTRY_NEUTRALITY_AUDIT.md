# 04 — Industry Neutrality Audit

## 1. Coupling Scan Summary

A repository-wide pattern scan for pet-specific terminology (`pet`, `breed`, `adoption`, `rescue`, `rehoming`, `veterinary`, `PawHaven`, `PawHeaven`) shows that **pet-domain coupling is heavily concentrated in the storefront, marketplace, and adoption modules**, while the core retail/POS/inventory/organization engine is largely clean.

### Highest Pet-Coupled Files
| File | Match Count | Nature of Coupling |
|---|---|---|
| `resources/views/welcome.blade.php` | 124 | Public homepage copy, hero, breed directory, pet shop sections |
| `resources/views/dashboard.blade.php` | 100 | Customer dashboard copy, saved pets, adoption posts/inquiries |
| `routes/web.php` | 89 | `/listings/*`, `/my/adoptions/*`, adoption inquiry/case routes |
| `app/Http/Controllers/ListingBrowseController.php` | 75 | Pet listing & adoption browse/inquiry logic |
| `app/Services/InAppNotificationService.php` | 64 | Pet listing & adoption case notification templates |
| `app/Http/Controllers/Customer/AdoptionListingController.php` | 62 | Customer adoption/rehoming CRUD |
| `app/Http/Controllers/SellerListingController.php` | 56 | Marketplace seller pet listings |
| `app/Http/Controllers/Admin/AdoptionCaseController.php` | 52 | Coordinator-mediated adoption cases |
| `app/Models/AdoptionInquiry.php` | 44 | Adoption inquiry model |
| `resources/views/marketplace/show.blade.php` | 44 | Pet listing detail & inquiry UI |

---

## 2. Module-by-Module Neutrality Classification

### A. Industry-Neutral (Reusable as Universal ERP Core)
- **Company & Branch Engine:** `Company`, `Branch`, `BusinessMembership`, `CompanySetting`, `CompanyConfigService`.
- **Product & Pricing Engine:** `Product`, `ProductCategory`, `BranchProductPrice`, `Promotion`, `Coupon`, `DiscountRedemption`. Minor note: `products.ingredients` and `products.storage_instructions` are food/cosmetic/pet-consumable oriented; universalizing via a JSON `specifications` / `attributes` table will serve Electronics (warranty, specs), Fashion (size, color, fabric), Grocery (expiry, batch), and Cosmetics (ingredients, batch) cleanly.
- **Order, POS, Fulfilment & Returns:** `Order`, `OrderItem`, `OrderFulfilmentEvent`, `InventoryMovement`, `ProductReturn`, `ProductReturnEvent`. Note: `orders.pet_listing_id` and `orders.seller_id` are nullable marketplace hooks that can be isolated or kept optional.
- **Payments & Refunds:** `PaymentTransaction`, `PaymentRefundTransaction`, `PaymentMethod` (`cash`, `card`, `bkash`, `nagad`, `rocket`, `online_gateway`).
- **Authentication, Security & Settings:** All 18 React Inertia pages (`Auth/*`, `Settings/*`) use configurable brand settings (`brand.name`, `brand.tagline`, `MediaManager::logoUrl()`) with minimal pet-specific copy.
- **HR & Recruitment:** `JobPosting`, `JobApplication`, `EmploymentOffer` — completely industry-neutral.

### B. Pet-Specific Vertical (Must Be Optional / Modularized)
- `PetCategory`, `Breed`, `PetListing`, `ListingImage`, `ListingModerationAction`, `SavedPet`
- `AdoptionInquiry`, `AdoptionInquiryMessage`, `AdoptionCaseAssignment`, `AdoptionCaseNote`
- `welcome.blade.php` (pet hero, breed showcase, adoption community CTA)
- `dashboard.blade.php` (saved pets, rehoming posts)

---

## 3. Target Vertical Readiness Assessment

| Target Industry | What Already Works | What Must Be Added |
|---|---|---|
| **Pet Business** | Full catalog, POS, marketplace, adoption | Accounting/GL + Procurement |
| **Fashion & Clothing** | Categories, SKU, POS, returns, promotions | Size/Color **Product Variants** matrix |
| **Electronics** | SKU, tax (`tax_rate_bps`), `cost_price_minor` | **Serial / IMEI tracking**, warranty periods |
| **Grocery & Supermarkets** | POS, low-stock threshold, branch pricing | **Batch / Lot + Expiry dates**, multi-UOM (pack/kg/pcs), barcode/POS speed |
| **Cosmetics** | Ingredients/storage fields, brand, promotions | Batch/Expiry tracking, variant shades |
| **Wholesale & Retail** | Multi-branch, coupons, promotions | **Tiered/B2B pricing**, customer credit limits, AR invoices, Purchase Orders |

---

## 4. Decoupling Strategy

1. Introduce a **Business Vertical / Module Registry** in `company_settings` (e.g., `vertical.type`, `modules.pet_marketplace`, `modules.adoption_community`, `modules.pos`, `modules.accounting`, `modules.procurement`).
2. Extract hard-coded `"PawHaven"` strings in Blade/React fallbacks to `Settings::get('brand.name')` and vertical-aware terminology dictionaries.
3. Gate `routes/web.php` pet marketplace & adoption routes behind a module middleware (`EnsureModuleEnabled:pet_marketplace`) so non-pet buyers never see pet/adoption UI or routes.
