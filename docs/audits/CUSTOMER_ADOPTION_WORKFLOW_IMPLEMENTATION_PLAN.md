# Step 4 — Customer Adoption/Rehoming Architecture Gap Analysis & Implementation Plan

**Project Root:** `D:\PawHaven\PH Web Version\WebApp`  
**Audit Type:** Strictly Read-Only Architecture Audit & Implementation Blueprint  
**Baseline Reference:** [ADOPTION_COMMUNITY_FUNCTIONAL_AUDIT.md](file:///d:/PawHaven/PH%20Web%20Version/WebApp/docs/audits/ADOPTION_COMMUNITY_FUNCTIONAL_AUDIT.md)  

---

## 1. Current Architecture & Dependency Map

| Layer | File(s) | Current Responsibility & Coupling |
| :--- | :--- | :--- |
| **Models & Enums** | `app/Models/PetListing.php`, `app/Models/ListingImage.php`, `app/Models/ListingModerationAction.php`, `app/Models/Order.php`, `app/Models/User.php`, `app/Enums/PetListingStatus.php`, `app/Enums/PetListingType.php` | `PetListing` uses `seller_id` (FK to `users.id`) for ownership and supports `sale`, `adoption`, `rescue`, `rehoming` (`PetListingType`) and `draft`, `pending_review`, `published`, `rejected`, `paused`, `completed`, `removed` (`PetListingStatus`). `User::petListings()` links `seller_id`. |
| **Policies** | `app/Policies/PetListingPolicy.php`, `app/Policies/OrderPolicy.php` | `PetListingPolicy::create()`, `update()`, and `delete()` strictly require `$user->isSeller()`. `OrderPolicy::viewAny()` requires Admin/Owner/Manager or `$user->isSeller()`, while `OrderPolicy::update()` checks `$order->seller_id === $user->id`. |
| **Routes** | `routes/web.php`, `routes/seller.php`, `routes/admin.php` | Public browse (`listings.index`, `listings.show`) and customer actions (`listings.purchase`, `listings.inquire`, `listings.favorite`) live in `routes/web.php`. All listing CRUD (`seller.listings.*`) and request/inquiry handling (`seller.requests.*`) live in `routes/seller.php` behind `middleware(['auth', 'verified', 'seller'])`. Moderation lives in `routes/admin.php`. |
| **Controllers** | `app/Http/Controllers/Marketplace/ListingBrowseController.php`, `app/Http/Controllers/Seller/SellerListingController.php`, `app/Http/Controllers/Seller/SellerRequestController.php`, `app/Http/Controllers/Admin/MarketplaceModerationController.php`, `app/Http/Controllers/Admin/MarketplaceListingController.php` | `ListingBrowseController::inquire()` creates an `Order` (`ADOPT-*`, `payment_method = 'inquiry'`, `seller_id = $listing->seller_id`). `SellerRequestController::respond()` appends timestamped notes to `Order.notes` and sends `OrderStatusUpdatedMail` + `InAppNotificationService`. |
| **Notifications** | `app/Services/InAppNotificationService.php`, `app/Http/Controllers/NotificationController.php` | `notifyListingSubmittedForReview()` notifies platform admins; `notifyListingModerated()` notifies `$listing->seller_id` with `actionUrl: route('seller.listings.edit', $listing, false)`; `ListingBrowseController::inquire()` notifies `$listing->seller_id` with `actionUrl: route('seller.requests.show', $order, false)`. |
| **Views** | `resources/views/dashboard.blade.php`, `resources/views/marketplace/index.blade.php`, `resources/views/marketplace/show.blade.php`, `resources/views/seller/listings/*`, `resources/views/seller/requests/*`, `resources/views/admin/marketplace/moderation/index.blade.php`, `resources/views/layouts/app/{header,sidebar}.blade.php` | `dashboard.blade.php` queries `$user->petListings()` for `"My Rehoming & Adoption Posts"` with no create button/route. `marketplace/show.blade.php` shows `"Open Seller Dashboard →"` to `$isOwner`. |
| **Auth / Registration** | `routes/web.php:254`, `app/Actions/Fortify/CreateNewUser.php`, `resources/js/Pages/Auth/Register.tsx` | `CreateNewUser` hardcodes `$user->role = 'customer'` and sets `'role' => ['prohibited']`. `/seller/register` redirects to `/register?role=seller`, which drops or ignores `role=seller` and registers a normal customer. |

---

## 2. Confirmed Root Causes

1. **Seller-Only Policy Gate:** `PetListingPolicy::create()`, `update()`, and `delete()` enforce `$user->isSeller()`, blocking all `customer` accounts (`403 Forbidden`) even for non-commercial `adoption`/`rescue`/`rehoming` posts.
2. **Seller-Only Routing & Middleware:** Listing CRUD and inquiry response endpoints exist solely in `routes/seller.php` under `middleware(['auth', 'verified', 'seller'])`.
3. **Owner Identity & Notification Coupling to Seller Portal:** `InAppNotificationService::notifyListingModerated()` hardcodes `seller.listings.edit`, `ListingBrowseController::inquire()` hardcodes `seller.requests.show`, and `marketplace/show.blade.php` hardcodes `seller.dashboard` for `$isOwner`.
4. **Commercial `Order` Table Overloading:** `ListingBrowseController::inquire()` stores adoption inquiries in `orders` (`payment_method = 'inquiry'`, `seller_id = $listing->seller_id`). Reusing `orders` for customer-owned listings would expose commercial fulfilment/refund/sales fields to non-seller customers and risk polluting seller/admin order analytics.
5. **Schema vs. Validation Mismatch on `pet_listings.pet_category_id`:** `SellerListingController` validates `'pet_category_id' => ['nullable', 'exists:pet_categories,id']`, yet `database/database.sqlite` defines `pet_category_id integer not null`. Submitting without a category causes an integrity error.
6. **Promise Without Implementation on Customer Dashboard:** `dashboard.blade.php:359-360` states *"Need to rehome a pet? Submit a post and our team will review it."* with zero route or UI action.
7. **Misleading `/seller/register` Shortcut:** `routes/web.php:254-256` redirects `/seller/register` to `/register?role=seller`, while `Register.tsx` and `CreateNewUser.php` only register `customer` accounts (sellers are invitation-only via `InvitationService`).

---

## 3. Recommended Data Model & Ownership Strategy

### 3.1 Listing Ownership (`pet_listings`)
Keep `pet_listings` as the single canonical table for all pet listings (avoiding duplicate feed/moderation/image tables), while explicitly distinguishing ownership and commercial eligibility:
- Preserve `seller_id` (existing FK to `users.id`) as the owner user ID for backward compatibility with existing queries, factories, and `ListingImage`/`ListingModerationAction`/`SavedPet` relations.
- Add an explicit non-null `owner_role` column (`'customer'` | `'seller'`, indexed, defaulting to `'seller'` for existing rows) or derive + persist it at creation time:
  - **Normal Customer (`users.role = 'customer'`):** May **only** create `listing_type IN ('adoption', 'rescue', 'rehoming')` with `price_minor = 0` and `owner_role = 'customer'`. Never allowed to create `listing_type = 'sale'`. Customer remains `users.role = 'customer'`.
  - **Marketplace Seller (`users.role = 'seller'`):** Retains full ability to create `sale`, `adoption`, `rescue`, and `rehoming` listings (`owner_role = 'seller'`) via `/seller/listings`.
- Align `pet_listings.pet_category_id`: either require `pet_category_id` in validation (`required|exists:pet_categories,id`) or make the column nullable if general listings are allowed; **requiring `pet_category_id` in both customer & seller forms** is recommended because `listings.index` category filtering and `pet_categories` already exist.

### 3.2 Inquiry & Response Data Model (`Order` vs. Dedicated `AdoptionInquiry`)

| Option | Pros | Cons / Risks | Verdict |
| :--- | :--- | :--- | :--- |
| **A. Reuse `orders` (`payment_method = 'inquiry'`)** | Minimal new tables | `orders` carries 35+ commercial/POS/fulfilment/refund columns; `OrderPolicy::viewAny()` and `SellerRequestController` are seller/staff-only; risks polluting `Admin\OrderController` / `SalesReportController` if `seller_id` is a customer; single `Order.notes` text blob instead of structured two-way messages. | **Not recommended** for customer-owned adoption posts |
| **B. Dedicated `adoption_inquiries` + `adoption_inquiry_messages`** | Clean separation of non-commercial adoption conversations from commercial orders; clear `applicant_user_id` + `owner_user_id` FKs; proper two-way message thread (`sender_user_id`, `body`, `created_at`); zero risk of breaking seller/admin `Order` queries or `OrderPolicy`. | Requires 2 new tables, 2 models, and a dedicated `AdoptionInquiryPolicy` + controller. | **Recommended** |

**Recommended Scope:**
- All **customer-owned** adoption/rescue/rehoming inquiries (`$listing->owner_role === 'customer'`) use `AdoptionInquiry` + `AdoptionInquiryMessage`.
- Existing **seller-owned** `Order` (`payment_method = 'inquiry'`) records and `SellerRequestController` workflows remain 100% intact with zero regression risk.

---

## 4. Recommended Routes, Controllers & Policies

### 4.1 Routes (`routes/web.php` inside `middleware(['auth', 'verified', 'customer'])`)
Prefix `my/adoptions` (name `customer.adoptions.*`) so it never collides with `/listings/*` or `/seller/*`:
- `GET /my/adoptions` → `Customer\AdoptionListingController@index` (list customer's own posts + status/moderation notes)
- `GET /my/adoptions/create` → `Customer\AdoptionListingController@create`
- `POST /my/adoptions` → `Customer\AdoptionListingController@store`
- `GET /my/adoptions/{listing}/edit` → `Customer\AdoptionListingController@edit`
- `PUT /my/adoptions/{listing}` → `Customer\AdoptionListingController@update`
- `DELETE /my/adoptions/{listing}` → `Customer\AdoptionListingController@destroy`
- `DELETE /my/adoptions/{listing}/images/{image}` → `Customer\AdoptionListingController@destroyImage`
- `PATCH /my/adoptions/{listing}/status` → `Customer\AdoptionListingController@updateStatus` (`pause`, `resume`, `submit_review`, `mark_completed`)
- `GET /my/adoption-inquiries` → `Customer\AdoptionInquiryController@index` (incoming inquiries on owned posts + outgoing inquiries submitted by the customer)
- `GET /my/adoption-inquiries/{inquiry}` → `Customer\AdoptionInquiryController@show`
- `POST /my/adoption-inquiries/{inquiry}/messages` → `Customer\AdoptionInquiryController@reply`
- `PATCH /my/adoption-inquiries/{inquiry}/status` → `Customer\AdoptionInquiryController@updateStatus` (owner can mark `reviewing`, `accepted`, `declined`, `closed`; applicant can `withdraw` while `pending`)

### 4.2 Policies
- **`app/Policies/PetListingPolicy.php`:**
  - `view(?User $user, PetListing $petListing)`: Allow `Published` (if owner not suspended), `isAdmin()`, or `$petListing->seller_id === $user->id` (for both seller and customer owners).
  - `create(User $user)`: Allow `$user->isSeller()` (when `marketplace_seller_enabled`) **OR** `$user->isCustomer() && ! $user->isSuspended()`. Enforce `sale` restriction in `createForType(User $user, PetListingType $type)` or controller/FormRequest (`sale` requires `$user->isSeller()`).
  - `update(User $user, PetListing $petListing)` & `delete(User $user, PetListing $petListing)`: Allow `! $user->isSuspended() && $petListing->seller_id === $user->id && ($user->isSeller() || ($user->isCustomer() && $petListing->owner_role === 'customer' && $petListing->listing_type !== PetListingType::Sale))`.
  - `moderate(User $user, PetListing $petListing)`: Strictly `$user->isAdmin()` (never customer, never seller).
- **`app/Policies/AdoptionInquiryPolicy.php` (New):**
  - `view(User $user, AdoptionInquiry $inquiry)`: `$user->isAdmin() || $inquiry->owner_user_id === $user->id || $inquiry->applicant_user_id === $user->id`.
  - `reply(User $user, AdoptionInquiry $inquiry)`: `! $user->isSuspended() && ($inquiry->owner_user_id === $user->id || $inquiry->applicant_user_id === $user->id)` (when inquiry is not `closed`/`withdrawn`).
  - `updateStatus(User $user, AdoptionInquiry $inquiry)`: Owner can `accept`/`decline`/`close`; applicant can `withdraw` while `pending`.

---

## 5. Moderation Lifecycle & Rules

Reuse existing `PetListingStatus` without adding duplicate status enums:
1. **Creation:** Customer saves as `Draft` (`draft`) or submits directly for moderation (`PendingReview` / `pending_review`). Never `Published` on creation.
2. **Moderation Queue:** Existing `Admin\MarketplaceModerationController` (`routes/admin.php`) automatically surfaces all `PendingReview` listings regardless of `owner_role`. Show an `Owner Role` badge (`Customer` vs `Marketplace Seller`) in `admin/marketplace/moderation/index.blade.php` and `admin/marketplace/listings/show.blade.php`.
3. **Approval / Rejection / Removal:**
   - Only `isAdmin()` can call `PetListing::moderate()`. Customers cannot approve or moderate any listing (including their own).
   - `Approved` → `Published` (becomes visible on `/` and `/listings?type=adoption`).
   - `Rejected` → `Rejected` (reason stored in `listing_moderation_actions.note` and displayed on customer's `/my/adoptions/{listing}/edit` and `/dashboard`). Customer may edit and resubmit (`Rejected` → `PendingReview`).
   - `Removed` → `Removed` (locked; cannot be edited or resubmitted by customer).
   - `AdminAuditLog::record(...)` continues logging every moderation action identically.
4. **Owner Lifecycle:** Customer owner can `Pause` (`Published` → `Paused`), `Resume` (`Paused` → `Published`), or `Mark Completed / Adopted` (`Published`/`Paused` → `Completed`).

---

## 6. Inquiry & Notification Strategy

1. **Submitting Inquiry (`ListingBrowseController::inquire`):**
   - Block unauthenticated guests, block self-inquiry (`auth()->id() === $listing->seller_id`), and require `Published` non-`Sale` listing from non-suspended owner.
   - If `$listing->owner_role === 'customer'`, create `AdoptionInquiry` + initial `AdoptionInquiryMessage` (instead of `Order`), and notify `$listing->seller_id` via `InAppNotificationService` with `actionUrl: route('customer.adoptions.inquiries.show', $inquiry, false)`.
   - If `$listing->owner_role === 'seller'`, preserve existing `Order` + `seller.requests.show` notification flow.
2. **Owner & Applicant Replies (`Customer\AdoptionInquiryController@reply`):**
   - Appends `AdoptionInquiryMessage` (`sender_user_id`, `body`).
   - Notifies the opposite party (`applicant_user_id` or `owner_user_id`) via `InAppNotificationService` (`type: 'adoption_inquiry.message'`, `actionUrl: route('customer.adoptions.inquiries.show', $inquiry, false)`).
   - Respects `MAIL_MAILER` safely in local/test environments and never dispatches notifications for unauthorized users.
3. **Fix `InAppNotificationService::notifyListingModerated()`:**
   - Route `actionUrl` conditionally: `route('customer.adoptions.edit', $listing, false)` when `$listing->owner_role === 'customer'`, and `route('seller.listings.edit', $listing, false)` when `$listing->owner_role === 'seller'`.

---

## 7. Image Storage Strategy

- **Storage Disk & Directory:** Store customer-uploaded adoption photos on the `public` disk under `listings/` (`$file->store('listings', 'public')`), served via the existing `public/storage` junction (`ListingImage::url()`).
- **Strict Separation from Static Assets:** Customer uploads never write to `public/Media/Images/Adoption Pets/`. Existing demo images in `public/Media/Images/Adoption Pets/` remain untouched as illustrative demo/buyer-managed assets.
- **Validation & Security:**
  - `images` array `max:5`, each `'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'` (explicitly excluding SVG to prevent stored XSS).
  - Verify `getimagesize()` / valid dimensions and strip/ignore client-supplied filenames (Laravel `store()` generates random hash filenames).
  - Enforce ownership in `destroyImage()` (`$image->pet_listing_id === $listing->id` + `Gate::authorize('update', $listing)`), deleting the file from `Storage::disk('public')` when removed.

---

## 8. UI/UX Implementation Breakdown

1. **Public Adoption Feed (`resources/views/marketplace/index.blade.php`) & Homepage (`resources/views/welcome.blade.php`):**
   - Add a `"Post a Pet for Adoption / Rehoming"` CTA button linking to `route('customer.adoptions.create')` (for customers) or `route('login')` (for guests).
2. **Listing Detail Page (`resources/views/marketplace/show.blade.php`):**
   - Update `$isOwner` card: if owner is a `customer`, link to `route('customer.adoptions.edit', $listing)` and `route('dashboard')` instead of `route('seller.dashboard')` (`403` fix for customer owners!).
   - Show owner badge (`Community Member` vs `Verified Marketplace Seller`).
3. **Customer Dashboard (`resources/views/dashboard.blade.php`) & Nav (`resources/views/layouts/app/{header,sidebar}.blade.php`):**
   - Add `"+ Submit Adoption / Rehoming Post"` button in `"My Rehoming & Adoption Posts"`, plus `"Manage / Edit"` links and rejection feedback badge/reason.
   - Add `"Adoption Inquiries"` section (or link to `/my/adoption-inquiries`) showing incoming inquiries on customer's posts and replies on outgoing applications.
   - Add `"Adoption Posts"` & `"Inquiries"` links to customer header/sidebar navigation.
4. **New Customer Views (`resources/views/customer/adoptions/`):**
   - `index.blade.php`, `create.blade.php`, `edit.blade.php` (matching PawHaven's `#FAF8F2` / `#245C45` / `#173F32` palette, clear demo/welfare notice, no price input for adoption/rehoming), and `inquiries/index.blade.php` + `inquiries/show.blade.php` (two-way message thread).

---

## 9. Required Migrations (Additive & Non-Destructive)

1. **`2026_12_XX_add_owner_role_to_pet_listings_table.php`:**
   - Add `owner_role` (`string`, default `'seller'`, indexed) to `pet_listings`. Existing rows default safely to `'seller'`.
2. **`2026_12_XX_create_adoption_inquiries_table.php`:**
   - Columns: `id`, `inquiry_number` (unique, e.g. `ADQ-*`), `pet_listing_id` (FK `pet_listings.id` cascade), `owner_user_id` (FK `users.id` cascade), `applicant_user_id` (FK `users.id` cascade), `applicant_phone`, `applicant_city`, `applicant_address`, `status` (`pending`, `reviewing`, `accepted`, `declined`, `withdrawn`, `closed`), `last_message_at`, `timestamps`.
3. **`2026_12_XX_create_adoption_inquiry_messages_table.php`:**
   - Columns: `id`, `adoption_inquiry_id` (FK `adoption_inquiries.id` cascade), `sender_user_id` (FK `users.id` cascade), `body` (`text`), `timestamps`.

---

## 10. Security Risks, `/seller/register` Analysis & Safeguards

- **Mass-Assignment / Price & Type Tampering:** Customer controller must hardcode `owner_role = 'customer'`, `price_minor = 0`, `status = Draft|PendingReview`, and restrict `listing_type` to `adoption|rescue|rehoming` (never `sale`).
- **IDOR Prevention:** Every `edit`/`update`/`destroy`/`destroyImage`/`updateStatus` on `customer.adoptions.*` must authorize via `PetListingPolicy` (`$listing->seller_id === $user->id`), and every `customer.adoption-inquiries.*` action must authorize via `AdoptionInquiryPolicy`.
- **Self-Moderation / Privilege Escalation:** Customers can never hit `admin.marketplace.moderation.*` (`403`) or `seller.*` (`403`), and `PetListing::moderate()` strictly requires `isAdmin()`.
- **Separate `/seller/register` Finding:** `routes/web.php:254-256` redirects `/seller/register` to `/register?role=seller`, which `CreateNewUser.php` ignores (`role` is `prohibited` / hardcoded to `customer`). **Recommendation (separate from customer adoption):** Either replace `/seller/register` with an informational page explaining that Marketplace Sellers onboard via Shop Owner invitation (`InvitationService`), or remove the misleading redirect so users do not believe they registered as a seller.

---

## 11. Automated & Real-Browser Test Plans

### 11.1 Automated Feature Tests (`tests/Feature/PetMarketplace/`)
- `CustomerAdoptionListingTest.php`:
  - Customer can create `adoption`/`rescue`/`rehoming` draft & submit for review; `sale` type is rejected (`422`); `status` cannot be forced to `published`.
  - Customer can upload/delete images (`jpg`/`png`/`webp`, max 5, `<= 2MB`; `svg` rejected).
  - Customer cannot view/edit/delete/moderate another customer's or seller's listing (`403`).
  - Admin approves → `Published` + customer receives notification pointing to `customer.adoptions.edit` (not `seller.listings.edit`); Admin rejects with note → `Rejected` + note visible to customer.
- `CustomerAdoptionInquiryTest.php`:
  - Customer B submits inquiry on Customer A's published adoption listing → creates `AdoptionInquiry` + `AdoptionInquiryMessage` + notification to Customer A.
  - Customer A cannot inquire on own listing; Customer C cannot view/reply to Customer B's inquiry (`403`).
  - Customer A replies → Customer B sees reply and receives notification.
- **Regression Suite:** Re-run existing `tests/Feature/PetMarketplace/*` and `SellerRequestController` / `OrderPolicy` tests to confirm Marketplace Seller workflows are unaffected.

### 11.2 Real-Browser Acceptance Test Plan (`1440×900`)
1. Log in as **Demo Customer A** → `/dashboard` → click `"Submit Adoption / Rehoming Post"` → upload demo image from `public/Media/Images/Adoption Pets/` with demo disclosure → submit for review → verify `Pending Review` status.
2. Log in as **Admin** → `/admin/marketplace/moderation` → verify `Customer` owner badge → Approve → verify notification to Customer A.
3. Log in as **Demo Customer B** → `/listings?type=adoption` → open listing detail → submit adoption inquiry.
4. Log in as **Demo Customer A** → open notification / `/my/adoption-inquiries/{id}` → reply to Customer B.
5. Log in as **Demo Customer B** → verify notification + reply visible in inquiry thread.
6. Verify unauthorized cross-customer edit/inquiry access returns `403`, and verify **Marketplace Seller** `sale` listing + `/seller/dashboard` works unchanged.

---

## 12. Ordered Implementation Phases & Target Files

1. **Phase 1 — Schema, Models & Policies:**
   - New migrations (`owner_role` on `pet_listings`, `adoption_inquiries`, `adoption_inquiry_messages`)
   - `app/Models/PetListing.php`, new `app/Models/AdoptionInquiry.php`, new `app/Models/AdoptionInquiryMessage.php`, `app/Models/User.php`
   - `app/Policies/PetListingPolicy.php`, new `app/Policies/AdoptionInquiryPolicy.php`
2. **Phase 2 — Customer Adoption Listing CRUD & Images:**
   - `routes/web.php` (`customer.adoptions.*`)
   - New `app/Http/Controllers/Customer/AdoptionListingController.php`
   - `resources/views/customer/adoptions/{index,create,edit}.blade.php`
3. **Phase 3 — Inquiry Flow, Two-Way Messaging & Notifications:**
   - `app/Http/Controllers/Marketplace/ListingBrowseController.php` (`inquire`)
   - New `app/Http/Controllers/Customer/AdoptionInquiryController.php`
   - `app/Services/InAppNotificationService.php` (`notifyListingModerated`, `notifyAdoptionInquiryReceived`, `notifyAdoptionInquiryReply`)
   - `resources/views/customer/adoptions/inquiries/{index,show}.blade.php`
4. **Phase 4 — UI, Dashboard, Nav & Moderation Integration:**
   - `resources/views/dashboard.blade.php`, `resources/views/marketplace/{index,show}.blade.php`, `resources/views/layouts/app/{header,sidebar}.blade.php`, `resources/views/admin/marketplace/moderation/index.blade.php`
5. **Phase 5 — `/seller/register` Clarification & Full Verification:**
   - `routes/web.php:254-256` (replace misleading redirect)
   - Automated feature tests + real-browser E2E acceptance test at `1440×900`.
