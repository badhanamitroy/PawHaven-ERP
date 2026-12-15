# Phase 2 — Customer Adoption Listing CRUD & Image Management Implementation Report

**Project Root:** `D:\PawHaven\PH Web Version\WebApp`  
**Phase:** 2 of 5  
**Mode:** Controlled implementation with isolated testing and disposable browser verification  

---

## 1. Files Inspected

- `routes/web.php`
- `app/Http/Controllers/Seller/SellerListingController.php`
- `app/Http/Requests/StoreListingImageRequest.php`
- `resources/views/dashboard.blade.php`
- `resources/views/layouts/app.blade.php`
- `resources/views/layouts/app/sidebar.blade.php`
- `resources/views/marketplace/index.blade.php`
- `resources/views/seller/listings/create.blade.php`
- `resources/views/seller/listings/edit.blade.php`
- `tests/Feature/PetMarketplace/PetListingValidationTest.php`

---

## 2. Files Created & Modified

### Created
- `app/Http/Controllers/Customer/AdoptionListingController.php`
- `resources/views/customer/adoptions/index.blade.php`
- `resources/views/customer/adoptions/create.blade.php`
- `resources/views/customer/adoptions/edit.blade.php`
- `tests/Feature/PetMarketplace/CustomerAdoptionListingTest.php`
- `docs/audits/PHASE_2_CUSTOMER_ADOPTION_IMPLEMENTATION_REPORT.md`

### Modified
- `routes/web.php` (added `customer.adoptions.*` routes + scoped `dashboard` `$myListings` to `customerOwned()`)
- `app/Http/Controllers/Seller/SellerListingController.php` (required `pet_category_id` + fixed nullable `breed_id` array access)
- `resources/views/seller/listings/create.blade.php` & `resources/views/seller/listings/edit.blade.php` (marked `pet_category_id` required in UI)
- `resources/views/dashboard.blade.php` (functionalized `My Rehoming & Adoption Posts` with CTA, count, moderation feedback, and `Edit / Manage` links)
- `resources/views/layouts/app/sidebar.blade.php` (added `My Adoption Posts` navigation link)

---

## 3. Routes & Middleware

All customer adoption routes live in `routes/web.php` under `middleware(['auth', 'verified'])` → `middleware('customer')`, prefixed with `/my/adoptions`:

- `GET /my/adoptions` → `customer.adoptions.index`
- `GET /my/adoptions/create` → `customer.adoptions.create`
- `POST /my/adoptions` → `customer.adoptions.store`
- `GET /my/adoptions/{listing}/edit` → `customer.adoptions.edit`
- `PUT /my/adoptions/{listing}` → `customer.adoptions.update`
- `DELETE /my/adoptions/{listing}` → `customer.adoptions.destroy`
- `DELETE /my/adoptions/{listing}/images/{image}` → `customer.adoptions.images.destroy`
- `PATCH /my/adoptions/{listing}/status` → `customer.adoptions.status.update`

---

## 4. Listing Ownership & Lifecycle Implementation

- **Server-Side Ownership:** `AdoptionListingController::store()` assigns `seller_id = $user->id`, `owner_role = 'customer'`, `price_minor = 0`, and `status = Draft | PendingReview` server-side. `listing_type` is restricted to `adoption`, `rescue`, or `rehoming` (`sale` is rejected).
- **Authorization:** Every endpoint authorizes via `PetListingPolicy` (`create`, `update`, `delete`), blocking cross-customer access, seller-owned listing access, and customer access to `/seller/*` (`403`).
- **Lifecycle:** Uses `PetListing` lifecycle methods (`submitForReview`, `pause`, `resume`, `markCompleted`) and blocks editing/resubmitting `Removed` listings. Deleting a listing with existing `adoptionInquiries()` or `orders()` is blocked cleanly with guidance to pause or mark completed.

---

## 5. Image Validation & Storage Behavior

- **Storage Disk:** Customer uploads are stored on the `public` disk under `listings/` (`$file->store('listings', 'public')`) with Laravel-generated random filenames, served via `ListingImage::url()`. `public/Media/Images/Adoption Pets/` is untouched.
- **Validation:** Enforces `max:5` total images per listing (accounting for existing images on update), `mimes:jpg,jpeg,png,webp` (rejects SVG), `max:2048` (2 MB), and `@getimagesize()` raster verification.
- **Deletion & Rollback:** `destroyImage()` authorizes listing ownership and verifies `$image->pet_listing_id === $listing->id` (preventing cross-listing IDOR), safely handles missing files, and removes both the DB row and storage file. Failed transactions clean up newly stored files.

---

## 6. Customer UI & Dashboard Changes

- **`dashboard.blade.php`:** Replaced the promise-only section with `My Rehoming & Adoption Posts ({{ $myListings->count() }})`, `+ Submit Adoption / Rehoming Post` CTA, `Manage all posts →`, moderation rejection feedback, and `Edit / Manage` / `View →` links.
- **`customer/adoptions/{index,create,edit}.blade.php`:** Built using PawHaven's `#FAF8F2` / `#245C45` / `#173F32` palette with status tabs, inline error display, live client-side upload preview, per-image deletion, lifecycle action buttons, demo image disclosure, and no commercial price input.

---

## 7. Seller Category Validation Correction

- Updated `SellerListingController::store()` and `update()` from `'pet_category_id' => ['nullable', ...]` to `['required', 'exists:pet_categories,id']` to match the `NOT NULL` SQLite schema, updated `seller/listings/{create,edit}.blade.php` to mark `pet_category_id` required, and fixed an `Undefined array key "breed_id"` bug when `breed_id` was omitted in seller submissions.

---

## 8. Automated Test Counts & Results

Executed in isolated `:memory:` SQLite:

- `php artisan test tests/Feature/PetMarketplace tests/Feature/SellerAndMarketplaceIntegrationTest.php tests/Feature/SellerDashboardTest.php tests/Feature/Admin/OrderManagementTest.php tests/Feature/Admin/SellerDashboardAccessTest.php tests/Feature/Admin/DashboardOrderStatusTest.php`
  - **75 passed, 374 assertions, 0 failed** (includes 6 new tests in `CustomerAdoptionListingTest`).
- `vendor/bin/pint --test app/Http/Controllers/Customer/AdoptionListingController.php tests/Feature/PetMarketplace/CustomerAdoptionListingTest.php`
  - **Passed** (`result: passed`).

---

## 9. Browser Acceptance Results (`1440×900` on Disposable DB)

Verified on `http://localhost:8015` backed by a temporary disposable copy (`D:\PawHaven\Temp\phase2_e2e.sqlite`, deleted after testing):

- **PASS:** Customer A login + Email OTP, Dashboard `+ Submit Adoption / Rehoming Post` CTA, `/my/adoptions/create` draft save, `/my/adoptions` draft status & `Edit / Manage`, submit for moderation (`Pending review`), Admin approval on `/admin/marketplace/moderation`, Customer A `Pause` / `Resume` / `Mark Adoption Completed`, Customer B `403` on `/my/adoptions/1/edit`, and Marketplace Seller `/seller/dashboard` + `/seller/listings/create` (`Pet Category *`).
- **PARTIAL PASS (Tooling Limitation):** Browser `upload_file` was blocked by Chrome DevTools MCP's workspace-root path restriction (`Access denied`), so `/my/adoptions/1` was saved without an image in the browser run; full image upload, validation, max-count, SVG rejection, and deletion were verified by `CustomerAdoptionListingTest::test_image_upload_validation_limits_and_safe_deletion` with `Storage::fake('public')`.

---

## 10. Unresolved / Non-Phase-2 Observations

- **Inertia `409 Conflict` console log** on `/login/email-otp` → `/dashboard` redirect (existing pre-Phase-2 behavior).
- **Phase 3 Scope Remaining:** Customer adoption inquiry submission routing (`AdoptionInquiry`), two-way inquiry messaging UI, and customer-aware `InAppNotificationService` links.

---

## 11. Persistent SQLite & Git Baseline Comparison

- **Persistent `database/database.sqlite`:** Untouched — `PRAGMA integrity_check` = `ok`, `migrations` = `28`, SHA-256 unchanged (`C913761FBB323B791D6CBB6D580AE760A03F363F6E47004FB0C9AF09D021281C`).
- **Git `HEAD`:** `edff4ff41761135cb560c54834adb51ed0c5b03c` (unchanged; no commits, staging, or resets).
- **Working Tree Count:** `271` (Phase 1 start) → `279` (Phase 2 start) → `283` (Phase 2 end, adding only Phase 2 controller/views/tests/report and modifying `routes/web.php`, `SellerListingController.php`, `seller/listings/{create,edit}.blade.php`, `dashboard.blade.php`, `sidebar.blade.php`).

---

## 12. Phase 3 Prerequisites

1. Wire `ListingBrowseController::inquire()` to create `AdoptionInquiry` + `AdoptionInquiryMessage` for `owner_role='customer'` listings (preserving `Order` for `owner_role='seller'`).
2. Implement `Customer\AdoptionInquiryController` and `/my/adoption-inquiries/*` views.
3. Update `InAppNotificationService::notifyListingModerated()` and `marketplace/show.blade.php` `$isOwner` card to route customer owners to `/my/adoptions/{listing}/edit` instead of `/seller/*`.
